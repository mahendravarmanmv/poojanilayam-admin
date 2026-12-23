{{-- Search and filters on top of a list. Put the filter columns inside; the buttons are added here. --}}
@props(['action', 'fields' => ['search']])
<form method="GET" action="{{ $action }}" class="card-body row g-2">
    {{ $slot }}
    <div class="col-12 col-xl-auto d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search"></i> Search</button>
        @if (request()->hasAny($fields))<a class="btn btn-light" href="{{ $action }}">Clear</a>@endif
    </div>
</form>
