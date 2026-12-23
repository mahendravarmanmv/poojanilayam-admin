{{-- White card with a title. The "actions" slot sits on the right of the title. --}}
@props(['title' => null, 'icon' => null, 'text' => null, 'flush' => false])
<section {{ $attributes->class('card border-0 shadow-sm') }}>
    @if ($title)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 pt-3 px-md-4 pt-md-4 {{ $flush ? 'pb-3' : '' }}">
            <div>
                <h2 class="h5 mb-0">@if ($icon)<i class="bi bi-{{ $icon }} text-primary me-2"></i>@endif{{ $title }}</h2>
                @if ($text)<p class="small text-body-secondary mb-0 mt-1">{{ $text }}</p>@endif
            </div>
            {{ $actions ?? '' }}
        </div>
    @endif
    @if ($flush){{ $slot }}@else<div class="card-body p-3 p-md-4">{{ $slot }}</div>@endif
</section>
