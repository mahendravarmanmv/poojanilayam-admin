@extends('admin.layouts.app')
@section('title', 'Poojas')

@section('content')
<x-page-head title="Poojas" text="The one pooja list. Priests choose from it and set their own prices.">
    <a href="{{ route('admin.priest-poojas.index') }}" class="btn btn-outline-primary"><i class="bi bi-link-45deg me-1"></i> Match priest poojas @if ($unlinkedCount)<span class="badge text-bg-warning ms-1">{{ $unlinkedCount }}</span>@endif</a>
    <a href="{{ route('admin.poojas.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add pooja</a>
</x-page-head>

@php $requests = request('status') === 'pending'; @endphp
<ul class="nav nav-pills gap-1 mb-3">
    <li class="nav-item"><a class="nav-link {{ $archived || $requests ? '' : 'active' }}" href="{{ route('admin.poojas.index') }}" @if (! $archived && ! $requests) aria-current="page" @endif>All poojas</a></li>
    <li class="nav-item"><a class="nav-link {{ $requests ? 'active' : '' }}" href="{{ route('admin.poojas.index', ['status' => 'pending']) }}" @if ($requests) aria-current="page" @endif><i class="bi bi-hourglass-split me-1"></i> To approve <span class="badge rounded-pill {{ $requests ? 'text-bg-light' : ($requestCount ? 'text-bg-warning' : 'bg-secondary-subtle text-secondary-emphasis') }} ms-1">{{ $requestCount }}</span></a></li>
    <li class="nav-item"><a class="nav-link {{ $archived ? 'active' : '' }}" href="{{ route('admin.poojas.index', ['status' => 'archived']) }}" @if ($archived) aria-current="page" @endif><i class="bi bi-archive me-1"></i> Archived <span class="badge rounded-pill {{ $archived ? 'text-bg-light' : 'bg-secondary-subtle text-secondary-emphasis' }} ms-1">{{ $archivedCount }}</span></a></li>
</ul>

