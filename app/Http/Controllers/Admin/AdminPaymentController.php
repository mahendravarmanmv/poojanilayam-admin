<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardStats;
use App\Services\Admin\Money;
use App\Support\Csv;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** All customer payments in one list: pooja and priest bookings, store orders and donations. */
class AdminPaymentController extends Controller
{
    public function __construct(private readonly Money $money)
    {
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $totals = $this->query(['state' => null] + $filters)
            ->selectRaw('state, COUNT(*) as total, COALESCE(SUM(amount), 0) as amount')->groupBy('state')->get()->keyBy('state');

        return view('admin.payments.index', [
            'payments' => $this->query($filters)->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'totals' => $totals,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->query($this->filters($request))->orderByDesc('created_at')->limit(20000)->cursor();
        $time = fn (?string $utc) => $utc ? Carbon::parse($utc, 'UTC')->timezone(DashboardStats::ZONE)->format('Y-m-d H:i') : '';

        return Csv::download('payments-' . now(DashboardStats::ZONE)->format('Y-m-d') . '.csv',
            ['For', 'Reference', 'Customer', 'Email', 'Mobile', 'Amount', 'Status', 'Paid with', 'Gateway payment ID', 'Started (IST)', 'Paid (IST)'],
            $rows->map(fn ($p) => [
                Money::PARTS[$p->part]['one'], $p->reference, $p->customer, $p->email, $p->mobile, $p->amount, Money::STATES[$p->state],
                Money::gatewayLabel($p->gateway), $p->gateway_payment, $time($p->created_at), $time($p->paid_at),
            ]));
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'part' => ['nullable', Rule::in(array_keys(Money::PARTS))],
            'state' => ['nullable', Rule::in(array_keys(Money::STATES))],
            'gateway' => ['nullable', Rule::in(array_keys(Money::GATEWAYS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
    }

    private function query(array $filters): Builder
    {
        $day = fn (string $date, int $add = 0) => Carbon::parse($date, DashboardStats::ZONE)->startOfDay()->addDays($add)->utc();

        return $this->money->payments($filters['part'] ?? null)
            ->when($filters['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            ->when($filters['gateway'] ?? null, fn ($q, $gateway) => $q->where('gateway', $gateway))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $day($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<', $day($to, 1)))
            ->when(trim((string) ($filters['search'] ?? '')), function ($q, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $q->where(fn ($w) => collect(['reference', 'customer', 'email', 'mobile', 'gateway_order', 'gateway_payment'])
                    ->each(fn ($column) => $w->orWhere($column, 'like', $like)));
            });
    }
}
