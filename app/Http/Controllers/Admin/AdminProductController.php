<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Inventory;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\SystemSetting;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\UploadedFile;

class AdminProductController extends Controller
{
    public function index(Request $request)
    {
        $lowStock = $this->lowStockThreshold();
        $products = Product::query()
            ->with(['category', 'prices' => fn ($q) => $q->where('active', true)->orderBy('pricing_type'), 'inventories' => fn ($q) => $q->where('active', true), 'images' => fn ($q) => $q->where('active', true)->orderBy('sort_order')])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = trim((string) $request->input('search'));
                $q->where(fn ($sub) => $sub->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%"));
            })
            ->when($request->filled('category_id'), fn ($q) => $q->where('product_category_id', $request->integer('category_id')))
            ->when($request->input('status') === 'active', fn ($q) => $q->where('active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('active', false))
            ->when($request->input('status') === 'featured', fn ($q) => $q->where('featured', true))
            ->when($request->input('stock') === 'out', fn ($q) => $q->whereDoesntHave('inventories', fn ($i) => $i->where('active', true)->where('quantity_available', '>', 0)))
            ->when($request->input('stock') === 'low', fn ($q) => $q->whereHas('inventories', fn ($i) => $i->where('active', true)->where('quantity_available', '>', 0)
                ->where(fn ($w) => $w->where('quantity_available', '<=', $lowStock)->orWhereColumn('quantity_available', '<=', 'reorder_level'))))
            ->when($request->input('stock') === 'in', fn ($q) => $q->whereHas('inventories', fn ($i) => $i->where('active', true)->where('quantity_available', '>', 0)))
            ->tap(fn ($q) => match ($request->input('sort')) {
                'name' => $q->orderBy('name'),
                'display' => $q->orderBy('sort_order')->orderBy('name'),
                'stock' => $q->orderBy(Inventory::query()->selectRaw('COALESCE(SUM(quantity_available), 0)')->whereColumn('inventories.product_id', 'products.id')->where('active', true)),
                'oldest' => $q->oldest('id'),
                default => $q->latest('id'),
            })
            ->paginate(15)->withQueryString();

        $categories = ProductCategory::query()->where('active', true)->orderBy('name')->get();
        return view('admin.products.index', compact('products', 'categories', 'lowStock'));
    }

    public function create()
    {
        $categories = ProductCategory::query()->where('active', true)->orderBy('name')->get();
        return view('admin.products.create', ['product' => new Product(), 'categories' => $categories]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);
        $currency = $this->storeCurrency();
        $imagePaths = $this->saveImages($this->uploadedImages($request));

        try {
            DB::transaction(function () use ($data, $currency, $imagePaths) {
                $product = Product::create($this->productAttributes($data));
                $product->prices()->create([
                    'currency_id' => $currency->id, 'pricing_type' => 'regular',
                    'amount' => $data['price'], 'compare_at_amount' => $data['compare_at_amount'] ?? null,
                    'is_default' => true, 'active' => true,
                ]);
                $this->syncSalePrice($product, $currency, $data);
                $this->saveInventory($product, (int) $data['stock_quantity'], $data);
                foreach ($imagePaths as $index => $path) {
                    $product->images()->create(['media_type' => 'image', 'file_path' => $path, 'alt_text' => $data['name'], 'title' => $data['name'], 'featured' => $index === 0, 'active' => true, 'sort_order' => $index]);
                }
            });
        } catch (\Throwable $e) {
            foreach ($imagePaths as $path) $this->removeSavedImage($path);
            throw $e;
        }

        return redirect()->route('admin.products.index')->with('success', 'Product created successfully. It will appear on the Store when Active is enabled.');
    }

    public function edit(Product $product)
    {
        $product->load(['category', 'prices' => fn ($q) => $q->where('active', true)->orderBy('pricing_type'), 'inventories' => fn ($q) => $q->where('active', true), 'images' => fn ($q) => $q->where('active', true)->orderByDesc('featured')->orderBy('sort_order')]);
        $categories = ProductCategory::query()->where('active', true)->orderBy('name')->get();
        $stockHistory = InventoryTransaction::query()
            ->whereIn('inventory_id', $product->inventories->pluck('id'))
            ->latest('id')->limit(15)->get();
        return view('admin.products.edit', compact('product', 'categories', 'stockHistory'));
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validatedData($request, $product);
        $currency = $this->storeCurrency();
        $newImagePaths = $this->saveImages($this->uploadedImages($request));
        $removedPaths = [];

        try {
            DB::transaction(function () use ($data, $product, $currency, $newImagePaths, &$removedPaths) {
                $product->update($this->productAttributes($data, $product));

                $price = $product->prices()->where('is_default', true)->first();
                if ($price) {
                    $price->update(['currency_id' => $currency->id, 'amount' => $data['price'], 'compare_at_amount' => $data['compare_at_amount'] ?? null, 'active' => true]);
                } else {
                    $product->prices()->create(['currency_id' => $currency->id, 'pricing_type' => 'regular', 'amount' => $data['price'], 'compare_at_amount' => $data['compare_at_amount'] ?? null, 'is_default' => true, 'active' => true]);
                }

                $this->syncSalePrice($product, $currency, $data);
                $this->saveInventory($product, (int) $data['stock_quantity'], $data);
                $removedPaths = $this->syncGallery($product, $data, $newImagePaths);
            });
        } catch (\Throwable $e) {
            foreach ($newImagePaths as $path) $this->removeSavedImage($path);
            throw $e;
        }

        foreach ($removedPaths as $path) $this->removeSavedImage($path);
        return redirect()->route('admin.products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        // Soft-delete keeps historical order/cart references intact while hiding it from the storefront.
        $product->update(['active' => false]);
        $product->delete();
        return redirect()->route('admin.products.index')->with('success', 'Product archived and removed from the Store.');
    }

    private function validatedData(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'product_category_id' => ['required', 'integer', Rule::exists('product_categories', 'id')->where('active', true)],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product?->id)],
            'product_code' => ['nullable', 'string', 'max:50', Rule::unique('products', 'product_code')->ignore($product?->id)],
            'brand' => ['nullable', 'string', 'max:191'],
            'product_type' => ['nullable', 'string', 'max:50'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'unit' => ['nullable', 'string', 'max:50'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
            'weight_unit' => ['nullable', 'string', 'max:20'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'compare_at_amount' => ['nullable', 'numeric', 'gte:price', 'max:999999999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lt:price', 'max:999999999999.99'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => array_merge(['nullable', 'date'], $request->filled('sale_starts_at') ? ['after:sale_starts_at'] : []),
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'stock_reason' => ['nullable', 'string', 'max:255'],
            'reorder_level' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'featured' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'is_digital' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'images' => ['nullable', 'array', 'max:' . self::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'primary_image' => ['nullable', 'integer'],
            'image_order' => ['nullable', 'array'],
            'image_order.*' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'sale_price.lt' => 'The sale price must be lower than the selling price.',
            'sale_ends_at.after' => 'The sale must end after it starts.',
            'images.max' => 'You can upload up to ' . self::MAX_IMAGES . ' images.',
        ]);
    }

    private const MAX_IMAGES = 8;

    /** @return UploadedFile[] */
    private function uploadedImages(Request $request): array
    {
        return array_values(array_filter(array_merge(
            $request->file('image') ? [$request->file('image')] : [],
            (array) $request->file('images', []),
        )));
    }

    /** @return string[] */
    private function saveImages(array $files): array
    {
        $paths = [];
        try {
            foreach ($files as $file) $paths[] = $this->saveImage($file);
        } catch (\Throwable $e) {
            foreach ($paths as $path) $this->removeSavedImage($path);
            throw $e;
        }
        return $paths;
    }

    /**
     * Removes ticked images, appends new uploads, applies display order and the
     * main image. Returns file paths to delete once the transaction has committed.
     */
    private function syncGallery(Product $product, array $data, array $newPaths): array
    {
        $images = $product->images()->where('active', true)->get();
        $removeIds = collect($data['remove_images'] ?? [])->map(fn ($id) => (int) $id);
        $keep = $images->reject(fn ($image) => $removeIds->contains($image->id));

        if ($keep->count() + count($newPaths) > self::MAX_IMAGES) {
            throw ValidationException::withMessages(['images' => 'A product can have up to ' . self::MAX_IMAGES . ' images. Remove some before adding more.']);
        }

        $removed = [];
        foreach ($images->diff($keep) as $image) {
            $removed[] = $image->file_path;
            $image->delete();
        }

        $order = $data['image_order'] ?? [];
        $position = 0;
        foreach ($keep->sortBy(fn ($image) => [(int) ($order[$image->id] ?? $image->sort_order), $image->id]) as $image) {
            $image->update(['sort_order' => $position++, 'alt_text' => $image->alt_text ?: $product->name]);
        }
        foreach ($newPaths as $path) {
            $product->images()->create(['media_type' => 'image', 'file_path' => $path, 'alt_text' => $product->name, 'title' => $product->name, 'featured' => false, 'active' => true, 'sort_order' => $position++]);
        }

        $all = $product->images()->where('active', true)->orderBy('sort_order')->get();
        $primaryId = (int) ($data['primary_image'] ?? 0);
        $primary = $all->firstWhere('id', $primaryId)
            ?? $all->firstWhere('featured', true)
            ?? $all->first();
        foreach ($all as $image) {
            $isPrimary = $primary && $image->id === $primary->id;
            if ((bool) $image->featured !== $isPrimary) $image->update(['featured' => $isPrimary]);
        }

        return $removed;
    }

    /** A dated (or open-ended) sale price stored as a separate "sale" price row. */
    private function syncSalePrice(Product $product, Currency $currency, array $data): void
    {
        $sale = $product->prices()->where('pricing_type', 'sale')->first();

        if (! isset($data['sale_price']) || $data['sale_price'] === null || $data['sale_price'] === '') {
            if ($sale) $sale->update(['active' => false]);
            return;
        }

        $attributes = [
            'currency_id' => $currency->id,
            'amount' => $data['sale_price'],
            'compare_at_amount' => null,
            'effective_from' => $data['sale_starts_at'] ?? null,
            'effective_until' => $data['sale_ends_at'] ?? null,
            'is_default' => false,
            'active' => true,
        ];
        $sale ? $sale->update($attributes) : $product->prices()->create($attributes + ['pricing_type' => 'sale']);
    }

    private function lowStockThreshold(): int
    {
        $value = SystemSetting::query()->where('key', 'store.low_stock_threshold')->value('value');
        return max(0, (int) ($value ?? 5));
    }

    private function productAttributes(array $data, ?Product $product = null): array
    {
        $name = trim($data['name']);
        $slugBase = Str::slug($name) ?: 'product';
        $slug = $slugBase;
        $suffix = 2;
        while (Product::withTrashed()->where('slug', $slug)->when($product, fn ($q) => $q->where('id', '!=', $product->id))->exists()) $slug = $slugBase . '-' . $suffix++;

        return [
            'product_category_id' => $data['product_category_id'],
            'product_code' => trim((string) ($data['product_code'] ?? '')) !== ''
                ? trim((string) $data['product_code'])
                : ($product?->product_code ?: $this->uniqueProductCode()),
            'sku' => trim($data['sku']), 'name' => $name, 'slug' => $slug,
            'short_description' => $data['short_description'] ?? null,
            'description' => $data['description'] ?? null,
            'product_type' => $data['product_type'] ?? null, 'brand' => $data['brand'] ?? null,
            'unit' => $data['unit'] ?? null, 'weight' => $data['weight'] ?? null,
            'weight_unit' => $data['weight_unit'] ?? null,
            'is_digital' => (bool) ($data['is_digital'] ?? false),
            'featured' => (bool) ($data['featured'] ?? false), 'active' => (bool) ($data['active'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    private function storeCurrency(): Currency
    {
        $currency = Currency::query()->where('code', 'INR')->where('is_active', true)->first();
        if (!$currency) {
            throw ValidationException::withMessages(['price' => 'An active INR currency is required. Please enable INR in the currency settings before saving products.']);
        }
        return $currency;
    }

    /**
     * Sets units on hand. Reserved units (unpaid online orders) are kept, so stock on
     * hand can never be set below them, and every change is written to the stock log.
     */
    private function saveInventory(Product $product, int $quantity, array $data = []): void
    {
        $location = InventoryLocation::query()->where('active', true)->orderByRaw("CASE WHEN location_code = 'STORE-MAIN' THEN 0 ELSE 1 END")->first();
        if (!$location) {
            $location = InventoryLocation::create(['location_code' => 'STORE-MAIN', 'name' => 'Pooja Nilayam Main Store', 'location_type' => 'store', 'country' => 'India', 'active' => true]);
        }
        $inventory = Inventory::query()->where('product_id', $product->id)->where('inventory_location_id', $location->id)->lockForUpdate()->first()
            ?? new Inventory(['product_id' => $product->id, 'inventory_location_id' => $location->id, 'quantity_on_hand' => 0, 'quantity_reserved' => 0, 'quantity_available' => 0]);
        $before = (int) $inventory->quantity_on_hand;
        $reserved = (int) $inventory->quantity_reserved;

        if ($quantity < $reserved) {
            throw ValidationException::withMessages(['stock_quantity' => "{$reserved} unit(s) are held for orders awaiting payment, so stock on hand cannot go below {$reserved}."]);
        }

        $inventory->quantity_on_hand = $quantity;
        $inventory->quantity_available = max(0, $quantity - $reserved);
        if (array_key_exists('reorder_level', $data) && $data['reorder_level'] !== null) {
            $inventory->reorder_level = (int) $data['reorder_level'];
        }
        $inventory->track_inventory = true;
        $inventory->active = true;
        $inventory->save();

        if ($quantity !== $before) {
            InventoryTransaction::create([
                'inventory_id' => $inventory->id,
                'performed_by_user_id' => auth()->id(),
                'transaction_type' => $inventory->wasRecentlyCreated ? 'opening_stock' : ($quantity > $before ? 'restock' : 'adjustment'),
                'quantity_change' => $quantity - $before,
                'quantity_before' => $before,
                'quantity_after' => $quantity,
                'reference_type' => Product::class,
                'reference_id' => $product->id,
                'reference_number' => $product->sku,
                'reason' => trim((string) ($data['stock_reason'] ?? '')) ?: 'Stock updated by admin.',
            ]);
        }
    }

    private function saveImage(?UploadedFile $image): ?string
    {
        if (!$image) return null;
        $directory = $this->frontendPublicPath() . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'products';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create the product image directory.');
        }
        $filename = Str::uuid()->toString() . '.' . strtolower($image->extension());
        $image->move($directory, $filename);
        return 'images/products/' . $filename;
    }

    private function removeSavedImage(?string $path): void
    {
        if (!$path || dirname($path) !== 'images/products') return;
        $pathBasename = basename($path);
        if ($pathBasename === '.' || $pathBasename === '..' || $pathBasename === '') return;
        $fullPath = $this->frontendPublicPath() . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'products' . DIRECTORY_SEPARATOR . $pathBasename;
        if (is_file($fullPath)) @unlink($fullPath);
    }

    private function frontendPublicPath(): string
    {
        $configured = config('store.frontend_public_path');
        if (!$configured) return public_path();

        // Relative paths are resolved from the admin Laravel project root.
        $isWindowsAbsolutePath = strlen($configured) >= 3
            && ctype_alpha($configured[0])
            && $configured[1] === ':'
            && ($configured[2] === '\\' || $configured[2] === '/');

        $resolved = str_starts_with($configured, DIRECTORY_SEPARATOR) || $isWindowsAbsolutePath
            ? $configured
            : base_path($configured);

        return rtrim($resolved, DIRECTORY_SEPARATOR);
    }

    private function uniqueProductCode(): string
    {
        do { $code = 'PN-' . Str::upper(Str::random(10)); }
        while (Product::withTrashed()->where('product_code', $code)->exists());
        return $code;
    }
}
