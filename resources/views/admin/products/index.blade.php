@extends('admin.layouts.app')
@section('title', 'Products')

@section('content')
<x-page-head title="Products" text="Everything sold in the Store on the website.">
    <a href="{{ route('admin.products.import') }}" class="btn btn-outline-primary"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Bulk import</a>
    <a href="{{ route('admin.products.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add product</a>
</x-page-head>

<ul class="nav nav-pills gap-1 mb-3">
    <li class="nav-item"><a class="nav-link {{ $archived ? '' : 'active' }}" href="{{ route('admin.products.index') }}" @if (! $archived) aria-current="page" @endif>In the shop</a></li>
    <li class="nav-item"><a class="nav-link {{ $archived ? 'active' : '' }}" href="{{ route('admin.products.index', ['status' => 'archived']) }}" @if ($archived) aria-current="page" @endif><i class="bi bi-archive me-1"></i> Archived <span class="badge rounded-pill {{ $archived ? 'text-bg-light' : 'bg-secondary-subtle text-secondary-emphasis' }} ms-1">{{ $archivedCount }}</span></a></li>
</ul>

<div class="card border-0 shadow-sm">
    <form method="GET" action="{{ route('admin.products.index') }}" class="card-body row g-2">
        @if ($archived)<input type="hidden" name="status" value="archived">@endif
        <div class="col-12 col-xl"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Search product name or SKU" aria-label="Search product name or SKU"></div>
        <div class="col-6 col-xl-2"><select name="category_id" class="form-select" aria-label="Category" data-auto-submit><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select></div>
        @unless ($archived)
            <div class="col-6 col-xl-2"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option>@foreach (['active' => 'Active', 'inactive' => 'Hidden', 'featured' => 'Featured'] as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-6 col-xl-2"><select name="stock" class="form-select" aria-label="Stock" data-auto-submit><option value="">Any stock</option>@foreach (['in' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock'] as $key => $label)<option value="{{ $key }}" @selected(request('stock') === $key)>{{ $label }}</option>@endforeach</select></div>
        @endunless
        <div class="col-6 col-xl-2"><select name="sort" class="form-select" aria-label="Sort" data-auto-submit>@foreach (['' => 'Newest first', 'oldest' => 'Oldest first', 'name' => 'Name', 'display' => 'Display order', 'stock' => 'Lowest stock'] as $key => $label)<option value="{{ $key }}" @selected((string) request('sort') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-xl-auto d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit"><i class="bi bi-search"></i> Search</button>@if (request()->hasAny(['search', 'category_id', 'stock', 'sort']) || (! $archived && request('status')))<a class="btn btn-light" href="{{ route('admin.products.index', $archived ? ['status' => 'archived'] : []) }}">Clear</a>@endif</div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Product</th><th>Category</th><th>SKU</th><th>Price</th><th>Stock</th><th>{{ $archived ? 'Archived on' : 'Status' }}</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($products as $product)
                    @php
                        $price = $product->prices->first(fn ($p) => $p->is_default && $p->pricing_type !== 'sale');
                        $sale = $product->prices->first(fn ($p) => $p->pricing_type === 'sale' && (! $p->effective_from || $p->effective_from->isPast()) && (! $p->effective_until || $p->effective_until->isFuture()));
                        $stock = $product->inventories->sum('quantity_available');
                        $reserved = $product->inventories->sum('quantity_reserved');
                        $reorder = (int) $product->inventories->max('reorder_level');
                        $isLow = $stock > 0 && ($stock <= $lowStock || ($reorder > 0 && $stock <= $reorder));
                        $photo = $product->images->first();
                    @endphp
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <x-thumb :src="$photo ? rtrim((string) config('store.frontend_url'), '/') . '/' . ltrim($photo->file_path, '/') : null" :alt="$product->name" />
                                <div>
                                    @if ($archived)<span class="fw-semibold">{{ $product->name }}</span>@else<a href="{{ route('admin.products.edit', $product) }}" class="fw-semibold text-body">{{ $product->name }}</a>@endif
                                    @if (isset($keptReasons[$product->id]))<div class="small text-body-secondary"><i class="bi bi-lock me-1"></i>{{ $keptReasons[$product->id] }}</div>@endif
                                    @if ($product->featured)<div class="small text-warning-emphasis"><i class="bi bi-star-fill me-1"></i>Featured</div>@endif
                                </div>
                            </div>
                        </td>
                        <td>{{ $product->category?->name ?? 'Uncategorized' }}</td>
                        <td class="small text-body-secondary">{{ $product->sku }}</td>
                        <td>
                            <div>
                                <span class="fw-semibold text-nowrap">{{ $sale ? '₹' . number_format((float) $sale->amount, 2) : ($price ? '₹' . number_format((float) $price->amount, 2) : 'Price not set') }}</span>
                                @if ($sale)<div class="small text-nowrap">@if ($price)<s class="text-body-secondary">₹{{ number_format((float) $price->amount, 2) }}</s>@endif <span class="text-success-emphasis fw-semibold">Sale</span></div>@endif
                            </div>
                        </td>
                        <td>
                            <div>
                                <x-status :tone="$stock <= 0 ? 'danger' : ($isLow ? 'warning' : 'success')">{{ $stock <= 0 ? 'Out of stock' : number_format($stock) . ($isLow ? ' left' : ' in stock') }}</x-status>
                                @if ($reserved > 0)<div class="small text-body-secondary mt-1">{{ number_format($reserved) }} held for unpaid orders</div>@endif
                            </div>
                        </td>
                        <td>@if ($archived)<span class="text-nowrap">{{ $product->deleted_at->timezone('Asia/Kolkata')->format('d M Y') }}</span>@else<x-status :tone="$product->active ? 'success' : 'secondary'">{{ $product->active ? 'Active' : 'Hidden' }}</x-status>@endif</td>
                        <td>
                            <div class="d-flex justify-content-end gap-2 {{ $archived ? 'flex-xl-column flex-xxl-row align-items-xl-end' : '' }}">
                                @if ($archived)
                                    <form action="{{ route('admin.products.restore', $product->id) }}" method="POST">@csrf @method('PATCH')<button type="submit" class="btn btn-sm btn-primary text-nowrap" aria-label="Restore {{ $product->name }}"><i class="bi bi-arrow-counterclockwise me-1"></i> Restore</button></form>
                                    @unless (isset($keptReasons[$product->id]))
                                        <form action="{{ route('admin.products.force-destroy', $product->id) }}" method="POST" data-confirm="Delete {{ $product->name }} forever? Its photos, price and stock history are removed too. This cannot be undone." data-confirm-yes="Delete forever">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger text-nowrap" aria-label="Delete {{ $product->name }} forever"><i class="bi bi-trash me-1"></i> Delete forever</button></form>
                                    @endunless
                                @else
                                    <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $product->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                    <form action="{{ route('admin.products.destroy', $product) }}" method="POST" data-confirm="Archive {{ $product->name }}? It leaves the Store on the website. You can bring it back at any time from the Archived list." data-confirm-yes="Archive">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Archive {{ $product->name }}" title="Archive"><i class="bi bi-archive"></i></button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">@if ($archived)<x-empty icon="archive" title="No archived products">Products you archive are kept here, ready to restore or delete forever.</x-empty>@else<x-empty icon="tag" title="No products found">Change the search, or add a product to fill the Store.</x-empty>@endif</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($products->hasPages())<div class="card-footer">{{ $products->links() }}</div>@endif
</div>
@endsection
