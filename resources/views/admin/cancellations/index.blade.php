@extends('admin.layouts.app')
@section('title', 'Cancellations & Refunds')

@section('content')
<x-page-head title="Cancellations and refunds" text="Bookings customers cancelled from their account." />

@if ($pendingCount > 0)
    <div class="alert alert-warning d-flex gap-3 align-items-start">
        <i class="bi bi-arrow-counterclockwise fs-4 lh-1"></i>
        <div><strong>{{ $pendingCount }} {{ \Illuminate\Support\Str::plural('refund', $pendingCount) }} to pay, ₹{{ number_format($pendingTotal, 2) }} in total.</strong><br>Send each refund from the PayU dashboard (Cashfree for payments made before the switch to PayU), then open the booking and mark it paid.</div>
    </div>
@endif

<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.cancellations.index')" :fields="['search', 'refund_status', 'type']">
        <div class="col-12 col-xl"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Booking number, name, email or phone" aria-label="Search cancellations"></div>
        <div class="col-6 col-xl-3"><select name="refund_status" class="form-select" aria-label="Refund status" data-auto-submit><option value="">All refunds</option>@foreach ($refundStatuses as $value => $label)<option value="{{ $value }}" @selected(request('refund_status') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-6 col-xl-2"><select name="type" class="form-select" aria-label="Booking type" data-auto-submit><option value="">All bookings</option>@foreach ($types as $value => $label)<option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>@endforeach</select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Booking</th><th>Customer</th><th>Was booked for</th><th>Cancelled</th><th class="text-end">Paid</th><th class="text-end">Refund due</th><th>Refund</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($cancellations as $c)
                    <tr>
                        <td><a href="{{ $c->bookingUrl() }}#cancellation" class="fw-semibold text-body">{{ $c->booking_reference }}<span class="d-block small fw-normal text-body-secondary">{{ $types[$c->booking_type] ?? ucfirst($c->booking_type) }}</span></a></td>
                        <td><div>{{ $c->user?->name ?? 'Customer' }}<div class="small text-body-secondary text-break">{{ $c->user?->email ?: $c->user?->mobile }}</div></div></td>
                        <td><x-time :at="$c->service_starts_at" /></td>
                        <td><div><x-time :at="$c->cancelled_at" /><div class="small text-body-secondary">{{ number_format((float) $c->hours_before, 1) }} hours before</div></div></td>
                        <td class="text-end">₹{{ number_format((float) $c->paid_amount, 2) }}</td>
                        <td class="text-end"><div class="text-nowrap"><span class="fw-semibold">₹{{ number_format((float) $c->refund_amount, 2) }}</span><div class="small text-body-secondary">{{ $c->refund_percent }}%</div></div></td>
                        <td><x-status :value="$c->refund_status">{{ $refundStatuses[$c->refund_status] ?? $c->refund_status }}</x-status></td>
                        <td class="text-end"><a href="{{ $c->bookingUrl() }}#cancellation" class="btn btn-sm btn-outline-primary" aria-label="Open {{ $c->booking_reference }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty icon="check2-circle" title="No cancellations found">Bookings customers cancel appear here with the refund due.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($cancellations->hasPages())<div class="card-footer">{{ $cancellations->links() }}</div>@endif
</div>
@endsection