<div class="card border-0 shadow-sm">
    <form action="{{ route('admin.poojas.index') }}" method="GET" class="card-body row g-2">
        @if ($archived)<input type="hidden" name="status" value="archived">@endif
        <div class="col-12 col-xl"><input type="search" name="search" class="form-control" placeholder="Search pooja name" aria-label="Search pooja name" value="{{ request('search') }}"></div>
        <div class="col-12 col-sm-4 col-xl-3"><select name="category_id" class="form-select" aria-label="Category" data-auto-submit><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select></div>
        <div class="col-6 col-sm-4 col-xl-2"><select name="filter_type" class="form-select" aria-label="Type" data-auto-submit><option value="">All types</option><option value="popular" @selected(request('filter_type') === 'popular')>Popular</option><option value="no_photo" @selected(request('filter_type') === 'no_photo')>No photo</option></select></div>
        @unless ($archived)
            <div class="col-6 col-sm-4 col-xl-2"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option><option value="pending" @selected($requests)>Waiting for approval</option><option value="rejected" @selected(request('status') === 'rejected')>Rejected</option></select></div>
        @endunless
        <div class="col-12 col-xl-auto d-flex gap-2"><button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search"></i> Search</button>@if (request()->hasAny(['search', 'category_id', 'filter_type']) || (! $archived && request('status')))<a href="{{ route('admin.poojas.index', $archived ? ['status' => 'archived'] : []) }}" class="btn btn-light">Clear</a>@endif</div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Pooja</th><th>Category</th><th>Price</th><th>Packages</th><th>{{ $archived ? 'Archived on' : 'On the website' }}</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($poojas as $pooja)
                    @php
                        $isRequest = in_array($pooja->status, ['pending', 'rejected'], true);
                        $tier = $pooja->pricings->firstWhere('is_default', true) ?? $pooja->pricings->first();
                        $amount = $tier ? (float) ($tier->amount ?? $tier->price ?? 0) : null;
                        $discount = $tier ? (float) ($tier->discount_amount ?? 0) : 0;
                    @endphp
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <x-thumb :src="$pooja->primaryMedia?->file_path ? $pooja->primaryMedia->url : null" :alt="$pooja->name" icon="flower1" />
                                <div>
                                    @if ($archived)<span class="fw-semibold">{{ $pooja->name }}</span>@else<a href="{{ route('admin.poojas.edit', $pooja) }}" class="fw-semibold text-body">{{ $pooja->name }}</a>@endif
                                    @if ($pooja->is_featured)<div class="small text-warning-emphasis"><i class="bi bi-star-fill me-1"></i>Popular</div>@endif
                                    @if (! $pooja->primaryMedia)<div class="small text-danger-emphasis"><i class="bi bi-image me-1"></i>No photo</div>@endif
                                    @if ($isRequest)<div class="small text-body-secondary"><i class="bi bi-person me-1"></i>Asked for by {{ $pooja->requestedBy?->display_name ?? 'a priest' }}</div>
                                    @elseif ($pooja->offers_count)<div class="small text-body-secondary"><i class="bi bi-person-check me-1"></i>{{ $pooja->offers_count }} {{ Str::plural('priest', $pooja->offers_count) }}</div>
                                    @elseif (! $archived && $pooja->priests_count !== null)<div @class(['small', 'text-body-secondary' => $pooja->priests_count, 'text-danger-emphasis' => ! $pooja->priests_count])><i class="bi bi-person-check me-1"></i>{{ $pooja->priests_count ? $pooja->priests_count . ' ' . Str::plural('priest', $pooja->priests_count) : 'No priests ticked' }}</div>@endif
                                </div>
                            </div>
                        </td>
                        <td>{{ $pooja->category->name ?? 'Uncategorized' }}</td>
                        <td>
                            @if ($pooja->offers_count)
                                <div><span class="small text-body-secondary">From</span> <span class="fw-semibold text-nowrap">₹{{ number_format((float) $pooja->offers_from, 2) }}</span><div class="small text-body-secondary">Set by priests</div></div>
                            @elseif ($isRequest)
                                <span class="small text-body-secondary">See the priest's packages</span>
                            @elseif ($amount !== null)
                                <div><span class="fw-semibold text-nowrap">₹{{ number_format($amount - $discount, 2) }}</span>@if ($discount > 0)<s class="d-block small text-body-secondary">₹{{ number_format($amount, 2) }}</s>@endif</div>
                            @else
                                <x-status tone="warning">No price</x-status>
                            @endif
                        </td>
                        <td>{{ $pooja->offers_count || $isRequest ? 'Per priest' : $pooja->pricings->count() }}</td>
                        <td>
                            @if ($archived)
                                <span class="text-nowrap">{{ $pooja->deleted_at->timezone('Asia/Kolkata')->format('d M Y') }}</span>
                            @elseif ($isRequest)
                                <x-status :value="$pooja->status">{{ $pooja->status === 'pending' ? 'Waiting for approval' : 'Rejected' }}</x-status>
                            @else
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input status-toggle" type="checkbox" role="switch" id="show-{{ $pooja->id }}" data-url="{{ route('admin.poojas.toggle-status', $pooja) }}" @checked($pooja->status === 'active')>
                                    <label class="form-check-label small status-label" for="show-{{ $pooja->id }}">{{ ucfirst($pooja->status) }}</label>
                                </div>
                            @endif
                        </td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                @if ($archived)
                                    <form action="{{ route('admin.poojas.restore', $pooja->id) }}" method="POST">@csrf @method('PATCH')<button type="submit" class="btn btn-sm btn-primary text-nowrap" aria-label="Restore {{ $pooja->name }}"><i class="bi bi-arrow-counterclockwise me-1"></i> Restore</button></form>
                                @elseif ($isRequest)
                                    <a href="{{ route('admin.poojas.edit', $pooja) }}" class="btn btn-sm btn-primary text-nowrap" aria-label="Check {{ $pooja->name }}"><i class="bi bi-check2-circle me-1"></i> Check</a>
                                @else
                                    <a href="{{ route('admin.poojas.edit', $pooja) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $pooja->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                    <form action="{{ route('admin.poojas.destroy', $pooja) }}" method="POST" data-confirm="Archive {{ $pooja->name }}? It leaves the website. Its bookings and reviews are kept, and you can bring it back from the Archived list." data-confirm-yes="Archive">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Archive {{ $pooja->name }}" title="Archive"><i class="bi bi-archive"></i></button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">@if ($archived)<x-empty icon="archive" title="No archived poojas">Poojas you archive are kept here, ready to restore.</x-empty>@else<x-empty icon="flower1" title="No poojas found">Change the search, or add a pooja.</x-empty>@endif</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($poojas->hasPages())<div class="card-footer">{{ $poojas->links() }}</div>@endif
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.status-toggle').forEach((toggle) => toggle.addEventListener('change', async () => {
    const label = toggle.closest('.form-check').querySelector('.status-label');
    const wanted = toggle.checked;
    toggle.disabled = true;
    try {
        const response = await fetch(toggle.dataset.url, { method: 'PATCH', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' } });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error('not saved');
        label.textContent = data.status.charAt(0).toUpperCase() + data.status.slice(1);
    } catch {
        toggle.checked = !wanted;
        label.textContent = 'Not saved, try again';
    }
    toggle.disabled = false;
}));
</script>
@endpush
