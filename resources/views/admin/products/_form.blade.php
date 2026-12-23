@php($editing = isset($product) && $product->exists)
@php($defaultPrice = $editing ? $product->prices->first(fn ($p) => $p->is_default && $p->pricing_type !== 'sale') : null)
@php($salePrice = $editing ? $product->prices->firstWhere('pricing_type', 'sale') : null)
@php($defaultInventory = $editing ? $product->inventories->first() : null)
@php($reserved = (int) ($defaultInventory?->quantity_reserved ?? 0))
@php($gallery = $editing ? $product->images : collect())
@php($frontendUrl = rtrim((string) config('store.frontend_url'), '/'))
<div class="row g-3">
    <div class="col-md-8">
        <label class="form-label fw-semibold" for="name">Product name <span class="text-danger">*</span></label>
        <input id="name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $product->name) }}" maxlength="191" required>
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="sku">SKU <span class="text-danger">*</span></label>
        <input id="sku" type="text" name="sku" class="form-control @error('sku') is-invalid @enderror" value="{{ old('sku', $product->sku) }}" maxlength="100" required>
        @error('sku')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="product_category_id">Category <span class="text-danger">*</span></label>
        <select id="product_category_id" name="product_category_id" class="form-select @error('product_category_id') is-invalid @enderror" required>
            <option value="">Choose category</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected((string) old('product_category_id', $product->product_category_id) === (string) $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        @error('product_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($categories->isEmpty())<small class="text-danger">No active product categories exist. Create/activate a product category before adding products.</small>@endif
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="brand">Brand</label>
        <input id="brand" name="brand" class="form-control" value="{{ old('brand', $product->brand) }}" maxlength="191" placeholder="Optional">
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="product_type">Product type</label>
        <select id="product_type" name="product_type" class="form-select">
            <option value="">Choose type</option>
            @foreach(['pooja_kit' => 'Pooja kit', 'samagri' => 'Pooja samagri', 'flower' => 'Flowers', 'idol' => 'Idol / Murti', 'prasadam' => 'Prasadam', 'holy_book' => 'Holy book', 'kumkum' => 'Kumkum', 'turmeric' => 'Turmeric', 'diya' => 'Diya / Lamp', 'incense' => 'Incense', 'rudraksha' => 'Rudraksha', 'yantra' => 'Yantra', 'book' => 'Book', 'other' => 'Other'] as $value => $label)
                <option value="{{ $value }}" @selected(old('product_type', $product->product_type) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="short_description">Short description</label>
        <input id="short_description" name="short_description" class="form-control @error('short_description') is-invalid @enderror" value="{{ old('short_description', $product->short_description) }}" maxlength="500">
        @error('short_description')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="description">Full description</label>
        <textarea id="description" name="description" rows="3" class="form-control @error('description') is-invalid @enderror">{{ old('description', $product->description) }}</textarea>
        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="price">Selling price (₹) <span class="text-danger">*</span></label>
        <input id="price" type="number" name="price" step="0.01" min="0" max="999999999999.99" class="form-control @error('price') is-invalid @enderror" value="{{ old('price', $defaultPrice?->amount) }}" required>
        @error('price')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="compare_at_amount">MRP / compare price (₹)</label>
        <input id="compare_at_amount" type="number" name="compare_at_amount" step="0.01" min="0" class="form-control @error('compare_at_amount') is-invalid @enderror" value="{{ old('compare_at_amount', $defaultPrice?->compare_at_amount) }}">
        @error('compare_at_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="sort_order">Display order</label>
        <input id="sort_order" type="number" name="sort_order" min="0" class="form-control" value="{{ old('sort_order', $product->sort_order ?? 0) }}">
        <div class="form-text">Lower numbers show first under “Recommended”.</div>
    </div>
    <div class="col-12"><hr class="my-1"><h6 class="fw-semibold mb-0">Sale price <small class="text-muted fw-normal">(optional)</small></h6></div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="sale_price">Sale price (₹)</label>
        <input id="sale_price" type="number" name="sale_price" step="0.01" min="0" class="form-control @error('sale_price') is-invalid @enderror" value="{{ old('sale_price', $salePrice?->active ? $salePrice->amount : null) }}" placeholder="No sale">
        @error('sale_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text">Leave empty to end the sale. The selling price is shown struck through.</div>
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="sale_starts_at">Sale starts</label>
        <input id="sale_starts_at" type="datetime-local" name="sale_starts_at" class="form-control @error('sale_starts_at') is-invalid @enderror" value="{{ old('sale_starts_at', $salePrice?->active ? $salePrice->effective_from?->timezone('Asia/Kolkata')->format('Y-m-d\TH:i') : null) }}">
        @error('sale_starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text">Empty means it starts now.</div>
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="sale_ends_at">Sale ends</label>
        <input id="sale_ends_at" type="datetime-local" name="sale_ends_at" class="form-control @error('sale_ends_at') is-invalid @enderror" value="{{ old('sale_ends_at', $salePrice?->active ? $salePrice->effective_until?->timezone('Asia/Kolkata')->format('Y-m-d\TH:i') : null) }}">
        @error('sale_ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($salePrice?->active && $salePrice->effective_until && $salePrice->effective_until->isPast())<div class="form-text text-danger">This sale has ended.</div>@else<div class="form-text">Empty means no end date.</div>@endif
    </div>
    <div class="col-12"><hr class="my-1"><h6 class="fw-semibold mb-0">Stock</h6></div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="stock_quantity">Units on hand <span class="text-danger">*</span></label>
        <input id="stock_quantity" type="number" name="stock_quantity" min="{{ $reserved }}" step="1" class="form-control @error('stock_quantity') is-invalid @enderror" value="{{ old('stock_quantity', $defaultInventory?->quantity_on_hand ?? 0) }}" required>
        @error('stock_quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($editing)<div class="form-text">{{ number_format($reserved) }} held for unpaid online orders · {{ number_format((int) ($defaultInventory?->quantity_available ?? 0)) }} available to sell</div>@endif
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="reorder_level">Low stock alert at</label>
        <input id="reorder_level" type="number" name="reorder_level" min="0" step="1" class="form-control @error('reorder_level') is-invalid @enderror" value="{{ old('reorder_level', $defaultInventory?->reorder_level) }}" placeholder="Store default">
        @error('reorder_level')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="stock_reason">Reason for stock change</label>
        <input id="stock_reason" name="stock_reason" class="form-control" value="{{ old('stock_reason') }}" maxlength="255" placeholder="e.g. New delivery from supplier, damaged items">
        <div class="form-text">Saved in the stock history when the quantity changes.</div>
    </div>
    <div class="col-12"><hr class="my-1"></div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="unit">Unit</label>
        <input id="unit" name="unit" class="form-control" value="{{ old('unit', $product->unit) }}" maxlength="50" placeholder="e.g. pack, piece">
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="weight">Weight</label>
        <input id="weight" type="number" name="weight" step="0.001" min="0" class="form-control" value="{{ old('weight', $product->weight) }}">
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold" for="weight_unit">Weight unit</label>
        <select id="weight_unit" name="weight_unit" class="form-select">
            <option value="">Not specified</option>
            @foreach(['g' => 'Grams (g)', 'kg' => 'Kilograms (kg)', 'ml' => 'Millilitres (ml)', 'l' => 'Litres (l)'] as $value => $label)
                <option value="{{ $value }}" @selected(old('weight_unit', $product->weight_unit) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="images">Add images (JPG, PNG or WebP; max 5 MB each, up to 8 per product)</label>
        <input id="images" type="file" name="images[]" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control @error('images') is-invalid @enderror @error('images.*') is-invalid @enderror">
        @error('images')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @error('images.*')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text">{{ $editing ? 'New images are added after the current ones.' : 'The first image becomes the main image.' }} Images are resized and saved as WebP automatically for faster pages.</div>
    </div>
    @if($gallery->isNotEmpty())
        <div class="col-12">
            <label class="form-label fw-semibold d-block">Current images</label>
            <div class="d-flex flex-wrap gap-3">
                @foreach($gallery as $image)
                    <div class="border rounded p-2 text-center">
                        <img src="{{ $frontendUrl . '/' . ltrim($image->file_path, '/') }}" alt="{{ $image->alt_text ?: $product->name }}" width="110" height="110" class="rounded mb-2 object-fit-cover d-block mx-auto" loading="lazy" onerror="this.classList.add('opacity-25')">
                        <div class="form-check small text-start">
                            <input class="form-check-input" type="radio" name="primary_image" id="primary{{ $image->id }}" value="{{ $image->id }}" @checked((int) old('primary_image', $image->featured ? $image->id : 0) === $image->id)>
                            <label class="form-check-label" for="primary{{ $image->id }}">Main image</label>
                        </div>
                        <div class="form-check small text-start">
                            <input class="form-check-input" type="checkbox" name="remove_images[]" id="remove{{ $image->id }}" value="{{ $image->id }}" @checked(in_array($image->id, array_map('intval', (array) old('remove_images', []))))>
                            <label class="form-check-label text-danger" for="remove{{ $image->id }}">Remove</label>
                        </div>
                        <label class="small text-muted d-block text-start mt-1" for="order{{ $image->id }}">Order</label>
                        <input type="number" min="0" max="999" class="form-control form-control-sm" id="order{{ $image->id }}" name="image_order[{{ $image->id }}]" value="{{ old('image_order.' . $image->id, $image->sort_order) }}">
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    <div class="col-md-6 d-flex flex-wrap gap-4 align-items-center pt-3">
        <div class="form-check form-switch">
            <input type="hidden" name="active" value="0">
            <input class="form-check-input" type="checkbox" id="active" name="active" value="1" @checked(old('active', $product->exists ? $product->active : true))>
            <label class="form-check-label fw-semibold" for="active">Visible on Store</label>
        </div>
        <div class="form-check form-switch">
            <input type="hidden" name="featured" value="0">
            <input class="form-check-input" type="checkbox" id="featured" name="featured" value="1" @checked(old('featured', $product->featured ?? false))>
            <label class="form-check-label fw-semibold" for="featured">Featured product</label>
        </div>
        <div class="form-check form-switch">
            <input type="hidden" name="is_digital" value="0">
            <input class="form-check-input" type="checkbox" id="is_digital" name="is_digital" value="1" @checked(old('is_digital', $product->is_digital ?? false))>
            <label class="form-check-label" for="is_digital">Digital product</label>
        </div>
    </div>
</div>
