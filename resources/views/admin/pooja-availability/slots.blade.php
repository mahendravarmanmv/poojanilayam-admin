
@extends('admin.layouts.app')

@section('title', 'Generated Booking Slots')

@section('content')

<x-page-head title="Booking slots" :text="$schedule->pooja?->name" :back="route('admin.pooja-availability.index')" back-text="Back to pooja availability" />



<div class="card border-0 shadow-sm mb-3">
    <div class="card-body row g-3">
        <x-detail class="col-6 col-lg-3" label="Schedule" :value="$schedule->schedule_type === 'recurring' ? 'Every week' : 'One date'" />
        <x-detail class="col-6 col-lg-3" label="Time" :value="\Illuminate\Support\Carbon::parse($schedule->start_time)->format('h:i A') . ' to ' . \Illuminate\Support\Carbon::parse($schedule->end_time)->format('h:i A')" />
        <x-detail class="col-6 col-lg-3" label="Each slot" :value="$schedule->slot_duration_minutes . ' minutes'" />
        <x-detail class="col-6 col-lg-3" label="Bookings per slot" :value="$schedule->capacity" />
    </div>
</div>
@if ($schedule->status !== 'active')
    <div class="alert alert-warning"><i class="bi bi-lock-fill me-1"></i> This schedule is turned off. Turn it on before managing its slots.</div>
@endif
<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.pooja-availability.slots', $schedule)" :fields="['date', 'status']">
        <div class="col-12 col-sm-6 col-xl"><input type="date" name="date" class="form-control" aria-label="Date" value="{{ request('date') }}" data-auto-submit></div>
        <div class="col-12 col-sm-6 col-xl"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option><option value="available" @selected(request('status') === 'available')>Available</option><option value="blocked" @selected(request('status') === 'blocked')>Blocked</option></select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date</th><th>Time</th><th>Booked</th><th>Being paid</th><th>Left</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($slots as $slot)
                    @php $remaining = max(0, $slot->capacity - $slot->booked_count - $slot->active_locks_count); @endphp
                    <tr>
                        <td class="fw-semibold text-nowrap">{{ $slot->slot_date->format('D, d M Y') }}</td>
                        <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($slot->start_time)->format('h:i A') }} to {{ \Illuminate\Support\Carbon::parse($slot->end_time)->format('h:i A') }}</td>
                        <td>{{ $slot->booked_count }} of {{ $slot->capacity }}</td>
                        <td>{{ $slot->active_locks_count }}</td>
                        <td class="fw-semibold">{{ $remaining }}</td>
                        <td>@if ($slot->status === 'blocked')<x-status value="blocked" />@elseif ($remaining === 0)<x-status tone="warning">Fully booked</x-status>@else<x-status value="available" />@endif</td>
                        <td>
                            <div class="d-flex justify-content-end">
                                @if ($schedule->status !== 'active')
                                    <span class="small text-body-secondary">Schedule off</span>
                                @elseif ($slot->status === 'blocked')
                                    <form method="POST" action="{{ route('admin.pooja-availability.slots.unblock', ['schedule' => $schedule->id, 'slot' => $slot->id]) }}" data-confirm="Unblock this slot?" data-confirm-yes="Unblock" data-confirm-tone="primary">@csrf @method('PATCH')<button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-unlock me-1"></i>Unblock</button></form>
                                @elseif ($slot->status === 'available' && $slot->booked_count == 0 && $slot->bookings_count == 0 && $slot->active_locks_count == 0)
                                    <form method="POST" action="{{ route('admin.pooja-availability.slots.block', ['schedule' => $schedule->id, 'slot' => $slot->id]) }}" data-confirm="Block this slot? Customers will not be able to book it." data-confirm-yes="Block">@csrf @method('PATCH')<button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-lock me-1"></i>Block</button></form>
                                @else
                                    <span class="small text-body-secondary">Has bookings</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="calendar-x" title="No slots found">Change the date or status.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($slots->hasPages())<div class="card-footer">{{ $slots->links() }}</div>@endif
</div>
@endsection
