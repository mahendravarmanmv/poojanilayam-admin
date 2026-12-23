@extends('admin.layouts.app')
@section('title', 'Consultations')

@section('content')
<x-page-head title="Consultations" text="Sessions booked with an astrologer." />

<div class="card border-0 shadow-sm">
    <form method="GET" action="{{ route('admin.astrology.index') }}" class="card-body row g-2">
        <div class="col-12 col-md"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Booking number, customer or astrologer" aria-label="Search consultations"></div>
        <div class="col-12 col-md-4 col-xl-3"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option>@foreach ($statuses as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-primary flex-fill"><i class="bi bi-search"></i> Search</button>@if (request()->hasAny(['search', 'status']))<a class="btn btn-light" href="{{ route('admin.astrology.index') }}">Clear</a>@endif</div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Booking</th><th>Customer</th><th>Astrologer</th><th>Session</th><th class="text-end">Amount</th><th>Status</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td><a href="{{ route('admin.astrology.show', $booking) }}" class="text-body"><span class="d-block fw-semibold">{{ $booking->booking_id }}</span><span class="small text-body-secondary">{{ $booking->service?->name ?? 'Consultation' }}</span></a></td>
                        <td>{{ $booking->customerProfile?->user?->name ?? 'Customer' }}</td>
                        <td>{{ $booking->astrologer?->display_name ?? '-' }}</td>
                        <td><div>{{ $booking->booking_date?->format('d M Y') ?? '-' }}@if ($booking->start_time)<div class="small text-body-secondary">{{ \Illuminate\Support\Carbon::parse($booking->start_time)->format('h:i A') }}</div>@endif</div></td>
                        <td class="text-end fw-semibold">₹{{ number_format((float) $booking->total_amount, 2) }}</td>
                        <td><x-status :value="$booking->status">{{ $statuses[$booking->status] ?? ucfirst($booking->status) }}</x-status></td>
                        <td class="text-end"><a href="{{ route('admin.astrology.show', $booking) }}" class="btn btn-sm btn-outline-primary" aria-label="Open consultation {{ $booking->booking_id }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="stars" title="No consultations found">Consultations customers book appear here.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($bookings->hasPages())<div class="card-footer">{{ $bookings->links() }}</div>@endif
</div>
@endsection
