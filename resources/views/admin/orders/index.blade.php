@extends('admin.layouts.app')
@section('title', 'Store orders')

@section('content')
@php
    $statusLabels = ['awaiting_payment' => 'Awaiting payment', 'pending' => 'New', 'processing' => 'Processing', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];
    $paymentLabels = ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed / cancelled', 'refunded' => 'Refunded'];
    $methodLabels = ['cod' => 'Cash on delivery', 'payu' => 'Online (PayU)', 'razorpay' => 'Online (Razorpay)', 'cashfree' => 'Online (Cashfree, older orders)'];
@endphp
<x-page-head title="Store orders" text="Orders from the Store on the website, newest first." />

<div class="row g-3 mb-3">
    @foreach ([
        ['New orders to pack', (int) ($counts->to_process ?? 0), ['status' => 'pending'], 'inbox', 'primary'],
        ['Processing', (int) ($counts->processing ?? 0), ['status' => 'processing'], 'box-seam', 'info'],
        ['Awaiting online payment', (int) ($counts->awaiting_payment ?? 0), ['status' => 'awaiting_payment'], 'hourglass-split', 'warning'],
        ['Cash to collect', (int) ($counts->cod_to_collect ?? 0), ['payment_method' => 'cod', 'payment_status' => 'pending'], 'cash-coin', 'success'],
    ] as [$label, $count, $query, $icon, $tone])
        <div class="col-6 col-xl-3"><x-tile :label="$label" :value="number_format($count)" :icon="$icon" :tone="$tone" :url="route('admin.orders.index', $query)" :active="request()->only(['status', 'payment_method', 'payment_status']) == $query" /></div>
    @endforeach
</div>

<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.orders.index')" :fields="['search', 'status', 'payment_status', 'payment_method']">
        <div class="col-12 col-xl"><input type="search" name="search" value="{{ request('search') }}" class="form-control" maxlength="100" placeholder="Order number, customer, email or phone" aria-label="Search orders"></div>
        <div class="col-6 col-md-4 col-xl-2"><select name="status" class="form-select" aria-label="Order status" data-auto-submit><option value="">All orders</option>@foreach ($statusLabels as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-6 col-md-4 col-xl-2"><select name="payment_status" class="form-select" aria-label="Payment status" data-auto-submit><option value="">All payments</option>@foreach ($paymentLabels as $value => $label)<option value="{{ $value }}" @selected(request('payment_status') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-md-4 col-xl-2"><select name="payment_method" class="form-select" aria-label="Payment method" data-auto-submit><option value="">All methods</option>@foreach ($methodLabels as $value => $label)<option value="{{ $value }}" @selected(request('payment_method') === $value)>{{ $label }}</option>@endforeach</select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Order</th><th>Customer</th><th>Ordered</th><th class="text-end">Total</th><th>Order status</th><th>Payment</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($orders as $order)
                    @php $status = $order->fulfillment_status ?: $order->status; @endphp
                    <tr>
                        <td><a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold text-body text-nowrap">{{ $order->order_id }}<span class="d-block small fw-normal text-body-secondary">{{ $order->items_count }} {{ \Illuminate\Support\Str::plural('product', $order->items_count) }}</span></a></td>
                        <td><div>{{ $order->customerProfile?->user?->name ?? 'Customer removed' }}<div class="small text-body-secondary text-break">{{ $order->customerProfile?->user?->mobile ?: $order->customerProfile?->user?->email }}</div></div></td>
                        <td class="small text-body-secondary"><x-time :at="$order->placed_at ?? $order->created_at" /></td>
                        <td class="text-end fw-semibold text-nowrap">₹{{ number_format((float) $order->total_amount, 2) }}</td>
                        <td><x-status :value="$status">{{ $statusLabels[$status] ?? ucfirst($status) }}</x-status></td>
                        <td><div><x-status :value="$order->payment_status ?: 'pending'">{{ $paymentLabels[$order->payment_status] ?? ucfirst($order->payment_status ?? 'pending') }}</x-status>@if ($order->payment_method)<div class="small text-body-secondary mt-1">{{ ['cod' => 'Cash on delivery', 'payu' => 'PayU', 'cashfree' => 'Cashfree'][$order->payment_method] ?? $order->payment_method }}</div>@endif</div></td>
                        <td class="text-end"><a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-primary" aria-label="Open order {{ $order->order_id }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="bag" title="No orders found">Change the search, or wait for the next order.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())<div class="card-footer">{{ $orders->links() }}</div>@endif
</div>
@endsection
