@extends('admin.layouts.app')
@section('title', 'Order ' . $order->order_id)

@section('content')
@php
    $statusLabels = ['awaiting_payment' => 'Awaiting payment', 'pending' => 'New', 'processing' => 'Processing', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];
    $paymentLabels = ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed / cancelled', 'refunded' => 'Refunded'];
    $methodLabels = ['cod' => 'Cash on delivery', 'payu' => 'Online (PayU)', 'razorpay' => 'Online (Razorpay)', 'cashfree' => 'Online (Cashfree, older orders)'];
    $currentStatus = $order->fulfillment_status ?: $order->status;
    $paysOnline = in_array($order->payment_method, ['payu', 'razorpay', 'cashfree'], true);
    $unpaidOnline = $paysOnline && ! in_array($order->payment_status, ['paid', 'refunded'], true);
    $customer = $order->customerProfile?->user;
    $rupees = fn ($amount) => '₹' . number_format((float) $amount, 2);
@endphp
<x-page-head :title="$order->order_id" :text="'Placed ' . optional($order->placed_at ?? $order->created_at)->timezone('Asia/Kolkata')?->format('d M Y, h:i A')" :back="route('admin.orders.index')" back-text="Back to store orders">
    <x-slot:badge><x-status :value="$currentStatus">{{ $statusLabels[$currentStatus] ?? ucfirst($currentStatus) }}</x-status></x-slot:badge>
    @if ($customer?->mobile)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $customer->mobile) }}" class="btn btn-outline-primary"><i class="bi bi-telephone me-1"></i> Call customer</a>@endif
</x-page-head>

