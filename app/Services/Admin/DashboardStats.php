<?php

namespace App\Services\Admin;

use App\Models\CustomerBookingCancellation;
use App\Models\Pooja;
use App\Models\Product;
use App\Models\PujariProfile;
use App\Models\SystemSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers of the dashboard. Everything comes from the database of the website; times are saved
 * in UTC and counted by India calendar day.
 */
class DashboardStats
{
    public const ZONE = 'Asia/Kolkata';

    /** key => [label, days, what one bar covers] */
    public const RANGES = [
        '7' => ['Last 7 days', 7, 'day'],
        '30' => ['Last 30 days', 30, 'day'],
        '90' => ['Last 90 days', 90, 'week'],
        '365' => ['Last 12 months', 365, 'month'],
    ];

    private const IST_DAY = "DATE(CONVERT_TZ(%s, '+00:00', '+05:30'))";

    private CarbonImmutable $today;

    private CarbonImmutable $from;

    private CarbonImmutable $before;

    private int $days;

    private string $unit;

    private ?Collection $money = null;

    public function __construct(private readonly Money $payments)
    {
        $this->range('30');
    }

    public function range(string $key): static
    {
        [, $this->days, $this->unit] = self::RANGES[$key];
        $this->today = CarbonImmutable::today(self::ZONE);
        // Twelve months are whole calendar months, so the first bar is never a half month.
        $this->from = $this->unit === 'month' ? $this->today->startOfMonth()->subMonths(11) : $this->today->subDays($this->days - 1);
        $this->days = (int) $this->from->diffInDays($this->today) + 1;
        $this->before = $this->from->subDays($this->days);
        $this->money = null;

        return $this;
    }

    /** Money received per part of the business, with the same length of time before it to compare. */
    public function income(): array
    {
        $parts = [];
        foreach (Money::PARTS as $part => $about) {
            $rows = $this->money()->where('part', $part);
            $now = $rows->where('day', '>=', $this->from->toDateString());
            $old = $rows->where('day', '<', $this->from->toDateString());
            $parts[$part] = $about + [
                'amount' => (float) $now->sum('amount'),
                'count' => (int) $now->sum('payments'),
                'change' => $this->change((float) $now->sum('amount'), (float) $old->sum('amount')),
            ];
        }

        $before = (float) $this->money()->where('day', '<', $this->from->toDateString())->sum('amount');
        $total = (float) array_sum(array_column($parts, 'amount'));
        $count = (int) array_sum(array_column($parts, 'count'));

        return [
            'parts' => $parts,
            'total' => $total,
            'count' => $count,
            'average' => $count ? $total / $count : 0,
            'change' => $this->change($total, $before),
            'today' => (float) $this->money()->where('day', $this->today->toDateString())->sum('amount'),
            'refunded' => ! CustomerBookingCancellation::available() ? 0.0 : (float) DB::table('customer_booking_cancellations')->where('refund_status', 'processed')
                ->where('refund_processed_at', '>=', $this->from->utc())->sum('refund_amount'),
        ];
    }

    /** @return array<int, array{label: string, title: string, values: array<string, float>, total: float}> one entry per bar */
    public function bars(): array
    {
        $bars = [];
        $start = $this->from;
        while ($start->lte($this->today)) {
            $end = match ($this->unit) {
                'month' => $start->endOfMonth()->startOfDay(),
                'week' => $start->addDays(6),
                default => $start,
            };
            $end = $end->min($this->today);
            $rows = $this->money()->filter(fn ($row) => $row->day >= $start->toDateString() && $row->day <= $end->toDateString());
            $values = [];
            foreach (array_keys(Money::PARTS) as $part) {
                $values[$part] = (float) $rows->where('part', $part)->sum('amount');
            }
            $bars[] = [
                'label' => $start->format($this->unit === 'month' ? 'M' : 'd M'),
                'title' => match ($this->unit) {
                    'month' => $start->format('F Y'),
                    'week' => $start->format('d M') . ' to ' . $end->format('d M Y'),
                    default => $start->format('D, d M Y'),
                },
                'values' => $values,
                'total' => array_sum($values),
            ];
            $start = $end->addDay();
        }

        return $bars;
    }

