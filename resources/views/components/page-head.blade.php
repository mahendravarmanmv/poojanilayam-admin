{{-- Title row of every page: optional way back, title, one line of help, buttons on the right. --}}
@props(['title', 'text' => null, 'back' => null, 'backText' => 'Back'])
<div {{ $attributes->class('d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4') }}>
    <div class="overflow-hidden">
        @if ($back)
            <a href="{{ $back }}" class="d-inline-flex align-items-center gap-1 small fw-semibold mb-2"><i class="bi bi-arrow-left"></i> {{ $backText }}</a>
        @endif
        <h1 class="h3 mb-0 d-flex flex-wrap align-items-center gap-2">{{ $title }} {{ $badge ?? '' }}</h1>
        @if ($text)
            <p class="text-body-secondary mb-0 mt-1">{{ $text }}</p>
        @endif
    </div>
    @if (trim($slot) !== '')
        <div class="d-flex flex-wrap gap-2">{{ $slot }}</div>
    @endif
</div>
