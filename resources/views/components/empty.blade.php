{{-- Friendly message where a list has nothing to show. --}}
@props(['icon' => 'inbox', 'title' => 'Nothing here yet'])
<div {{ $attributes->class('text-center text-body-secondary py-5 px-3') }}>
    <span class="pg-icon bg-body-secondary mb-3"><i class="bi bi-{{ $icon }}"></i></span>
    <div class="fw-semibold text-body">{{ $title }}</div>
    @if (trim($slot) !== '')<div class="small mt-1">{{ $slot }}</div>@endif
</div>