    /** How online payments ended in this time (cash on delivery is not an online payment). */
    public function paymentHealth(): array
    {
        $rows = $this->payments->payments()
            ->where('created_at', '>=', $this->from->utc())
            ->where(fn ($q) => $q->whereNull('gateway')->orWhere('gateway', '<>', 'cod'))
            ->selectRaw('state, COUNT(*) as total')->groupBy('state')->pluck('total', 'state');
        $paid = (int) ($rows['paid'] ?? 0) + (int) ($rows['refunded'] ?? 0);
        $all = (int) $rows->sum();

        return ['paid' => $paid, 'failed' => (int) ($rows['failed'] ?? 0), 'pending' => (int) ($rows['pending'] ?? 0), 'all' => $all, 'rate' => $all ? (int) round($paid / $all * 100) : null];
    }

    /** New customer accounts in this time, compared with the time before. */
    public function customers(): array
    {
        $row = DB::table('customer_profiles')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(created_at >= ?) as recent', [$this->from->utc()])
            ->selectRaw('SUM(created_at >= ? AND created_at < ?) as earlier', [$this->before->utc(), $this->from->utc()])
            ->first();

        return ['total' => (int) $row->total, 'new' => (int) $row->recent, 'change' => $this->change((float) $row->recent, (float) $row->earlier)];
    }

    /** Pooja and priest bookings of the next 7 days, by day and in order of time (booking times are already India time). */
    public function week(): array
    {
        $to = $this->today->addDays(6)->toDateString();
        $from = $this->today->toDateString();

        $poojas = DB::table('bookings as b')->leftJoin('poojas as p', 'p.id', '=', 'b.pooja_id')
            ->leftJoin('booking_assignments as a', fn ($join) => $join->on('a.booking_id', '=', 'b.id')->where('a.is_primary', true)->where('a.status', '!=', \App\Models\BookingAssignment::REQUESTED))
            ->leftJoin('pujari_profiles as pr', 'pr.id', '=', 'a.pujari_profile_id')
            ->whereNull('b.deleted_at')->whereBetween('b.booking_date', [$from, $to])
            ->whereIn('b.status', ['confirmed', 'assigned', 'in_progress'])
            ->get(['b.id', 'b.booking_date', 'b.start_time', 'b.devotee_name as customer', 'p.name as title', 'pr.display_name as priest'])
            ->map(fn ($row) => $this->visit($row, 'pooja'));

        $priests = DB::table('priest_bookings as b')->leftJoin('pujari_profiles as pr', 'pr.id', '=', 'b.pujari_profile_id')
            ->whereBetween('b.booking_date', [$from, $to])
            ->whereIn('b.booking_status', ['confirmed', 'payment_review'])
            ->get(['b.id', 'b.booking_date', 'b.start_time', DB::raw("CONCAT(b.first_name, ' ', b.last_name) as customer"), 'b.service_name as title', 'pr.display_name as priest'])
            ->map(fn ($row) => $this->visit($row, 'priest'));

        $visits = $poojas->concat($priests)->sortBy('at')->values();
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $this->today->addDays($i);
            $days[] = ['day' => $day, 'count' => $visits->where('date', $day->toDateString())->count()];
        }

