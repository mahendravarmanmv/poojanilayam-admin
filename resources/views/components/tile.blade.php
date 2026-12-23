{{-- Number tile above a list; a link when it can filter the list. --}}
@props(['label', 'value', 'icon', 'tone' => 'primary', 'url' => null, 'active' => false, 'note' => null])
@php $tag = $url ? 'a' : 'div'; @endphp
<{{ $tag }} @if ($url) href="{{ $url }}" @endif {{ $attributes->class(['card border-0 shadow-sm h-100 text-body text-decoration-none', 'pg-lift' => $url, 'bg-' . $tone . '-subtle' => $active]) }}>
    <span class="card-body p-3 d-flex align-items-center gap-3">
        <span class="pg-icon bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis d-none d-sm-inline-flex"><i class="bi bi-{{ $icon }}"></i></span>
        <span><span class="d-block fs-5 fw-bold lh-sm">{{ $value }}</span><span class="d-block small text-body-secondary">{{ $label }}</span>@if ($note)<span class="d-block small text-body-secondary">{{ $note }}</span>@endif</span>
    </span>
</{{ $tag }}>
