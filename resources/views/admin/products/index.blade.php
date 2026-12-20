@extends('admin.layouts.app')
@section('title', 'Store Product Catalog')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div><h1 class="h3 fw-bold mb-1">Store Products & Inventory</h1><p class="text-muted mb-0">Manage products shown on the public Store page.</p></div>
    <div class="d-flex gap-2 flex-wrap"><a href="{{ route('admin.store-settings.edit') }}" class="btn btn-outline-secondary"><i class="bi bi-gear me-1"></i> Store settings</a><a href="{{ route('admin.product-categories.index') }}" class="btn btn-outline-secondary"><i class="bi bi-grid me-1"></i> Categories</a><a href="{{ route('admin.products.import') }}" class="btn btn-outline-primary"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Bulk import</a><a href="{{ route('admin.products.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add Product</a></div>
</div>
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="card border-0 shadow-sm rounded-4 mb-3"><div class="card-body">
    <form method="GET" action="{{ route('admin.products.index') }}" class="row g-2">
        <div class="col-lg-3"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Search product name or SKU"></div>
        <div class="col-lg-2"><select name="category_id" class="form-select"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select></div>
        <div class="col-lg-2"><select name="status" class="form-select"><option value="">All statuses</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Hidden</option><option value="featured" @selected(request('status') === 'featured')>Featured</option></select></div>
        <div class="col-lg-2"><select name="stock" class="form-select" aria-label="Stock"><option value="">Any stock</option><option value="in" @selected(request('stock') === 'in')>In stock</option><option value="low" @selected(request('stock') === 'low')>Low stock</option><option value="out" @selected(request('stock') === 'out')>Out of stock</option></select></div>
        <div class="col-lg-1"><select name="sort" class="form-select" aria-label="Sort"><option value="">Newest</option><option value="oldest" @selected(request('sort') === 'oldest')>Oldest</option><option value="name" @selected(request('sort') === 'name')>Name</option><option value="display" @selected(request('sort') === 'display')>Display order</option><option value="stock" @selected(request('sort') === 'stock')>Lowest stock</option></select></div>
        <div class="col-lg-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit">Filter</button><a class="btn btn-outline-secondary" href="{{ route('admin.products.index') }}">Clear</a></div>
    </form>
</div></div>
<div class="card border-0 shadow-sm rounded-4"><div class="table-responsive">
<table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Product</th><th>Category</th><th>SKU</th><th>Price</th><th>Available stock</th><th>Store status</th><th class="text-end">Actions</th></tr></thead><tbody>
@forelse($products as $product)
@php($price = $product->prices->first(fn ($p) => $p->is_default && $p->pricing_type !== 'sale'))
@php($sale = $product->prices->first(fn ($p) => $p->pricing_type === 'sale' && (! $p->effective_from || $p->effective_from->isPast()) && (! $p->effective_until || $p->effective_until->isFuture())))
@php($stock = $product->inventories->sum('quantity_available'))
@php($reserved = $product->inventories->sum('quantity_reserved'))
@php($reorder = (int) $product->inventories->max('reorder_level'))
@php($isLow = $stock > 0 && ($stock <= $lowStock || ($reorder > 0 && $stock <= $reorder)))
<tr>
    <td><div class="d-flex align-items-center gap-2">@if($product->images->first())<img src="{{ rtrim((string) config('store.frontend_url'), '/') . '/' . ltrim($product->images->first()->file_path, '/') }}" alt="{{ $product->name }}" width="48" height="48" class="rounded border object-fit-cover" loading="lazy" onerror="this.classList.add('d-none')">@else<div class="rounded border bg-light d-inline-flex align-items-center justify-content-center p-3 lh-1"><i class="bi bi-image text-muted"></i></div>@endif<div><div class="fw-semibold">{{ $product->name }}</div><small class="text-muted">{{ $product->featured ? 'Featured' : 'Standard' }}</small></div></div></td>
    <td>{{ $product->category?->name ?? 'Uncategorized' }}</td><td><code>{{ $product->sku }}</code></td>
    <td class="fw-semibold text-nowrap">@if($sale)₹{{ number_format((float) $sale->amount, 2) }} <small class="text-muted text-decoration-line-through">{{ $price ? '₹'.number_format((float) $price->amount, 2) : '' }}</small> <span class="badge bg-warning text-dark">Sale</span>@else{{ $price ? '₹'.number_format((float) $price->amount, 2) : 'Price not set' }}@endif</td>
    <td><span class="badge {{ $stock <= 0 ? 'bg-danger' : ($isLow ? 'bg-warning text-dark' : 'bg-success') }}">{{ $stock <= 0 ? 'Out of stock' : number_format($stock) . ' available' }}</span>@if($isLow)<small class="d-block text-warning-emphasis">Low stock</small>@endif @if($reserved > 0)<small class="d-block text-muted">{{ number_format($reserved) }} held for unpaid orders</small>@endif</td>
    <td><span class="badge {{ $product->active ? 'bg-success' : 'bg-secondary' }}">{{ $product->active ? 'Active' : 'Hidden' }}</span></td>
    <td class="text-end text-nowrap"><a href="{{ route('admin.products.edit', $product) }}" class="btn btn-sm btn-outline-primary" aria-label="Edit {{ $product->name }}"><i class="bi bi-pencil"></i> Edit</a>
        <form action="{{ route('admin.products.destroy', $product) }}" method="POST" class="d-inline" onsubmit="return confirm('Archive this product? It will be removed from the public Store.');">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Archive {{ $product->name }}"><i class="bi bi-archive"></i></button></form>
    </td>
</tr>
@empty<tr><td colspan="7" class="text-center py-5 text-muted">No products found. Add a product to populate the public Store.</td></tr>@endforelse
</tbody></table></div><div class="card-footer bg-body">{{ $products->links() }}</div></div>
@endsection
