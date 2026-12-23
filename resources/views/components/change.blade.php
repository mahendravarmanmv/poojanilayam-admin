{{-- Up or down compared with the time before. --}}
@props(['value' => null, 'light' => false])
@if ($value === null)
    <span class="{{ $light ? 'text-white-50' : 'text-body-secondary' }}">No earlier numbers</span>
@else
    <span class="{{ $light ? 'text-white' : ($value < 0 ? 'text-danger-emphasis' : 'text-success-emphasis') }} fw-semibold"><i class="bi bi-arrow-{{ $value < 0 ? 'down' : 'up' }}-right"></i> {{ number_format(abs($value)) }}%</span>
    <span class="{{ $light ? 'text-white-50' : 'text-body-secondary' }}">vs the time before</span>
@endif
