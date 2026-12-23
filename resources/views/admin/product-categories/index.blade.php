@extends('admin.layouts.app')
@section('title', 'Product categories')

@section('content')
<x-page-head title="Product categories" text="Shown in the store's filters.">
    <a href="{{ route('admin.product-categories.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add category</a>
</x-page-head>
<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.product-categories.index')">
        <div class="col-12 col-xl"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Search category name or code" aria-label="Search category name or code"></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Category</th><th>Code</th><th>Inside</th><th>Products</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td><div><a href="{{ route('admin.product-categories.edit', $category) }}" class="fw-semibold text-body">{{ $category->name }}</a><div class="small text-body-secondary text-break">{{ $category->slug }}</div></div></td>
                        <td class="small text-body-secondary">{{ $category->category_code }}</td>
                        <td>{{ $category->parent?->name ?? '-' }}</td>
                        <td>{{ $category->products_count }}</td>
                        <td><x-status :value="$category->active ? 'active' : 'inactive'" /></td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.product-categories.edit', $category) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $category->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                <form action="{{ route('admin.product-categories.destroy', $category) }}" method="POST" data-confirm="Archive the category {{ $category->name }}?" data-confirm-yes="Archive">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Archive {{ $category->name }}" title="Archive"><i class="bi bi-archive"></i></button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="tags" title="No product categories found">Change the search, or add a category.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($categories->hasPages())<div class="card-footer">{{ $categories->links() }}</div>@endif
</div>
@endsection
