@extends('admin.layouts.app')
@section('title', 'Deities')

@section('content')
<x-page-head title="Deities" text="Visitors use these to find a pooja.">
    <a href="{{ route('admin.gods.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add deity</a>
</x-page-head>
<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.gods.index')">
        <div class="col-12 col-xl"><input type="search" name="search" class="form-control" placeholder="Search deity name" aria-label="Search deity name" value="{{ request('search') }}"></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Deity</th><th>Code</th><th>Poojas</th><th>Order</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($gods as $god)
                    <tr>
                        <td>
                            <div>
                                <a href="{{ route('admin.gods.edit', $god) }}" class="fw-semibold text-body">{{ $god->name }}</a>@if ($god->is_featured) <i class="bi bi-star-fill text-warning ms-1" title="Featured"></i>@endif
                                @if ($god->short_description)<div class="small text-body-secondary">{{ Str::limit($god->short_description, 70) }}</div>@endif
                            </div>
                        </td>
                        <td class="small text-body-secondary">{{ $god->god_code }}</td>
                        <td>{{ $god->poojas_count }}</td>
                        <td>{{ $god->sort_order }}</td>
                        <td><x-status :value="$god->is_active ? 'active' : 'inactive'" /></td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.gods.edit', $god) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $god->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                @if ($god->poojas_count > 0)
                                    <span title="Used by {{ $god->poojas_count }} poojas, so it cannot be deleted"><button type="button" class="btn btn-sm btn-outline-danger" disabled aria-label="{{ $god->name }} is used by {{ $god->poojas_count }} poojas and cannot be deleted"><i class="bi bi-trash"></i></button></span>
                                @else
                                    <form action="{{ route('admin.gods.destroy', $god) }}" method="POST" data-confirm="Delete the deity {{ $god->name }}?" data-confirm-yes="Delete">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $god->name }}" title="Delete"><i class="bi bi-trash"></i></button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="stars" title="No deities found">Change the search, or add a deity.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($gods->hasPages())<div class="card-footer">{{ $gods->links() }}</div>@endif
</div>
@endsection
