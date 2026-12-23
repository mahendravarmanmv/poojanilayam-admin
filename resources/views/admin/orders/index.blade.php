@extends('admin.layouts.app')

@section('title', 'E-Commerce Orders')

@section('content')
@php
    $statusLabels = ['awaiting_payment' => 'Awaiting payment', 'pending' => 'New', 'processing' => 'Processing', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];
    $paymentLabels = ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed / cancelled', 'refunded' => 'Refunded'];
    $methodLabels = ['cod' => 'Cash on Delivery', 'payu' => 'Online (PayU)', 'cashfree' => 'Online (Cashfree, older orders)'];
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 fw-bold mb-1">E-Commerce Orders Directory</h1>
        <p class="text-muted mb-0 small">Orders placed by customers through the public Store.</p>
    </div>
    <a href="{{ route('admin.store-settings.edit') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear me-1"></i> Store settings</a>
</div>

<div class="row g-3 mb-3">
    @foreach ([
        ['New orders to process', (int) ($counts->to_process ?? 0), ['status' => 'pending'], 'bi-inbox', 'primary'],
        ['Processing', (int) ($counts->processing ?? 0), ['status' => 'processing'], 'bi-gear', 'info'],
        ['Awaiting online payment', (int) ($counts->awaiting_payment ?? 0), ['status' => 'awaiting_payment'], 'bi-hourglass-split', 'warning'],
        ['COD cash to collect', (int) ($counts->cod_to_collect ?? 0), ['payment_method' => 'cod', 'payment_status' => 'pending'], 'bi-cash-coin', 'success'],
    ] as [$label, $count, $query, $icon, $tone])
        <div class="col-6 col-lg-3">
            <a href="{{ route('admin.orders.index', $query) }}" class="card border-0 shadow-sm rounded-4 text-decoration-none h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <span class="fs-4 text-{{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                    <div><div class="fs-4 fw-bold text-dark lh-1">{{ number_format($count) }}</div><small class="text-muted">{{ $label }}</small></div>
                </div>
            </a>
        </div>
    @endforeach
</div>

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.orders.index') }}" class="row g-2">
            <div class="col-lg-4">
                <label class="visually-hidden" for="orderSearch">Search orders</label>
                <input id="orderSearch" type="search" name="search" value="{{ request('search') }}"
                       class="form-control" maxlength="100" placeholder="Search order #, customer, email or phone">
            </div>
            <div class="col-md-4 col-lg-2">
                <label class="visually-hidden" for="orderStatus">Order status</label>
                <select id="orderStatus" name="status" class="form-select">
                    <option value="">All order statuses</option>
                    @foreach ($statusLabels as $status => $label)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-lg-2">
                <label class="visually-hidden" for="paymentStatus">Payment status</label>
                <select id="paymentStatus" name="payment_status" class="form-select">
                    <option value="">All payment statuses</option>
                    @foreach ($paymentLabels as $value => $label)
                        <option value="{{ $value }}" @selected(request('payment_status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-lg-2">
                <label class="visually-hidden" for="paymentMethod">Payment method</label>
                <select id="paymentMethod" name="payment_method" class="form-select">
                    <option value="">All payment methods</option>
                    @foreach ($methodLabels as $value => $label)
                        <option value="{{ $value }}" @selected(request('payment_method') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-search me-1"></i> Filter</button>
                <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Fulfillment</th>
                    <th>Payment</th>
                    <th>Ordered Date</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    @php
                        $status = $order->fulfillment_status ?: $order->status;
                        $badge = match ($status) {
                            'delivered' => 'success',
                            'cancelled' => 'danger',
                            'dispatched' => 'info',
                            'processing' => 'primary',
                            'awaiting_payment' => 'warning',
                            default => 'secondary',
                        };
                        $paymentBadge = match ($order->payment_status) {
                            'paid' => 'text-bg-success',
                            'failed' => 'text-bg-danger',
                            'refunded' => 'text-bg-info',
                            default => 'text-bg-light border text-dark',
                        };
                    @endphp
                    <tr>
                        <td>
                            <span class="fw-bold">{{ $order->order_id }}</span>
                            <small class="d-block text-muted">{{ $order->reference_id }}</small>
                        </td>
                        <td>
                            <span class="fw-semibold">{{ $order->customerProfile?->user?->name ?? 'Customer unavailable' }}</span>
                            <small class="d-block text-muted">{{ $order->customerProfile?->user?->mobile ?: $order->customerProfile?->user?->email }}</small>
                        </td>
                        <td><span class="badge bg-secondary">{{ $order->items_count }} line items</span></td>
                        <td class="fw-bold text-success">{{ $order->currency_code }} {{ number_format((float) $order->total_amount, 2) }}</td>
                        <td><span class="badge text-bg-{{ $badge }}">{{ $statusLabels[$status] ?? ucfirst($status) }}</span></td>
                        <td>
                            <span class="badge {{ $paymentBadge }}">{{ $paymentLabels[$order->payment_status] ?? ucfirst($order->payment_status ?? 'pending') }}</span>
                            @if ($order->payment_method)<small class="d-block text-muted">{{ $methodLabels[$order->payment_method] ?? $order->payment_method }}</small>@endif
                        </td>
                        <td>{{ optional($order->placed_at ?? $order->created_at)->timezone('Asia/Kolkata')?->format('d M Y, h:i A') }}</td>
                        <td class="text-end">
                            <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-primary">
                                Manage <i class="bi bi-arrow-right"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-5 text-muted">No orders found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-body py-3">
        {{ $orders->links() }}
    </div>
</div>
@endsection
