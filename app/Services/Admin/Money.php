<?php

namespace App\Services\Admin;

use App\Models\Order;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every customer payment of the business in one list. Pooja bookings, priest bookings, store
 * orders and donations keep their payments in their own tables with their own status words;
 * this reads them all with the same columns and the same four states.
 */
class Money
{
    public const PARTS = [
        'pooja' => ['label' => 'Pooja bookings', 'one' => 'Pooja booking', 'icon' => 'flower1', 'route' => 'admin.bookings.show', 'list' => 'admin.bookings.index'],
        'priest' => ['label' => 'Priest bookings', 'one' => 'Priest booking', 'icon' => 'person-check', 'route' => 'admin.priest-bookings.show', 'list' => 'admin.priest-bookings.index'],
        'store' => ['label' => 'Store orders', 'one' => 'Store order', 'icon' => 'bag-check', 'route' => 'admin.orders.show', 'list' => 'admin.orders.index'],
        'donation' => ['label' => 'Donations', 'one' => 'Donation', 'icon' => 'heart', 'route' => 'admin.donations.show', 'list' => 'admin.donations.index'],
    ];

    public const STATES = ['paid' => 'Paid', 'pending' => 'Not finished', 'failed' => 'Failed', 'refunded' => 'Refunded'];

    public const GATEWAYS = ['payu' => 'PayU', 'razorpay' => 'Razorpay', 'cashfree' => 'Cashfree', 'cod' => 'Cash on delivery'];

    /** Payments of one part of the business, or of all of them. */
    public function payments(?string $part = null): Builder
    {
        $queries = $part ? [$this->{$part}()] : [$this->pooja(), $this->priest(), $this->store(), $this->donation()];
        $all = array_shift($queries);
        foreach ($queries as $query) {
            $all->unionAll($query);
        }

        return DB::query()->fromSub($all, 'p');
    }

    public static function gatewayLabel(?string $gateway): string
    {
        return self::GATEWAYS[$gateway] ?? ($gateway ? ucfirst($gateway) : 'Not recorded');
    }

    private function state(string $column): string
    {
        return "CASE WHEN {$column} IN ('paid','success','successful') THEN 'paid' WHEN {$column} IN ('refunded') THEN 'refunded'"
            . " WHEN {$column} IN ('failed','cancelled','expired') THEN 'failed' ELSE 'pending' END";
    }

    private function pooja(): Builder
    {
        return DB::table('booking_payments as bp')
            ->join('bookings as b', 'b.id', '=', 'bp.booking_id')
            ->leftJoin('customer_profiles as cp', 'cp.id', '=', 'b.customer_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'cp.user_id')
            ->selectRaw("'pooja' as part, b.id as item_id, b.booking_id as reference, bp.gateway as gateway, bp.gateway_order_id as gateway_order, bp.gateway_payment_id as gateway_payment,"
                . ' bp.amount as amount, ' . $this->state('bp.payment_status') . ' as state, bp.created_at as created_at, bp.paid_at as paid_at,'
                . ' COALESCE(NULLIF(b.devotee_name, ""), u.name) as customer, COALESCE(b.devotee_email, u.email) as email, COALESCE(b.devotee_phone, u.mobile) as mobile, cp.user_id as user_id');
    }

    private function priest(): Builder
    {
        return DB::table('priest_booking_payments as pp')
            ->join('priest_bookings as b', 'b.id', '=', 'pp.priest_booking_id')
            ->selectRaw("'priest' as part, b.id as item_id, b.booking_number as reference, pp.gateway as gateway, pp.gateway_order_id as gateway_order, pp.gateway_payment_id as gateway_payment,"
                . ' pp.amount as amount, ' . $this->state('pp.payment_status') . ' as state, pp.created_at as created_at, pp.paid_at as paid_at,'
                . " CONCAT(b.first_name, ' ', b.last_name) as customer, b.email as email, b.mobile as mobile, b.user_id as user_id");
    }

    private function store(): Builder
    {
        return DB::table('payments as sp')
            ->join('orders as o', 'o.id', '=', 'sp.payable_id')
            ->leftJoin('customer_profiles as cp', 'cp.id', '=', 'o.customer_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'cp.user_id')
            ->where('sp.payable_type', Order::class)
            ->selectRaw("'store' as part, o.id as item_id, o.order_id as reference, sp.gateway_name as gateway,"
                // Razorpay refunds and searches go by the payment id (pay_...), which is kept beside its order id.
                . " CASE WHEN sp.gateway_name = 'razorpay' THEN sp.gateway_reference ELSE sp.reference_id END as gateway_order,"
                . " CASE WHEN sp.gateway_name = 'razorpay' THEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(sp.metadata, '$.gateway_payment_id')), sp.gateway_reference) ELSE sp.gateway_reference END as gateway_payment,"
                . ' sp.amount as amount, ' . $this->state('sp.status') . ' as state, sp.created_at as created_at, sp.paid_at as paid_at,'
                . ' u.name as customer, u.email as email, u.mobile as mobile, cp.user_id as user_id');
    }

    private function donation(): Builder
    {
        $latest = fn (string $column) => "(SELECT dp.{$column} FROM donation_payments dp WHERE dp.donation_id = d.id ORDER BY dp.id DESC LIMIT 1)";

        return DB::table('donations as d')
            ->leftJoin('customer_profiles as cp', 'cp.id', '=', 'd.customer_profile_id')
            ->whereNull('d.deleted_at')
            ->selectRaw("'donation' as part, d.id as item_id, d.donation_id as reference, {$latest('gateway')} as gateway, {$latest('gateway_order_id')} as gateway_order,"
                . " COALESCE({$latest('gateway_payment_id')}, d.payment_reference) as gateway_payment, d.amount as amount, " . $this->state('d.status') . ' as state,'
                . ' d.created_at as created_at, d.paid_at as paid_at, d.donor_name as customer, d.donor_email as email, d.donor_mobile as mobile, cp.user_id as user_id');
    }
}
