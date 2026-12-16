@extends('admin.layouts.app')
@section('title', 'Pooja Add-ons')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Pooja Add-ons</h1>
            <p class="text-muted mb-0">Extra sevas devotees can add while booking a pooja, such as Annadanam or prasadam delivery. Prices are added to the booking total, and pooja taxes apply.</p>
        </div>
        <a href="{{ route('admin.pooja-addons.create', array_filter(['pooja_id' => request('pooja_id')])) }}" class="btn btn-primary text-nowrap">
            <i class="bi bi-plus-lg me-1"></i> Add Add-ons
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="GET" action="{{ route('admin.pooja-addons.index') }}" class="card card-body border-0 shadow-sm rounded-4 mb-4">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-lg-4">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search add-on or pooja name" aria-label="Search">
            </div>
            <div class="col-12 col-md-5 col-lg-3">
                <select name="pooja_id" class="form-select" aria-label="Pooja">
                    <option value="">All poojas</option>
                    @foreach ($poojas as $pooja)
                        <option value="{{ $pooja->id }}" @selected((string) request('pooja_id') === (string) $pooja->id)>{{ $pooja->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-8 col-md-3 col-lg-2">
                <select name="status" class="form-select" aria-label="Status">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Shown</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Hidden</option>
                </select>
            </div>
            <div class="col-4 col-md-2 col-lg-2"><button class="btn btn-primary w-100">Filter</button></div>
            <div class="col-12 col-md-2 col-lg-1"><a href="{{ route('admin.pooja-addons.index') }}" class="btn btn-outline-secondary w-100">Clear</a></div>
        </div>
    </form>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Pooja</th><th>Add-on group</th><th>Items &amp; prices</th><th class="text-center">Order</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                @forelse ($addons as $addon)
                    <tr>
                        <td class="fw-semibold">{{ $addon->pooja?->name ?? 'Deleted pooja' }}</td>
                        <td>
                            <div class="fw-semibold">{{ $addon->name }}</div>
                            @if ($addon->description)<small class="text-muted">{{ \Illuminate\Support\Str::limit($addon->description, 80) }}</small>@endif
                        </td>
                        <td>
                            <ul class="list-unstyled small mb-0">
                                @foreach ($addon->options as $option)
                                    <li class="{{ $option->is_active ? '' : 'text-muted text-decoration-line-through' }}">
                                        {{ $option->name }} <span class="fw-semibold">₹{{ number_format((float) $option->price, 2) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <small class="text-muted">{{ $addon->active_options_count }} of {{ $addon->options->count() }} shown</small>
                        </td>
                        <td class="text-center">{{ $addon->sort_order }}</td>
                        <td>
                            <span class="badge text-bg-{{ $addon->is_active ? 'success' : 'secondary' }}">{{ $addon->is_active ? 'Shown' : 'Hidden' }}</span>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.pooja-addons.edit', $addon) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                            <form method="POST" action="{{ route('admin.pooja-addons.toggle-status', $addon) }}" class="d-inline">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ $addon->is_active ? 'Hide' : 'Show' }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.pooja-addons.destroy', $addon) }}" class="d-inline" onsubmit="return confirm('Delete these add-ons? Past bookings keep their add-on details.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-5">No add-ons yet. Use <strong>Add Add-ons</strong> to offer extra sevas on a pooja's booking page.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($addons->hasPages())
            <div class="card-footer bg-body py-3">{{ $addons->links() }}</div>
        @endif
    </div>
</div>
@endsection
