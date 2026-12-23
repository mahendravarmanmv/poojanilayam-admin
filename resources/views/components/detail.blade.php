{{-- One labelled value on a detail page. Put it inside a .row. --}}
@props(['label', 'value' => null])
<div {{ $attributes->class(['col-6 col-md-4' => ! str_contains((string) $attributes->get('class'), 'col')]) }}>
    <div class="small text-body-secondary">{{ $label }}</div>
    <div class="fw-semibold text-break">{{ trim($slot) !== '' ? $slot : ((string) $value !== '' ? $value : '-') }}</div>
</div>
