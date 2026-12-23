@extends('admin.layouts.app')
@section('title', 'Pooja Bookings')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 fw-bold mb-0">Pooja Bookings Directory</h1>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.bookings.index') }}" class="row g-2">
            <div class="col-12 col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Booking #, pooja, name, phone or email">
            </div>
            <div class="col-6 col-md-3">
                <select name="status" class="form-select">
                    <option value="">All Statuses</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ \App\Models\Booking::statusLabel($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <select name="type" class="form-select">
                    <option value="">All Modes</option>
                    <option value="offline" {{ request('type') === 'offline' ? 'selected' : '' }}>In person</option>
                    <option value="online" {{ request('type') === 'online' ? 'selected' : '' }}>Online</option>
                </select>
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-filter me-1"></i> Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Bookings List -->
<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Booking #</th>
                    <th>Customer</th>
                    <th>Pooja Name</th>
                    <th>Type</th>
                    <th>Assigned Pujari</th>
                    <th>Status</th>
                    <th>Amount</th>
                    <th>Scheduled For</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bookings as $booking)
                <tr>
                    <td class="fw-bold">{{ $booking->booking_id ?? '#BK-'.$booking->id }}</td>
                    <td>
					<div class="fw-semibold">
					{{ $booking->devotee_name ?: ($booking->customerProfile?->user?->name ?? 'Guest User') }}
					</div>
					<div class="text-muted small">
					{{ $booking->devotee_phone ?: ($booking->customerProfile?->user?->mobile ?? 'N/A') }}
					</div>
                    </td>
                    <td>{{ $booking->pooja?->name ?? $booking->templePooja?->name ?? 'Pooja' }}@if($booking->package_name)<div class="text-muted small">{{ $booking->package_name }}</div>@endif</td>
                    <td><span class="badge bg-secondary">{{ ($booking->service_mode ?? "offline") === "online" ? "Online" : "In person" }}</span></td>
					<td>
					@php
					$assignment = $booking->assignments->sortByDesc('id')->first();
					@endphp

					@if($assignment?->pujariProfile)
					<span class="text-success fw-medium">
					<i class="bi bi-person-check me-1"></i>
					{{ $assignment->pujariProfile->display_name ?? $assignment->pujariProfile->user?->name ?? 'Assigned' }}
					</span>
					@else
					<span class="text-danger small">
					<i class="bi bi-exclamation-triangle me-1"></i>
					Unassigned
					</span>
					@endif
					</td>
                    <td><span class="badge bg-light text-dark border">{{ \App\Models\Booking::statusLabel($booking->status) }}</span></td>
                    <td class="text-nowrap">
                        <div class="fw-semibold">₹{{ number_format((float) $booking->total_amount, 2) }}</div>
                        @if($booking->payments->contains('payment_status', 'paid'))
                            <div class="small text-success">Paid</div>
                        @else
                            <div class="small text-muted">Not paid</div>
                        @endif
                    </td>
                    <td class="text-nowrap">
                        {{ $booking->booking_date ? $booking->booking_date->format('d M Y') : 'TBD' }}
                        @if($booking->start_time)<div class="small text-muted">{{ \Carbon\Carbon::parse($booking->start_time)->format('h:i A') }}</div>@endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('admin.bookings.show', $booking) }}" class="btn btn-sm btn-outline-primary">
                            Manage <i class="bi bi-arrow-right"></i>
                        </a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center py-4 text-muted">No bookings found matching criteria.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-body py-3">
        {{ $bookings->links() }}
    </div>
</div>
@endsection