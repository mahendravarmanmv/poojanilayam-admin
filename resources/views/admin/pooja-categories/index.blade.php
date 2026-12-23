@extends('admin.layouts.app')
@section('title', 'Pooja categories')

@section('content')
<x-page-head title="Pooja categories" text="Groups of poojas on the website.">
    <a href="{{ route('admin.pooja-categories.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add category</a>
</x-page-head>
<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.pooja-categories.index')">
        <div class="col-12 col-xl"><input type="search" name="search" class="form-control" placeholder="Search category name" aria-label="Search category name" value="{{ request('search') }}"></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Category</th><th>Code</th><th>Web address</th><th>Poojas</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($categories as $category)
                    @php $poojaCount = $category->poojas_count ?? $category->poojas()->count(); @endphp
                    <tr>
                        <td>
                            <div>
                                <a href="{{ route('admin.pooja-categories.edit', $category) }}" class="fw-semibold text-body">{{ $category->name }}</a>
                                @if ($category->description)<div class="small text-body-secondary">{{ Str::limit($category->description, 70) }}</div>@endif
                            </div>
                        </td>
                        <td class="small text-body-secondary">{{ $category->category_code }}</td>
                        <td class="small text-body-secondary text-break">{{ $category->slug }}</td>
                        <td>{{ $poojaCount }}</td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.pooja-categories.edit', $category) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $category->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                @if ($poojaCount > 0)
                                    <span title="Used by {{ $poojaCount }} poojas, so it cannot be deleted"><button type="button" class="btn btn-sm btn-outline-danger" disabled aria-label="{{ $category->name }} is used by {{ $poojaCount }} poojas and cannot be deleted"><i class="bi bi-trash"></i></button></span>
                                @else
                                    <form action="{{ route('admin.pooja-categories.destroy', $category) }}" method="POST" data-confirm="Delete the category {{ $category->name }}?" data-confirm-yes="Delete">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $category->name }}" title="Delete"><i class="bi bi-trash"></i></button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="folder2-open" title="No pooja categories found">Change the search, or add a category.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($categories->hasPages())<div class="card-footer">{{ $categories->links() }}</div>@endif
</div>
@endsection
