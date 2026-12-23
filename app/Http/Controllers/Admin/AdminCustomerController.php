<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\DashboardStats;
use App\Services\Admin\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** People with an account on the website, and everything each of them booked, bought or gave. */
class AdminCustomerController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'show' => ['nullable', 'in:active,none,new'],
        ]);
        $monthAgo = now(DashboardStats::ZONE)->startOfDay()->subDays(29)->utc();
        $bookings = fn ($q) => $q->from('bookings')->whereColumn('bookings.customer_profile_id', 'customer_profiles.id')->whereNull('bookings.deleted_at');
        $orders = fn ($q) => $q->from('orders')->whereColumn('orders.customer_profile_id', 'customer_profiles.id')->whereNull('orders.deleted_at');
        $priests = fn ($q) => $q->from('priest_bookings')->whereColumn('priest_bookings.user_id', 'users.id');
        $donations = fn ($q) => $q->from('donations')->whereColumn('donations.customer_profile_id', 'customer_profiles.id')->whereNull('donations.deleted_at');

        $customers = User::query()
            ->join('customer_profiles', 'customer_profiles.user_id', '=', 'users.id')
            ->select('users.*', 'customer_profiles.customer_number')
            ->selectSub(fn ($q) => $bookings($q)->selectRaw('COUNT(*)'), 'pooja_count')
            ->selectSub(fn ($q) => $priests($q)->selectRaw('COUNT(*)'), 'priest_count')
            ->selectSub(fn ($q) => $orders($q)->selectRaw('COUNT(*)'), 'order_count')
            ->selectSub(fn ($q) => $donations($q)->selectRaw('COUNT(*)'), 'donation_count')
            ->when(trim((string) ($filters['search'] ?? '')), function ($q, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $q->where(fn ($w) => $w->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like)
                    ->orWhere('users.mobile', 'like', $like)->orWhere('customer_profiles.customer_number', 'like', $like));
            })
            ->when(($filters['show'] ?? '') === 'new', fn ($q) => $q->where('users.created_at', '>=', $monthAgo))
            ->when(($filters['show'] ?? '') === 'active', fn ($q) => $q->where(fn ($w) => $w->whereExists($bookings)->orWhereExists($orders)->orWhereExists($priests)->orWhereExists($donations)))
            ->when(($filters['show'] ?? '') === 'none', fn ($q) => $q->whereNotExists($bookings)->whereNotExists($orders)->whereNotExists($priests)->whereNotExists($donations))
            ->latest('users.created_at')->paginate(20)->withQueryString();

        return view('admin.customers.index', compact('customers'));
    }

    public function show(User $customer, Money $money): View
    {
        $profile = $customer->customerProfile;
        abort_unless($profile, 404);

        $payments = $money->payments()->where('user_id', $customer->id)->orderByDesc('created_at')->get();

        return view('admin.customers.show', [
            'customer' => $customer,
            'profile' => $profile,
            'payments' => $payments,
            'spent' => (float) $payments->where('state', 'paid')->sum('amount'),
            'addresses' => $customer->addresses()->get(),
            'family' => $profile->familyMembers()->count(),
            'tickets' => DB::table('support_tickets')->where('customer_profile_id', $profile->id)->whereNull('deleted_at')->latest('id')->limit(5)->get(['id', 'ticket_id', 'subject', 'status']),
            'google' => $customer->authentications()->where('provider', 'google')->exists(),
        ]);
    }
}
