@extends('admin.layouts.app')
@section('title', 'Cancellations & Refunds')

@section('content')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 fw-bold mb-0">Cancellations &amp; Refunds</h1>
    @if ($pendingCount > 0)
        <span class="badge bg-warning text-dark fs-6">{{ $pendingCount }} {{ \Illuminate\Support\Str::plural('refund', $pendingCount) }} to pay · ₹{{ number_format($pendingTotal, 2) }}</span>
    @endif
</div>

<p class="text-muted small">Bookings customers cancelled from their account. Refunds follow the website's cancellation policy. Pay each pending refund from the PayU dashboard (or Cashfree for payments made before the switch to PayU), then open the booking and mark it paid.</p>

@if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.cancellations.index') }}" class="row g-2">
            <div class="col-12 col-lg-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search booking #, customer name, email, phone" aria-label="Search">
            </div>
            <div class="col-6 col-lg-3">
                <select name="refund_status" class="form-select" aria-label="Refund status">
                    <option value="">All refund statuses</option>
                    @foreach ($refundStatuses as $value => $label)
                        <option value="{{ $value }}" @selected(request('refund_status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-3">
                <select name="type" class="form-select" aria-label="Booking type">
                    <option value="">All booking types</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-lg-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-filter me-1"></i> Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Booking</th>
                    <th>Customer</th>
                    <th>Cancelled</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Refund due</th>
                    <th>Refund</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cancellations as $c)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $c->booking_reference }}</div>
                            <div class="small text-muted">{{ $types[$c->booking_type] ?? ucfirst($c->booking_type) }} · due {{ $c->service_starts_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
                        </td>
                        <td>
                            <div>{{ $c->user?->name ?? '—' }}</div>
                            <div class="small text-muted">{{ $c->user?->email ?: $c->user?->mobile }}</div>
                        </td>
                        <td>
                            <div>{{ $c->cancelled_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
                            <div class="small text-muted">{{ number_format((float) $c->hours_before, 1) }} h notice</div>
                        </td>
                        <td class="text-end">₹{{ number_format((float) $c->paid_amount, 2) }}</td>
                        <td class="text-end fw-semibold">₹{{ number_format((float) $c->refund_amount, 2) }} <span class="small text-muted">({{ $c->refund_percent }}%)</span></td>
                        <td><span class="badge {{ $c->refundBadge() }}">{{ $refundStatuses[$c->refund_status] ?? $c->refund_status }}</span></td>
                        <td class="text-end"><a href="{{ $c->bookingUrl() }}#cancellation" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-5">No cancellations found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($cancellations->hasPages())
        <div class="card-footer bg-body">{{ $cancellations->links() }}</div>
    @endif
</div>
@endsection