@if ($unpaidOnline && $currentStatus === 'awaiting_payment')
    <div class="alert alert-warning"><i class="bi bi-hourglass-split me-1"></i> The customer has not paid yet. Stock is held{{ $order->payment_due_at ? ' until ' . $order->payment_due_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') : '' }}; after that the order is cancelled automatically. Do not pack or ship it.</div>
@elseif ($currentStatus === 'cancelled' && $order->payment_status === 'paid' && $paysOnline)
    <div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i> This order is cancelled but was paid online. Issue the refund of {{ $rupees($order->total_amount) }} from the {{ \App\Services\Admin\Money::gatewayLabel($order->payment_method) }} dashboard if it has not been refunded already.</div>
@endif
@if ($order->admin_notes)<div class="alert alert-info"><strong>System note:</strong> {{ $order->admin_notes }}</div>@endif

<div class="row g-3">
    <div class="col-12 col-lg-8 d-flex flex-column gap-3">
        <x-panel title="Products" icon="box-seam" flush>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Product</th><th class="text-end">Price</th><th class="text-center">Quantity</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        @forelse ($order->items as $item)
                            <tr>
                                <td><div><span class="fw-semibold">{{ $item->product_name }}</span><div class="small text-body-secondary">{{ $item->product_sku ?: $item->product?->sku }}</div></div></td>
                                <td class="text-end">{{ $rupees($item->unit_price) }}</td>
                                <td class="text-center">{{ $item->quantity }}</td>
                                <td class="text-end fw-semibold">{{ $rupees($item->line_total) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-body-secondary py-4">No products are attached to this order.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="row justify-content-end g-0 border-top p-3 p-md-4">
                <div class="col-12 col-sm-8 col-md-6">
                    @foreach (array_filter(['Subtotal' => $rupees($order->subtotal), 'Discount' => (float) $order->discount_amount > 0 ? '- ' . $rupees($order->discount_amount) : null, 'Tax' => $rupees($order->tax_amount), 'Delivery' => $rupees($order->shipping_amount)]) as $label => $amount)
                        <div class="d-flex justify-content-between mb-2"><span class="text-body-secondary">{{ $label }}</span><span>{{ $amount }}</span></div>
                    @endforeach
                    <div class="d-flex justify-content-between align-items-baseline border-top pt-3 mt-3"><span class="fw-semibold">Total</span><span class="fs-4 fw-bold">{{ $rupees($order->total_amount) }}</span></div>
                </div>
            </div>
        </x-panel>

        <x-panel title="Delivery address" icon="geo-alt">
            @if ($shippingAddress)
                <address class="mb-0"><span class="fw-semibold">{{ $shippingAddress->name }}</span><br>{{ $shippingAddress->phone }}<br>{{ collect([$shippingAddress->address_line_1, $shippingAddress->address_line_2, $shippingAddress->landmark])->filter()->implode(', ') }}<br>{{ $shippingAddress->city }}, {{ $shippingAddress->state }} {{ $shippingAddress->postal_code }}<br>{{ $shippingAddress->country }}</address>
            @else
                <p class="text-body-secondary mb-0">No delivery address was saved with this order.</p>
            @endif
            @if ($order->customer_notes)<div class="border-top mt-3 pt-3"><strong>Customer note:</strong> {{ $order->customer_notes }}</div>@endif
        </x-panel>

        <x-panel title="History" icon="clock-history">
            <ul class="list-unstyled pg-timeline mb-0">
                @forelse ($order->statusHistories->sortByDesc('changed_at') as $history)
                    <li><div class="fw-semibold">{{ $statusLabels[$history->to_status] ?? ucfirst($history->to_status) }}</div>@if ($history->remarks)<div>{{ $history->remarks }}</div>@endif<div class="small text-body-secondary"><x-time :at="$history->changed_at" />, by {{ $history->changedBy?->name ?? ucfirst($history->source ?: 'system') }}</div></li>
                @empty
                    <li class="text-body-secondary">No status history recorded.</li>
                @endforelse
            </ul>
        </x-panel>
    </div>

    <div class="col-12 col-lg-4 d-flex flex-column gap-3">
        <x-panel title="Change status" icon="sliders">
            @if ($currentStatus === 'cancelled')
                <p class="text-body-secondary mb-0">Cancelled orders cannot be opened again.</p>
            @elseif ($currentStatus === 'delivered')
                <p class="text-body-secondary mb-0">This order has been delivered.</p>
            @else
                <form action="{{ route('admin.orders.status', $order) }}" method="POST">
                    @csrf
                    <label for="status" class="form-label">New status</label>
                    <select id="status" name="status" class="form-select" required>@foreach ($unpaidOnline ? ['cancelled'] : ($currentStatus === 'dispatched' ? ['dispatched', 'delivered', 'cancelled'] : ['pending', 'processing', 'cancelled']) as $status)<option value="{{ $status }}" @selected(old('status', $currentStatus) === $status)>{{ $statusLabels[$status] ?? ucfirst($status) }}</option>@endforeach</select>
                    <label for="notes" class="form-label mt-3">Reason or note</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="1000" class="form-control" required>{{ old('notes') }}</textarea>
                    <button type="submit" class="btn btn-primary w-100 mt-3">Save status</button>
                </form>
            @endif
        </x-panel>

        <x-panel title="Payment" icon="credit-card">
            <div class="row g-3">
                <x-detail class="col-6" label="Status"><x-status :value="$order->payment_status ?: 'pending'">{{ $paymentLabels[$order->payment_status] ?? ucfirst($order->payment_status ?? 'pending') }}</x-status></x-detail>
                <x-detail class="col-6" label="Method" :value="$methodLabels[$order->payment_method] ?? 'Not recorded'" />
            </div>
            @foreach ($order->payments as $payment)
                <div class="bg-body-tertiary rounded-3 p-3 mt-3 small">
                    <div class="d-flex justify-content-between gap-2 mb-1"><span class="fw-semibold text-break">{{ $payment->gateway_reference ?: $payment->payment_id }}</span><x-status :value="$payment->status" /></div>
                    <span class="text-body-secondary">{{ $rupees($payment->amount) }}@if ($payment->paid_at), paid <x-time :at="$payment->paid_at" />@endif</span>
                    @if ($payment->gateway_name === 'razorpay' && ! empty($payment->metadata['gateway_payment_id']))<div class="text-body-secondary text-break">Razorpay payment ID: {{ $payment->metadata['gateway_payment_id'] }}</div>@endif
                    @if (! empty($payment->metadata['refunded_amount']))<div class="fw-semibold">Refunded {{ $rupees($payment->metadata['refunded_amount']) }}@if ($payment->refunded_at), <x-time :at="$payment->refunded_at" />@endif</div>@endif
                    @if ($payment->failure_reason)<div class="text-danger-emphasis">{{ $payment->failure_reason }}</div>@endif
                </div>
            @endforeach
            @if ($order->payment_method === 'cod' && $order->payment_status !== 'paid' && $currentStatus !== 'cancelled')
                <form action="{{ route('admin.orders.mark-paid', $order) }}" method="POST" class="mt-3" data-confirm="Record that the cash for this order has been collected?" data-confirm-yes="Cash collected" data-confirm-tone="success">
                    @csrf
                    <button type="submit" class="btn btn-outline-success w-100"><i class="bi bi-cash-coin me-1"></i> Mark cash collected</button>
                    <div class="form-text">Marking the order Delivered also records the cash as collected.</div>
                </form>
            @endif
        </x-panel>

        <x-panel title="Dispatch and tracking" icon="truck">
            @forelse ($order->shipments as $shipment)
                <div class="bg-body-tertiary rounded-3 p-3 mb-3">
                    <div class="d-flex justify-content-between gap-2"><strong>{{ $shipment->carrier_name ?: 'Carrier' }}</strong><x-status :value="$shipment->status" /></div>
                    <div class="small mt-2">Tracking: {{ $shipment->tracking_number ?: 'Not assigned' }}</div>
                    @if ($shipment->tracking_url)<a href="{{ $shipment->tracking_url }}" target="_blank" rel="noopener noreferrer">Track shipment</a>@endif
                    @foreach ($shipment->deliveryPartnerAssignments as $assignment)<div class="small text-body-secondary mt-1">Delivery partner: {{ $assignment->deliveryPartnerProfile?->display_name ?? 'Not available' }}</div>@endforeach
                </div>
            @empty
                <p class="text-body-secondary">Not dispatched yet.</p>
            @endforelse

            @if ($unpaidOnline && $currentStatus !== 'cancelled')
                <p class="text-body-secondary mb-0">Dispatch opens once the online payment is received.</p>
            @elseif (! in_array($currentStatus, ['delivered', 'cancelled'], true))
                <form action="{{ route('admin.orders.dispatch', $order) }}" method="POST">
                    @csrf
                    @if ($deliveryPartners->isNotEmpty())
                        <label for="delivery_partner_id" class="form-label">Delivery partner (optional)</label>
                        <select id="delivery_partner_id" name="delivery_partner_id" class="form-select mb-3"><option value="">None, use a courier</option>@foreach ($deliveryPartners as $partner)<option value="{{ $partner->id }}" @selected(old('delivery_partner_id') == $partner->id)>{{ $partner->display_name }}{{ $partner->mobile ? ', ' . $partner->mobile : '' }}</option>@endforeach</select>
                    @endif
                    <label for="carrier_name" class="form-label">Courier name</label>
                    <input id="carrier_name" name="carrier_name" class="form-control @error('carrier_name') is-invalid @enderror" maxlength="191" value="{{ old('carrier_name', $order->shipments->last()?->carrier_name) }}" placeholder="India Post, DTDC, own delivery" @required($deliveryPartners->isEmpty())>
                    @error('carrier_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label for="tracking_number" class="form-label mt-3">Tracking number</label>
                    <input id="tracking_number" name="tracking_number" class="form-control @error('tracking_number') is-invalid @enderror" maxlength="191" value="{{ old('tracking_number', $order->shipments->last()?->tracking_number) }}" required>
                    @error('tracking_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label for="shipping_notes" class="form-label mt-3">Notes</label>
                    <textarea id="shipping_notes" name="shipping_notes" rows="2" maxlength="1000" class="form-control">{{ old('shipping_notes') }}</textarea>
                    <button type="submit" class="btn btn-success w-100 mt-3">{{ $currentStatus === 'dispatched' ? 'Update dispatch details' : 'Mark as dispatched' }}</button>
                </form>
            @endif
        </x-panel>

        <x-panel title="Customer" icon="person">
            @if ($customer)
                <a href="{{ route('admin.customers.show', $customer->id) }}" class="fw-semibold">{{ $customer->name }}</a>
                @if ($customer->mobile)<div>{{ $customer->mobile }}</div>@endif
                @if ($customer->email)<div class="text-break"><a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a></div>@endif
            @else
                <p class="text-body-secondary mb-0">The customer's account is not available.</p>
            @endif
        </x-panel>
    </div>
</div>
@endsection
