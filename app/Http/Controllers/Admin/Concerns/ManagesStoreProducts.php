<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Currency;
use App\Models\Inventory;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Product saving shared by the product form and the Excel bulk import, so both
 * write prices, stock, stock history and images in exactly the same way.
 */
trait ManagesStoreProducts
{
    /** Product types offered on the product form (value => label). */
    public const PRODUCT_TYPES = [
        'pooja_kit' => 'Pooja kit', 'samagri' => 'Pooja samagri', 'flower' => 'Flowers', 'idol' => 'Idol / Murti',
        'prasadam' => 'Prasadam', 'holy_book' => 'Holy book', 'kumkum' => 'Kumkum', 'turmeric' => 'Turmeric',
        'diya' => 'Diya / Lamp', 'incense' => 'Incense', 'rudraksha' => 'Rudraksha', 'yantra' => 'Yantra',
        'book' => 'Book', 'other' => 'Other',
    ];

    /** Weight units offered on the product form (value => label). */
    public const WEIGHT_UNITS = ['g' => 'Grams (g)', 'kg' => 'Kilograms (kg)', 'ml' => 'Millilitres (ml)', 'l' => 'Litres (l)'];

    /** Validation rules for the product fields (everything except images). */
    protected function productFieldRules(?Product $product = null, bool $hasSaleStart = false): array
    {
        return [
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
            'sale_ends_at' => array_merge(['nullable', 'date'], $hasSaleStart ? ['after:sale_starts_at'] : []),
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'stock_reason' => ['nullable', 'string', 'max:255'],
            'reorder_level' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'featured' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'is_digital' => ['nullable', 'boolean'],
        ];
    }

    protected function productFieldMessages(): array
    {
        return [
            'sale_price.lt' => 'The sale price must be lower than the selling price.',
            'sale_ends_at.after' => 'The sale must end after it starts.',
        ];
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
            'effective_from' => $this->saleTimeToUtc($data['sale_starts_at'] ?? null),
            'effective_until' => $this->saleTimeToUtc($data['sale_ends_at'] ?? null),
            'is_default' => false,
            'active' => true,
        ];
        $sale ? $sale->update($attributes) : $product->prices()->create($attributes + ['pricing_type' => 'sale']);
    }

    /** Sale times are typed in India time and stored in UTC like every other timestamp. */
    private function saleTimeToUtc(?string $value): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value, 'Asia/Kolkata')->utc();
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

    /** Longest side of a stored product image, in pixels (large enough for zoom on the product page). */
    private int $productImageMaxSide = 1600;

    /** WebP quality (0-100). 82 keeps photos sharp at a fraction of the JPG/PNG size. */
    private int $productImageQuality = 82;

    private function saveImage(?UploadedFile $image): ?string
    {
        if (!$image) return null;
        return $this->storeProductImage($image, false);
    }

    /**
     * Stores an uploaded image without moving it, so one uploaded file can be used by
     * several products in a bulk import. Each product gets its own file, which keeps
     * removing an image from one product safe for the others.
     */
    private function copyImage(UploadedFile $image): string
    {
        return $this->storeProductImage($image, true);
    }

    /**
     * Saves a JPG, PNG or WebP upload as a resized, compressed WebP file. If this server
     * cannot convert it (no WebP support in GD, an animated WebP, or a huge image), the
     * original file is kept exactly as before, so an upload never fails because of it.
     */
    private function storeProductImage(UploadedFile $image, bool $keepUpload): string
    {
        $directory = $this->productImageDirectory();
        $base = Str::uuid()->toString();

        $webp = $this->convertToWebp($image->getRealPath());
        if ($webp !== null) {
            if (@file_put_contents($directory . DIRECTORY_SEPARATOR . $base . '.webp', $webp) === false) {
                throw new \RuntimeException('Unable to save a product image.');
            }
            return 'images/products/' . $base . '.webp';
        }

        $filename = $base . '.' . strtolower($image->extension());
        if ($keepUpload) {
            if (!@copy($image->getRealPath(), $directory . DIRECTORY_SEPARATOR . $filename)) {
                throw new \RuntimeException('Unable to save a product image.');
            }
        } else {
            $image->move($directory, $filename);
        }
        return 'images/products/' . $filename;
    }

    /** @return string|null WebP bytes, or null when the image cannot be converted here */
    private function convertToWebp(string $path): ?string
    {
        if (!function_exists('imagewebp') || !(imagetypes() & IMG_WEBP)) return null;

        $info = @getimagesize($path);
        if (!$info || $info[0] < 1 || $info[1] < 1) return null;
        [$width, $height, $type] = $info;
        // Very large photos would need too much memory to decode; keep them as uploaded.
        if ($width * $height > 40_000_000) return null;

        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path), // fails (null) for animated WebP
            default => false,
        };
        if (!$source) return null;

        try {
            if ($type === IMAGETYPE_JPEG) $source = $this->applyExifOrientation($source, $path);
            $width = imagesx($source);
            $height = imagesy($source);

            $scale = min(1, $this->productImageMaxSide / max($width, $height));
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            $canvas = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            if (!imageistruecolor($source)) imagepalettetotruecolor($source);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            ob_start();
            $ok = imagewebp($canvas, null, $this->productImageQuality);
            $bytes = ob_get_clean();

            return $ok && is_string($bytes) && $bytes !== '' ? $bytes : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Phone photos are often stored sideways with an EXIF rotation flag; apply it. */
    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (!function_exists('exif_read_data')) return $image;
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };
        // GD images are freed automatically (imagedestroy() is deprecated as of PHP 8.5).
        return $rotated instanceof \GdImage ? $rotated : $image;
    }

    private function productImageDirectory(): string
    {
        $directory = $this->frontendPublicPath() . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'products';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create the product image directory.');
        }
        return $directory;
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
