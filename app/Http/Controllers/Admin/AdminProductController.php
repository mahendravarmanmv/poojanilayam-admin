<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ManagesStoreProducts;
use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\CartItem;
use App\Models\InventoryTransaction;
use App\Models\OrderItem;
use App\Models\SystemSetting;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\UploadedFile;

class AdminProductController extends Controller
{
    use ManagesStoreProducts;

    public function index(Request $request)
    {
        $lowStock = $this->lowStockThreshold();
        $archived = $request->input('status') === 'archived';
        $products = Product::query()
            ->when($archived, fn ($q) => $q->onlyTrashed())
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
        return view('admin.products.index', compact('products', 'categories', 'lowStock', 'archived') + [
            'archivedCount' => Product::onlyTrashed()->count(),
            'keptReasons' => $archived ? $this->keptReasons($products->pluck('id')->all()) : [],
        ]);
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
        return redirect()->route('admin.products.index')->with('success', 'Product archived and removed from the Store. You can bring it back from the Archived list.');
    }

    /** Brings an archived product back. It stays hidden until it is switched on, so price and stock can be checked first. */
    public function restore(int $product)
    {
        $archived = Product::onlyTrashed()->findOrFail($product);
        $archived->restore();

        return redirect()->route('admin.products.edit', $archived)
            ->with('success', '"' . $archived->name . '" is back. Check the price and stock, switch on "Visible on Store" and save to sell it again.');
    }

    /** Removes an archived product for good. Products that were ordered or reviewed are kept, so past orders stay complete. */
    public function forceDestroy(int $product)
    {
        [$name, $paths] = DB::transaction(function () use ($product) {
            $archived = Product::onlyTrashed()->lockForUpdate()->findOrFail($product);
            if ($reason = $this->keptReasons([$archived->id])[$archived->id] ?? null) {
                throw ValidationException::withMessages(['product' => '"' . $archived->name . '" cannot be deleted forever. ' . $reason]);
            }

            $paths = DB::table('product_images')->where('product_id', $archived->id)->pluck('file_path')->all();
            CartItem::query()->where('product_id', $archived->id)->delete();
            // The database removes its prices, stock, photos and wishlist entries with it.
            $archived->forceDelete();

            return [$archived->name, $paths];
        });

        foreach (array_unique($paths) as $path) {
            if (! ProductImage::query()->where('file_path', $path)->exists()) $this->removeSavedImage($path);
        }

        return redirect()->route('admin.products.index', ['status' => 'archived'])->with('success', '"' . $name . '" was deleted forever.');
    }

    /**
     * Why these products must be kept. Products that can be deleted are not in the list.
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    private function keptReasons(array $ids): array
    {
        $orders = OrderItem::query()->whereIn('product_id', $ids)->groupBy('product_id')
            ->selectRaw('product_id, COUNT(DISTINCT order_id) as total')->pluck('total', 'product_id')
            ->map(fn ($total) => 'Kept because it is in ' . $total . ' past ' . ($total == 1 ? 'order.' : 'orders.'))->all();
        $reviews = Review::query()->withoutGlobalScopes()->where('reviewable_type', Product::class)->whereIn('reviewable_id', $ids)
            ->distinct()->pluck('reviewable_id')->mapWithKeys(fn ($id) => [$id => 'Kept because customers reviewed it.'])->all();

        return $orders + $reviews;
    }

    private function validatedData(Request $request, ?Product $product = null): array
    {
        return $request->validate(array_merge($this->productFieldRules($product, $request->filled('sale_starts_at')), [
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'images' => ['nullable', 'array', 'max:' . self::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'primary_image' => ['nullable', 'integer'],
            'image_order' => ['nullable', 'array'],
            'image_order.*' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]), $this->productFieldMessages() + [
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

    private function lowStockThreshold(): int
    {
        $value = SystemSetting::query()->where('key', 'store.low_stock_threshold')->value('value');
        return max(0, (int) ($value ?? 5));
    }
}
