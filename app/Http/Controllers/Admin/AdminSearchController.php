<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Donation;
use App\Models\Order;
use App\Models\Pooja;
use App\Models\PriestBooking;
use App\Models\Product;
use App\Models\PujariProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The search box of the top bar (Ctrl K): finds bookings, orders, donations, people and catalogue items. */
class AdminSearchController extends Controller
{
    private const PER_GROUP = 4;

    public function __invoke(Request $request): JsonResponse
    {
        $term = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%' . addcslashes($term, '\\%_') . '%';
        $any = fn (array $columns) => fn ($query) => collect($columns)->each(fn ($column) => $query->orWhere($column, 'like', $like));
        $person = fn ($query) => $query->where($any(['name', 'email', 'mobile']));

        $results = collect()
            ->concat(Booking::query()->with('pooja:id,name')->where(fn ($q) => $q->where($any(['booking_id', 'devotee_name', 'devotee_phone', 'devotee_email'])))
                ->latest('id')->limit(self::PER_GROUP)->get()
                ->map(fn ($b) => $this->row('Pooja bookings', 'flower1', $b->booking_id, [$b->devotee_name, $b->pooja?->name, Booking::statusLabel($b->status)], route('admin.bookings.show', $b))))
            ->concat(PriestBooking::query()->where(fn ($q) => $q->where($any(['booking_number', 'first_name', 'last_name', 'mobile', 'email']))->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like]))
                ->latest('id')->limit(self::PER_GROUP)->get()
                ->map(fn ($b) => $this->row('Priest bookings', 'person-check', $b->booking_number, [$b->first_name . ' ' . $b->last_name, $b->service_name, $b->statusLabel()], route('admin.priest-bookings.show', $b))))
            ->concat(Order::query()->with('customerProfile.user:id,name')->where(fn ($q) => $q->where('order_id', 'like', $like)->orWhereHas('customerProfile.user', $person))
                ->latest('id')->limit(self::PER_GROUP)->get()
                ->map(fn ($o) => $this->row('Store orders', 'bag-check', $o->order_id, [$o->customerProfile?->user?->name, '₹' . number_format((float) $o->total_amount, 2)], route('admin.orders.show', $o))))
            ->concat(Donation::query()->where(fn ($q) => $q->where($any(['donation_id', 'donor_name', 'donor_email', 'donor_mobile'])))
                ->latest('id')->limit(self::PER_GROUP)->get()
                ->map(fn ($d) => $this->row('Donations', 'heart', $d->donation_id, [$d->donor_name, '₹' . number_format((float) $d->amount, 2)], route('admin.donations.show', $d))))
            ->concat(User::query()->whereHas('customerProfile')->where($person)->latest('id')->limit(self::PER_GROUP)->get()
                ->map(fn ($u) => $this->row('Customers', 'person', $u->name, [$u->email, $u->mobile], route('admin.customers.show', $u))))
            ->concat(PujariProfile::query()->where(fn ($q) => $q->where($any(['display_name', 'pujari_number']))->orWhereHas('user', $person))->latest('id')->limit(self::PER_GROUP)->get()
                ->map(fn ($p) => $this->row('Priests', 'person-badge', $p->display_name, [ucfirst((string) $p->verification_status)], route('admin.verifications.pujaris.show', $p->id))))
            ->concat(Pooja::query()->where('name', 'like', $like)->orderBy('name')->limit(self::PER_GROUP)->get()
                ->map(fn ($p) => $this->row('Poojas', 'flower1', $p->name, [$p->is_active ? 'On the website' : 'Hidden'], route('admin.poojas.edit', $p))))
            ->concat(Product::query()->where(fn ($q) => $q->where($any(['name', 'sku'])))->orderBy('name')->limit(self::PER_GROUP)->get()
                ->map(fn ($p) => $this->row('Products', 'tag', $p->name, [$p->sku, $p->active ? 'On the store' : 'Hidden'], route('admin.products.edit', $p))));

        return response()->json(['results' => $results->values()])->header('Cache-Control', 'no-store, private');
    }

    private function row(string $group, string $icon, ?string $title, array $text, string $url): array
    {
        return ['group' => $group, 'icon' => $icon, 'title' => (string) $title, 'text' => implode(' · ', array_filter($text)), 'url' => $url];
    }
}
