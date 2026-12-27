@extends('admin.layouts.app')
@section('title', 'Pooja bookings')

@section('content')
<x-page-head title="Pooja bookings" text="Poojas booked on the website, newest first." />

<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.bookings.index')" :fields="['search', 'status', 'type']">
        <div class="col-12 col-xl"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Booking number, pooja, name, phone or email" aria-label="Search bookings"></div>
        <div class="col-6 col-xl-3"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option>@foreach ($statuses as $st)<option value="{{ $st }}" @selected(request('status') === $st)>{{ \App\Models\Booking::statusLabel($st) }}</option>@endforeach</select></div>
        <div class="col-6 col-xl-2"><select name="type" class="form-select" aria-label="How" data-auto-submit><option value="">In person and online</option><option value="offline" @selected(request('type') === 'offline')>In person</option><option value="online" @selected(request('type') === 'online')>Online</option></select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Booking</th><th>Devotee</th><th>Pooja</th><th>Date and time</th><th>Priest</th><th class="text-end">Amount</th><th>Status</th><th class="text-end d-none d-xxl-table-cell">Details</th></tr></thead>
            <tbody>
                @forelse ($bookings as $booking)
                    @php
                        $assignment = $booking->assignments->sortByDesc('id')->first();
                        $asked = $assignment?->status === \App\Models\BookingAssignment::REQUESTED ? $assignment->pujariProfile : null;
                        $priest = $asked ? null : $assignment?->pujariProfile;
                        $open = in_array($booking->status, ['confirmed', 'assigned', 'in_progress'], true);
                    @endphp
                    <tr>
                        <td><a href="{{ route('admin.bookings.show', $booking) }}" class="fw-semibold text-body text-nowrap">{{ $booking->booking_id ?? '#' . $booking->id }}<span class="d-block small fw-normal text-body-secondary">{{ ($booking->service_mode ?? 'offline') === 'online' ? 'Online' : 'In person' }}</span></a></td>
                        <td><div>{{ $booking->devotee_name ?: ($booking->customerProfile?->user?->name ?? 'Guest') }}<div class="small text-body-secondary">{{ $booking->devotee_phone ?: $booking->customerProfile?->user?->mobile }}</div></div></td>
                        <td><div>{{ $booking->pooja?->name ?? $booking->templePooja?->name ?? 'Pooja' }}@if ($booking->package_name)<div class="small text-body-secondary">{{ $booking->package_name }}</div>@endif</div></td>
                        <td><div class="text-nowrap">{{ $booking->booking_date?->format('d M Y') ?? 'Not set' }}@if ($booking->start_time)<div class="small text-body-secondary">{{ \Illuminate\Support\Carbon::parse($booking->start_time)->format('h:i A') }}</div>@endif</div></td>
                        <td>@if ($priest){{ $priest->display_name ?? $priest->user?->name ?? 'Assigned' }}@elseif ($open)<x-status tone="warning">No priest yet</x-status>@elseif (! $asked)<span class="text-body-secondary">-</span>@endif @if ($asked)<div class="small text-body-secondary">Asked for {{ $asked->display_name }}</div>@endif</td>
                        <td class="text-end"><div class="text-nowrap"><span class="fw-semibold">₹{{ number_format((float) $booking->total_amount, 2) }}</span><div class="small {{ $booking->payments->contains('payment_status', 'paid') ? 'text-success-emphasis' : 'text-body-secondary' }}">{{ $booking->payments->contains('payment_status', 'paid') ? 'Paid' : 'Not paid' }}</div></div></td>
                        <td><x-status :value="$booking->status">{{ \App\Models\Booking::statusLabel($booking->status) }}</x-status></td>
                        <td class="text-end d-none d-xxl-table-cell"><a href="{{ route('admin.bookings.show', $booking) }}" class="btn btn-sm btn-outline-primary" aria-label="Open booking {{ $booking->booking_id }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty icon="calendar2-heart" title="No bookings found">Change the search, or wait for the next booking.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($bookings->hasPages())<div class="card-footer">{{ $bookings->links() }}</div>@endif
</div>
@endsection
