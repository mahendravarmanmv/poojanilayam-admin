@extends('admin.layouts.app')
@section('title', 'Priest bookings')

@section('content')
<x-page-head title="Priest bookings" text="Visits booked with a priest on the website, newest first." />

<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.priest-bookings.index')" :fields="['search', 'priest', 'booking_status', 'payment_status']">
        <div class="col-12 col-xl"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Booking number, customer, priest or phone" aria-label="Search bookings"></div>
        <div class="col-12 col-md-4 col-xl-2"><select name="priest" class="form-select" aria-label="Priest" data-auto-submit><option value="">All priests</option>@foreach ($priests as $priest)<option value="{{ $priest->id }}" @selected((string) request('priest') === (string) $priest->id)>{{ $priest->display_name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-4 col-xl-2"><select name="booking_status" class="form-select" aria-label="Booking status" data-auto-submit><option value="">All statuses</option>@foreach ($bookingStatuses as $value => $label)<option value="{{ $value }}" @selected(request('booking_status') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-6 col-md-4 col-xl-2"><select name="payment_status" class="form-select" aria-label="Payment status" data-auto-submit><option value="">All payments</option>@foreach ($paymentStatuses as $value => $label)<option value="{{ $value }}" @selected(request('payment_status') === $value)>{{ $label }}</option>@endforeach</select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Booking</th><th>Customer</th><th>Priest and service</th><th>Date and time</th><th class="text-end">Amount</th><th>Status</th><th>Payment</th><th class="text-end d-none d-xxl-table-cell">Details</th></tr></thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td><a href="{{ route('admin.priest-bookings.show', $booking) }}" class="fw-semibold text-body text-nowrap">{{ $booking->booking_number ?? '#' . $booking->id }}</a></td>
                        <td><div>{{ $booking->first_name }} {{ $booking->last_name }}<div class="small text-body-secondary">{{ $booking->mobile ?: $booking->email }}</div></div></td>
                        <td><div><span class="fw-semibold">{{ $booking->pujariProfile?->display_name ?? 'Priest removed' }}</span><div class="small text-body-secondary">{{ $booking->service_name ?? 'Priest service' }}</div></div></td>
                        <td><div class="text-nowrap">{{ $booking->booking_date ? \Illuminate\Support\Carbon::parse($booking->booking_date)->format('d M Y') : 'Not set' }}@if ($booking->start_time)<div class="small text-body-secondary">{{ \Illuminate\Support\Carbon::parse($booking->start_time)->format('h:i A') }}{{ $booking->end_time ? ' to ' . \Illuminate\Support\Carbon::parse($booking->end_time)->format('h:i A') : '' }}</div>@endif</div></td>
                        <td class="text-end fw-semibold text-nowrap">₹{{ number_format((float) $booking->total_amount, 2) }}</td>
                        <td><x-status :value="$booking->booking_status" :tone="$booking->paymentExpired() ? 'secondary' : null">{{ $booking->statusLabel() }}</x-status></td>
                        <td><x-status :value="$booking->payment_status ?: 'pending'">{{ $paymentStatuses[$booking->payment_status] ?? ucfirst($booking->payment_status ?? 'pending') }}</x-status></td>
                        <td class="text-end d-none d-xxl-table-cell"><a href="{{ route('admin.priest-bookings.show', $booking) }}" class="btn btn-sm btn-outline-primary" aria-label="Open booking {{ $booking->booking_number }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty icon="person-check" title="No priest bookings found">Change the search, or wait for the next booking.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($bookings->hasPages())<div class="card-footer">{{ $bookings->links() }}</div>@endif
</div>
@endsection