        return ['days' => $days, 'visits' => $visits];
    }

    /** What sells most in this time: poojas, priests and products, by money received. */
    public function favourites(): array
    {
        $from = $this->from->utc();

        $poojas = DB::table('bookings as b')->join('poojas as p', 'p.id', '=', 'b.pooja_id')
            ->whereNotNull('b.payment_confirmed_at')->where('b.payment_confirmed_at', '>=', $from)->whereNull('b.deleted_at')
            ->groupBy('p.id', 'p.name')->selectRaw('p.name, COUNT(*) as total, SUM(b.total_amount) as amount');
        $priests = DB::table('priest_bookings as b')->join('pujari_profiles as p', 'p.id', '=', 'b.pujari_profile_id')
            ->where('b.payment_status', 'paid')->where('b.created_at', '>=', $from)
            ->groupBy('p.id', 'p.display_name')->selectRaw('p.display_name as name, COUNT(*) as total, SUM(b.total_amount) as amount');
        $products = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->where('o.placed_at', '>=', $from)->whereNull('o.deleted_at')
            ->whereRaw("COALESCE(o.fulfillment_status, o.status) NOT IN ('cancelled', 'awaiting_payment')")
            ->groupBy('i.product_name')->selectRaw('i.product_name as name, SUM(i.quantity) as total, SUM(i.line_total) as amount');

        return [
            'pooja' => ['Poojas', 'bookings', $poojas->orderByDesc('amount')->limit(5)->get()],
            'priest' => ['Priests', 'bookings', $priests->orderByDesc('amount')->limit(5)->get()],
            'store' => ['Products', 'sold', $products->orderByDesc('amount')->limit(5)->get()],
        ];
    }

    /** The newest bookings, orders and donations together, paid or not. */
    public function latest(int $limit = 8): Collection
    {
        return $this->payments->payments()->orderByDesc('created_at')->limit($limit)->get();
    }

    /** How complete the website is: what customers can see and book now, and what is missing. */
    public function website(): array
    {
        $today = $this->today->toDateString();
        $low = max(0, (int) (SystemSetting::query()->where('key', 'store.low_stock_threshold')->value('value') ?? 5));

        $bookable = DB::table('booking_slots as s')->join('temple_pooja_schedules as t', 't.id', '=', 's.temple_pooja_schedule_id')
            ->whereNotNull('t.pooja_id')->where('t.status', 'active')->where('s.slot_date', '>', $today)
            ->where('s.status', 'available')->whereColumn('s.booked_count', '<', 's.capacity')->select('t.pooja_id');
        $stock = DB::table('inventories')->where('active', true)->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity_available) as available');
        $products = Product::query()->where('active', true)->leftJoinSub($stock, 'st', 'st.product_id', '=', 'products.id')
            ->selectRaw('COUNT(*) as live, SUM(COALESCE(st.available, 0) <= 0) as sold_out, SUM(COALESCE(st.available, 0) BETWEEN 1 AND ?) as low', [$low])->toBase()->first();
        $signs = DB::table('zodiac_signs')->where('status', 'active')->count();
        $ready = DB::table('daily_horoscopes')->where('status', 'published')
            ->whereBetween('horoscope_date', [$today, $this->today->addDays(6)->toDateString()])
            ->groupBy('horoscope_date')->havingRaw('COUNT(*) >= ?', [max(1, $signs)])->pluck('horoscope_date')->count();
        $rating = DB::table('reviews')->where('status', 'published')->whereNull('deleted_at')->selectRaw('COUNT(*) as total, AVG(rating) as average')->first();
        $approved = fn () => PujariProfile::query()->where('verification_status', 'approved')->where('is_active', true);

        return [
            'poojas' => Pooja::query()->where('is_active', true)->count(),
            'poojas_without_dates' => Pooja::query()->where('is_active', true)->whereNotIn('id', $bookable)->count(),
            'priests' => $approved()->count(),
            'priests_without_service' => $approved()->whereDoesntHave('services', fn ($q) => $q->where('is_active', true))->count(),
            'products' => (int) $products->live,
            'sold_out' => (int) $products->sold_out,
            'low_stock' => (int) $products->low,
            'horoscope_days' => $ready,
            'rating' => $rating->total ? round((float) $rating->average, 1) : null,
            'reviews' => (int) $rating->total,
            'subscribers' => DB::table('newsletter_subscribers')->count(),
        ];
    }

    private function money(): Collection
    {
        $day = sprintf(self::IST_DAY, 'paid_at');

        return $this->money ??= $this->payments->payments()
            ->whereIn('state', ['paid', 'refunded'])->where('paid_at', '>=', $this->before->utc())
            ->selectRaw("part, {$day} as day, SUM(amount) as amount, COUNT(*) as payments")
            ->groupBy('part', DB::raw($day))->get();
    }

    private function visit(object $row, string $part): object
    {
        $row->part = $part;
        $row->date = substr((string) $row->booking_date, 0, 10);
        $row->at = $row->date . ' ' . $row->start_time;
        $row->url = route(Money::PARTS[$part]['route'], $row->id);

        return $row;
    }

    /** Change in percent; null when there was nothing before to compare with. */
    private function change(float $now, float $before): ?int
    {
        return $before > 0 ? (int) round(($now - $before) / $before * 100) : null;
    }
}
