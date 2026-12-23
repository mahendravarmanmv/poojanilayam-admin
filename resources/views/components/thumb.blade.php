{{-- Small photo in a list; an icon when there is no photo or it cannot be loaded. --}}
@props(['src' => null, 'alt' => '', 'icon' => 'image'])
<span class="pg-thumb rounded-3 bg-body-secondary text-body-secondary d-inline-flex align-items-center justify-content-center overflow-hidden position-relative">
    <i class="bi bi-{{ $icon }}"></i>
    @if ($src)<img src="{{ $src }}" alt="{{ $alt }}" width="48" height="48" loading="lazy" decoding="async" class="position-absolute top-0 start-0 w-100 h-100 object-fit-cover" onerror="this.remove()">@endif
</span>
