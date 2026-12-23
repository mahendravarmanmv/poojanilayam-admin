@extends('admin.layouts.app')
@section('title', 'Pooja add-ons')

@section('content')
<x-page-head title="Pooja add-ons" text="Extra sevas devotees can add while booking, such as Annadanam or prasadam delivery. Pooja taxes apply.">
    <a href="{{ route('admin.pooja-addons.create', array_filter(['pooja_id' => request('pooja_id')])) }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add add-ons</a>
</x-page-head>
<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.pooja-addons.index')" :fields="['q', 'pooja_id', 'status']">
        <div class="col-12 col-xl"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search add-on or pooja name" aria-label="Search add-on or pooja name"></div>
        <div class="col-12 col-sm-8 col-xl-4"><select name="pooja_id" class="form-select" aria-label="Pooja" data-auto-submit><option value="">All poojas</option>@foreach ($poojas as $pooja)<option value="{{ $pooja->id }}" @selected((string) request('pooja_id') === (string) $pooja->id)>{{ $pooja->name }}</option>@endforeach</select></div>
        <div class="col-12 col-sm-4 col-xl-2"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option><option value="active" @selected(request('status') === 'active')>Shown</option><option value="inactive" @selected(request('status') === 'inactive')>Hidden</option></select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Pooja</th><th>Items and prices</th><th>Order</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($addons as $addon)
                    <tr>
                        <td><div><span class="fw-semibold">{{ $addon->pooja?->name ?? 'Deleted pooja' }}</span><div class="small text-body-secondary">{{ $addon->name }}{{ $addon->description ? ', ' . \Illuminate\Support\Str::limit($addon->description, 80) : '' }}</div></div></td>
                        <td>
                            <div>
                                <ul class="list-unstyled small mb-0">
                                    @foreach ($addon->options as $option)<li class="{{ $option->is_active ? '' : 'text-body-secondary text-decoration-line-through' }}">{{ $option->name }} <span class="fw-semibold">₹{{ number_format((float) $option->price, 2) }}</span></li>@endforeach
                                </ul>
                                @if ($addon->active_options_count < $addon->options->count())<div class="small text-body-secondary">{{ $addon->active_options_count }} of {{ $addon->options->count() }} shown</div>@endif
                            </div>
                        </td>
                        <td>{{ $addon->sort_order }}</td>
                        <td><x-status :tone="$addon->is_active ? 'success' : 'secondary'">{{ $addon->is_active ? 'Shown' : 'Hidden' }}</x-status></td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.pooja-addons.edit', $addon) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $addon->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                <form method="POST" action="{{ route('admin.pooja-addons.toggle-status', $addon) }}">@csrf @method('PATCH')<button type="submit" class="btn btn-sm btn-outline-secondary">{{ $addon->is_active ? 'Hide' : 'Show' }}</button></form>
                                <form method="POST" action="{{ route('admin.pooja-addons.destroy', $addon) }}" data-confirm="Delete these add-ons? Past bookings keep their add-on details." data-confirm-yes="Delete">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $addon->name }}" title="Delete"><i class="bi bi-trash"></i></button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="plus-square" title="No add-ons found">Add add-ons to offer extra sevas on a pooja's booking page.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($addons->hasPages())<div class="card-footer">{{ $addons->links() }}</div>@endif
</div>
@endsection
