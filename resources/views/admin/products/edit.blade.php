@extends('admin.layouts.app')
@section('title', 'Edit Store Product')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h1 class="h3 fw-bold mb-0">Edit Product: {{ $product->name }}</h1>
    <div class="d-flex gap-2">
        @if($product->active)<a href="{{ rtrim((string) config('store.frontend_url'), '/') . '/store/products/' . $product->slug }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm"><i class="bi bi-box-arrow-up-right"></i> View on Store</a>@endif
        <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back to Products</a>
    </div>
</div>
<div class="card border-0 shadow-sm rounded-4 mb-4"><div class="card-body p-4">
    <form action="{{ route('admin.products.update', $product) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('admin.products._form')
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Update Product</button><a href="{{ route('admin.products.index') }}" class="btn btn-light">Cancel</a></div>
    </form>
</div></div>

<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-0">
    <h6 class="fw-semibold p-3 mb-0 border-bottom">Stock history <small class="text-muted fw-normal">(latest 15)</small></h6>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th class="ps-3">When</th><th>Type</th><th>Change</th><th>On hand</th><th>Reference</th><th class="pe-3">Reason</th></tr></thead>
            <tbody>
            @forelse($stockHistory as $entry)
                <tr>
                    <td class="ps-3 small text-nowrap">{{ $entry->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                    <td><span class="badge bg-light text-dark border">{{ \Illuminate\Support\Str::headline($entry->transaction_type) }}</span></td>
                    <td class="fw-semibold {{ $entry->quantity_change < 0 ? 'text-danger' : 'text-success' }}">{{ $entry->quantity_change > 0 ? '+' : '' }}{{ $entry->quantity_change }}</td>
                    <td class="small">{{ $entry->quantity_before }} → {{ $entry->quantity_after }}</td>
                    <td class="small"><code>{{ $entry->reference_number ?: '—' }}</code></td>
                    <td class="small pe-3">{{ $entry->reason }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4 small">No stock changes recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div></div>
@endsection
