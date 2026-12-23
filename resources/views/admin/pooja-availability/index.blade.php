
@extends('admin.layouts.app')

@section('title', 'Pooja Availability')

@section('content')
<x-page-head title="Pooja availability" text="Booking schedules and time slots of each pooja." />




<div class="row g-3 mb-3">
    <div class="col-6 col-xl"><x-tile label="Active schedules" :value="$activeSchedulesCount" icon="calendar-check" /></div>
    <div class="col-6 col-xl"><x-tile label="Slots made" :value="number_format($slotSummary['total'])" icon="grid" /></div>
    <div class="col-6 col-xl"><x-tile label="Available" :value="number_format($slotSummary['available'])" icon="check2-circle" tone="success" /></div>
    <div class="col-6 col-xl"><x-tile label="Fully booked" :value="number_format($slotSummary['fully_booked'])" icon="person-fill" tone="warning" /></div>
    <div class="col-12 col-xl"><x-tile label="Blocked" :value="number_format($slotSummary['blocked'])" icon="slash-circle" tone="danger" /></div>
</div>

{{-- Add Availability --}}
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header">
        <h2 class="h5 mb-0"><i class="bi bi-plus-circle text-primary me-2"></i>Add a schedule</h2>
    </div>

    <div class="card-body">
        <form method="POST" action="{{ route('admin.pooja-availability.store') }}">
            @csrf

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Select Pooja <span class="text-danger">*</span></label>
                    <select class="form-select" name="pooja_id" required>
                        <option value="">Choose a pooja</option>
                        @foreach($poojas as $pooja)
                            <option value="{{ $pooja->id }}"
                                {{ old('pooja_id') == $pooja->id ? 'selected' : '' }}>
                                {{ $pooja->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Schedule Type <span class="text-danger">*</span></label>
                    <select class="form-select" id="schedule_type" name="schedule_type" required>
                        <option value="recurring" {{ old('schedule_type', 'recurring') === 'recurring' ? 'selected' : '' }}>
                            Recurring Weekly
                        </option>
                        <option value="specific_date" {{ old('schedule_type') === 'specific_date' ? 'selected' : '' }}>
                            Specific Date
                        </option>
                        <option value="date_range" {{ old('schedule_type') === 'date_range' ? 'selected' : '' }}>
                            Date Range
                        </option>
                        <option value="multiple_dates" {{ old('schedule_type') === 'multiple_dates' ? 'selected' : '' }}>
                            Multiple Dates
                        </option>
                    </select>
                </div>

                <div class="col-md-4" id="dayOfWeekSection">
                    <label class="form-label">Day of Week <span class="text-danger">*</span></label>
                    <select class="form-select" name="day_of_week" id="day_of_week">
                        <option value="">Select Day</option>
                        @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $index => $day)
                            <option value="{{ $index }}" {{ old('day_of_week') == $index ? 'selected' : '' }}>
                                {{ $day }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4 d-none" id="scheduleDateSection">
                    <label class="form-label">Schedule Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="schedule_date"
                           id="schedule_date" value="{{ old('schedule_date') }}">
                </div>

                <div class="col-md-4 d-none" id="rangeStartSection">
                    <label class="form-label">Start Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="range_start_date"
                           id="range_start_date" value="{{ old('range_start_date') }}">
                </div>

                <div class="col-md-4 d-none" id="rangeEndSection">
                    <label class="form-label">End Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="range_end_date"
                           id="range_end_date" value="{{ old('range_end_date') }}">
                </div>

                <div class="col-12 d-none" id="multipleDatesSection">
                    <label class="form-label">Select Dates <span class="text-danger">*</span></label>
                    <div id="multipleDatesContainer">
                        @foreach(old('schedule_dates', ['']) as $date)
                            <div class="row g-2 mb-2 date-input-row">
                                <div class="col-md-4">
                                    <input type="date" class="form-control"
                                           name="schedule_dates[]" value="{{ $date }}">
                                </div>
                                <div class="col-auto">
                                    <button type="button" class="btn btn-outline-danger remove-date">
                                        Remove
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addDateBtn">
                        <i class="bi bi-plus-circle me-1"></i>Add Another Date
                    </button>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Start Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control" name="start_time"
                           value="{{ old('start_time') }}" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">End Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control" name="end_time"
                           value="{{ old('end_time') }}" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Slot Duration (Minutes) <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" name="slot_duration_minutes"
                           min="5" max="1440" value="{{ old('slot_duration_minutes', 60) }}" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Capacity per Slot <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" name="capacity"
                           min="1" max="1000" value="{{ old('capacity', 1) }}" required>
                </div>

                <div class="col-md-12">
                    <label class="form-label">Notes (Optional)</label>
                    <textarea class="form-control" name="notes" rows="2">{{ old('notes') }}</textarea>
                </div>
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-primary">
                    Add schedule
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Existing Schedules --}}
<x-panel title="Schedules" icon="calendar3" flush>
    <div class="border-top"><x-filters :action="route('admin.pooja-availability.index')" :fields="['pooja_id', 'status']">
        <div class="col-12 col-sm-8 col-xl"><select name="pooja_id" class="form-select" aria-label="Pooja" data-auto-submit><option value="">All poojas</option>@foreach ($poojas as $pooja)<option value="{{ $pooja->id }}" @selected(request('pooja_id') == $pooja->id)>{{ $pooja->name }}</option>@endforeach</select></div>
        <div class="col-12 col-sm-4 col-xl-3"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option></select></div>
    </x-filters></div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Pooja</th><th>When</th><th>Each slot</th><th>Slots</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($schedules as $schedule)
                    @php $when = $schedule->schedule_type === 'recurring' ? 'Every ' . (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][$schedule->day_of_week] ?? 'week') : ($schedule->schedule_date?->format('D, d M Y') ?? '-'); @endphp
                    <tr>
                        <td class="fw-semibold">{{ $schedule->pooja?->name ?? 'Deleted pooja' }}</td>
                        <td><div><span class="text-nowrap">{{ $when }}</span><div class="small text-body-secondary text-nowrap">{{ \Illuminate\Support\Carbon::parse($schedule->start_time)->format('h:i A') }} to {{ \Illuminate\Support\Carbon::parse($schedule->end_time)->format('h:i A') }}</div></div></td>
                        <td><div>{{ $schedule->slot_duration_minutes }} min<div class="small text-body-secondary">{{ $schedule->capacity }} {{ Str::plural('booking', $schedule->capacity) }}</div></div></td>
                        <td><a href="{{ route('admin.pooja-availability.slots', $schedule) }}" class="fw-semibold">{{ $schedule->booking_slots_count }}</a></td>
                        <td><x-status :value="$schedule->status" /></td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.pooja-availability.slots', $schedule) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Slots of {{ $schedule->pooja?->name }}, {{ $when }}">See slots</a>
                                <div class="dropdown">
                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="dropdown" data-bs-strategy="fixed" aria-expanded="false" aria-label="More for {{ $schedule->pooja?->name }}, {{ $when }}"><i class="bi bi-three-dots-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="{{ route('admin.pooja-availability.edit', $schedule) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                        <li><form method="POST" action="{{ route('admin.pooja-availability.toggle-status', $schedule) }}">@csrf @method('PATCH')<button type="submit" class="dropdown-item"><i class="bi bi-power me-2"></i>{{ $schedule->status === 'active' ? 'Turn off' : 'Turn on' }}</button></form></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><form method="POST" action="{{ route('admin.pooja-availability.destroy', $schedule) }}" data-confirm="Remove this schedule from availability? Existing booking records will be retained." data-confirm-yes="Remove">@csrf @method('DELETE')<button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Remove</button></form></li>
                                    </ul>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="calendar-x" title="No schedules found">Add one above so customers can choose a date and time.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($schedules->hasPages())<div class="card-footer">{{ $schedules->links() }}</div>@endif
</x-panel>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const type = document.getElementById('schedule_type');

    const sections = {
        recurring: document.getElementById('dayOfWeekSection'),
        specific: document.getElementById('scheduleDateSection'),
        rangeStart: document.getElementById('rangeStartSection'),
        rangeEnd: document.getElementById('rangeEndSection'),
        multiple: document.getElementById('multipleDatesSection')
    };

    const fields = {
        day: document.getElementById('day_of_week'),
        date: document.getElementById('schedule_date'),
        rangeStart: document.getElementById('range_start_date'),
        rangeEnd: document.getElementById('range_end_date')
    };

    function toggleField(element, field, visible) {
        element.classList.toggle('d-none', !visible);
        if (field) {
            field.required = visible;
            field.disabled = !visible;
        }
    }

    function updateScheduleFields() {
        const value = type.value;

        toggleField(sections.recurring, fields.day, value === 'recurring');
        toggleField(sections.specific, fields.date, value === 'specific_date');
        toggleField(sections.rangeStart, fields.rangeStart, value === 'date_range');
        toggleField(sections.rangeEnd, fields.rangeEnd, value === 'date_range');

        sections.multiple.classList.toggle('d-none', value !== 'multiple_dates');

        document.querySelectorAll('#multipleDatesContainer input').forEach(input => {
            input.required = value === 'multiple_dates';
            input.disabled = value !== 'multiple_dates';
        });
    }

    type.addEventListener('change', updateScheduleFields);
    updateScheduleFields();

    document.getElementById('addDateBtn').addEventListener('click', function () {
        const row = document.createElement('div');
        row.className = 'row g-2 mb-2 date-input-row';
        row.innerHTML = `
            <div class="col-md-4">
                <input type="date" class="form-control" name="schedule_dates[]" required>
            </div>
            <div class="col-auto">
                <button type="button" class="btn btn-outline-danger remove-date">Remove</button>
            </div>
        `;
        document.getElementById('multipleDatesContainer').appendChild(row);
    });

    document.getElementById('multipleDatesContainer').addEventListener('click', function (event) {
        if (event.target.closest('.remove-date')) {
            const rows = this.querySelectorAll('.date-input-row');
            if (rows.length > 1) {
                event.target.closest('.date-input-row').remove();
            }
        }
    });
});
</script>
@endsection
