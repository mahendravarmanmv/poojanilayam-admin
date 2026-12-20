<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ManagesStoreProducts;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Bulk product import: download a sample Excel sheet, fill one product per row,
 * upload it (with optional product images) and every row is checked before saving.
 */
class AdminProductImportController extends Controller
{
    use ManagesStoreProducts;

    public const MAX_ROWS = 500;
    public const MAX_IMAGE_FILES = 20;
    private const MAX_IMAGES_PER_PRODUCT = 8;
    private const SAMPLE_ROWS_WITH_DROPDOWNS = 1001;
    private const EXAMPLE_SKU_PREFIX = 'EXAMPLE-';

    /**
     * Sheet columns in order: key => [required, what to enter, example value].
     * The key is the column header; required headers carry a trailing "*".
     */
    public const COLUMNS = [
        'name' => [true, 'Product name as customers will see it (up to 191 characters).', 'Brass Diya (Set of 2)'],
        'sku' => [true, 'Your unique stock code for this product (up to 100 characters). Must not already exist in the store.', 'EXAMPLE-DIYA-001'],
        'category' => [true, 'Store category name exactly as in the admin (pick from the dropdown), or the category ID.', null],
        'price' => [true, 'Selling price in rupees, numbers only. Example: 499 or 499.50.', 499],
        'stock_quantity' => [true, 'Units on hand, a whole number (0 or more).', 25],
        'compare_at_price' => [false, 'MRP / compare price in rupees. Must be equal to or higher than the selling price.', 599],
        'sale_price' => [false, 'Optional sale price in rupees. Must be lower than the selling price.', 449],
        'sale_starts_at' => [false, 'When the sale starts: YYYY-MM-DD HH:MM (or DD/MM/YYYY). Empty means it starts now.', '2027-01-01 00:00'],
        'sale_ends_at' => [false, 'When the sale ends: YYYY-MM-DD HH:MM (or DD/MM/YYYY). Empty means no end date.', '2027-01-31 23:59'],
        'short_description' => [false, 'One-line summary shown on the product card (up to 500 characters).', 'Hand-polished brass diyas for daily pooja.'],
        'description' => [false, 'Full product description (up to 20,000 characters).', 'Traditional brass diyas, hand finished. Use with ghee or oil.'],
        'brand' => [false, 'Brand or maker (optional).', 'PoojaGo'],
        'product_type' => [false, 'Pick from the dropdown (optional).', 'Diya / Lamp'],
        'unit' => [false, 'Selling unit, for example pack, piece, pair.', 'pair'],
        'weight' => [false, 'Weight as a number (optional).', 250],
        'weight_unit' => [false, 'g, kg, ml or l (pick from the dropdown).', 'g'],
        'reorder_level' => [false, 'Low stock alert level. Empty uses the store default.', 5],
        'sort_order' => [false, 'Display order, lower numbers show first. Default 0.', 0],
        'product_code' => [false, 'Optional unique product code. Leave empty to create one automatically.', null],
        'active' => [false, 'Yes to show it on the Store, No to keep it hidden. Default Yes.', 'Yes'],
        'featured' => [false, 'Yes to mark it as featured. Default No.', 'No'],
        'is_digital' => [false, 'Yes for a digital product (no shipping). Default No.', 'No'],
        'image_files' => [false, 'File names of this product\'s images, separated by commas. Upload the same image files together with this sheet. The first image is the main image. Up to 8.', 'brass-diya-1.jpg, brass-diya-2.jpg'],
    ];

    /** Other header spellings that are accepted. */
    private const HEADER_ALIASES = [
        'product_name' => 'name', 'title' => 'name', 'category_name' => 'category', 'category_id' => 'category',
        'product_category' => 'category', 'selling_price' => 'price', 'stock' => 'stock_quantity', 'quantity' => 'stock_quantity',
        'units_on_hand' => 'stock_quantity', 'mrp' => 'compare_at_price', 'compare_price' => 'compare_at_price',
        'compare_at_amount' => 'compare_at_price', 'images' => 'image_files', 'image' => 'image_files', 'image_file' => 'image_files',
        'low_stock_alert' => 'reorder_level', 'display_order' => 'sort_order', 'visible' => 'active', 'digital' => 'is_digital',
    ];

    public function show()
    {
        $categories = ProductCategory::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        return view('admin.products.import', [
            'categories' => $categories,
            'columns' => self::COLUMNS,
            'maxRows' => self::MAX_ROWS,
            'maxImageFiles' => self::MAX_IMAGE_FILES,
            'result' => session('import_result'),
        ]);
    }

    public function template()
    {
        $categories = ProductCategory::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        $path = tempnam(sys_get_temp_dir(), 'pgx');

        try {
            $this->buildTemplate($categories)->save($path);
        } catch (\RuntimeException $e) {
            @unlink($path);
            return redirect()->route('admin.products.import')->with('error', $e->getMessage());
        }

        return response()->download($path, 'poojago-store-products-sample.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend(true);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv'],
            'images' => ['nullable', 'array', 'max:' . self::MAX_IMAGE_FILES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'skip_invalid' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Choose the filled Excel sheet to upload.',
            'file.extensions' => 'The sheet must be an Excel (.xlsx) or CSV file.',
            'file.max' => 'The sheet must not be larger than 5 MB.',
            'images.max' => 'You can upload up to ' . self::MAX_IMAGE_FILES . ' image files at a time.',
            'images.*.image' => 'Each product image must be a JPG, PNG or WebP picture.',
            'images.*.mimes' => 'Each product image must be a JPG, PNG or WebP picture.',
            'images.*.max' => 'Each product image must be 5 MB or smaller.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        try {
            $rows = (new SpreadsheetReader())->read($file->getRealPath(), $file->getClientOriginalExtension(), self::MAX_ROWS, 'Products');
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $headerRowNumber = array_key_first($rows);
        if ($headerRowNumber === null) {
            throw ValidationException::withMessages(['file' => 'The sheet is empty. Download the sample, add your products under the headings and upload it again.']);
        }
        $header = $this->mapHeader($rows[$headerRowNumber]);
        unset($rows[$headerRowNumber]);

        $missing = array_keys(array_filter(self::COLUMNS, fn ($c, $key) => $c[0] && ! in_array($key, $header, true), ARRAY_FILTER_USE_BOTH));
        if ($missing) {
            throw ValidationException::withMessages(['file' => 'The first row must hold the column headings from the sample sheet. Missing: ' . implode(', ', $missing) . '.']);
        }

        $currency = $this->storeCurrency();
        $images = $this->imagesByName((array) $request->file('images', []));
        $categories = ProductCategory::query()->where('active', true)->get(['id', 'name']);

        [$valid, $errors, $skippedExamples] = $this->checkRows($rows, $header, $categories, $images);

        if (! $valid && ! $errors) {
            throw ValidationException::withMessages(['file' => $skippedExamples
                ? 'Only the example row was found. Add your own products below the headings (the EXAMPLE- row is always skipped) and upload again.'
                : 'No products were found in the sheet. Add one product per row below the headings.']);
        }

        $importAnyway = $request->boolean('skip_invalid');
        $imported = [];
        if (! $errors || $importAnyway) {
            [$imported, $saveErrors] = $this->saveRows($valid, $currency, $file->getClientOriginalName());
            $errors = array_merge($errors, $saveErrors);
            usort($errors, fn ($a, $b) => $a['row'] <=> $b['row']);
        }

        $usedImages = collect($valid)->flatMap(fn ($row) => array_keys($row['images']))->unique();
        $unusedImages = array_values(array_diff(array_keys($images), $usedImages->all()));

        return redirect()->route('admin.products.import')->with('import_result', [
            'file' => mb_substr($file->getClientOriginalName(), 0, 120),
            'imported' => $imported,
            'errors' => array_slice($errors, 0, 300),
            'error_count' => count($errors),
            'not_imported_valid' => $errors && ! $importAnyway ? count($valid) : 0,
            'skipped_examples' => $skippedExamples,
            'unused_images' => array_slice($unusedImages, 0, 20),
        ]);
    }

    /** @return string[] column index => known column key (unknown columns are left out) */
    private function mapHeader(array $headerRow): array
    {
        $map = [];
        foreach ($headerRow as $index => $label) {
            $key = strtolower(trim((string) $label));
            $key = preg_replace('/\(.*?\)/', '', $key);
            $key = trim(str_replace(['*', '₹'], '', $key));
            $key = preg_replace('/[^a-z0-9]+/', '_', $key);
            $key = trim((string) $key, '_');
            $key = self::HEADER_ALIASES[$key] ?? $key;
            if (array_key_exists($key, self::COLUMNS) && ! in_array($key, $map, true)) $map[$index] = $key;
        }
        return $map;
    }

    /** @param UploadedFile[] $files @return array<string, UploadedFile> lower-case file name => file */
    private function imagesByName(array $files): array
    {
        $byName = [];
        foreach (array_filter($files) as $image) {
            $byName[$this->imageKey($image->getClientOriginalName())] = $image;
        }
        return $byName;
    }

    private function imageKey(string $name): string
    {
        $parts = preg_split('#[\\\\/]#', trim($name));
        return mb_strtolower(trim((string) end($parts)));
    }

    /**
     * Checks every row with the same rules as the product form.
     *
     * @return array{0: array, 1: array, 2: int} valid rows, row errors, number of example rows skipped
     */
    private function checkRows(array $rows, array $header, $categories, array $images): array
    {
        $categoryById = $categories->keyBy('id');
        $categoryByName = $categories->keyBy(fn ($c) => mb_strtolower(trim($c->name)));
        $typeByText = [];
        foreach (self::PRODUCT_TYPES as $value => $label) {
            $typeByText[mb_strtolower($value)] = $value;
            $typeByText[mb_strtolower($label)] = $value;
        }

        $valid = [];
        $errors = [];
        $skippedExamples = 0;
        $seenSku = [];
        $seenCode = [];

        foreach ($rows as $rowNumber => $cells) {
            $raw = [];
            foreach ($header as $index => $key) {
                $raw[$key] = trim((string) ($cells[$index] ?? ''));
            }
            if (implode('', $raw) === '') continue;

            $sku = $this->codeValue($raw['sku'] ?? '');
            if (str_starts_with(strtoupper($sku), self::EXAMPLE_SKU_PREFIX)) {
                $skippedExamples++;
                continue;
            }

            $problems = [];
            $data = [
                'name' => $raw['name'] ?? '',
                'sku' => $sku,
                'product_code' => $this->codeValue($raw['product_code'] ?? '') ?: null,
                'brand' => ($raw['brand'] ?? '') ?: null,
                'short_description' => ($raw['short_description'] ?? '') ?: null,
                'description' => ($raw['description'] ?? '') ?: null,
                'unit' => ($raw['unit'] ?? '') ?: null,
                'price' => $this->moneyValue($raw['price'] ?? ''),
                'compare_at_amount' => $this->moneyValue($raw['compare_at_price'] ?? '') ?: null,
                'sale_price' => ($v = $this->moneyValue($raw['sale_price'] ?? '')) === '' ? null : $v,
                'stock_quantity' => $this->wholeNumber($raw['stock_quantity'] ?? ''),
                'reorder_level' => ($v = $this->wholeNumber($raw['reorder_level'] ?? '')) === '' ? null : $v,
                'sort_order' => ($v = $this->wholeNumber($raw['sort_order'] ?? '')) === '' ? 0 : $v,
                'weight' => ($v = $this->moneyValue($raw['weight'] ?? '')) === '' ? null : $v,
            ];

            // Category: active category name (any letter case) or ID.
            $categoryText = $raw['category'] ?? '';
            $category = $categoryText === '' ? null
                : ($categoryByName->get(mb_strtolower($categoryText)) ?? (ctype_digit($categoryText) ? $categoryById->get((int) $categoryText) : null));
            if ($categoryText === '') $problems['product_category_id'] = 'Category is required.';
            elseif (! $category) $problems['product_category_id'] = "Category \"{$categoryText}\" was not found among the active store categories.";
            $data['product_category_id'] = $category?->id;

            $typeText = $raw['product_type'] ?? '';
            $data['product_type'] = $typeText === '' ? null : ($typeByText[mb_strtolower($typeText)] ?? null);
            if ($typeText !== '' && ! $data['product_type']) $problems['product_type'] = "Product type \"{$typeText}\" is not one of the listed types.";

            $unitText = mb_strtolower($raw['weight_unit'] ?? '');
            $data['weight_unit'] = $unitText === '' ? null : (array_key_exists($unitText, self::WEIGHT_UNITS) ? $unitText : null);
            if ($unitText !== '' && ! $data['weight_unit']) $problems['weight_unit'] = 'Weight unit must be g, kg, ml or l.';

            foreach (['active' => true, 'featured' => false, 'is_digital' => false] as $flag => $default) {
                $parsed = $this->yesNo($raw[$flag] ?? '', $default);
                if ($parsed === null) $problems[$flag] = ucfirst(str_replace('_', ' ', $flag)) . ' must be Yes or No.';
                $data[$flag] = $parsed ? 1 : 0;
            }

            foreach (['sale_starts_at', 'sale_ends_at'] as $dateField) {
                $text = $raw[$dateField] ?? '';
                $data[$dateField] = $text === '' ? null : $this->dateValue($text);
                if ($text !== '' && ! $data[$dateField]) $problems[$dateField] = str_replace('_', ' ', ucfirst($dateField)) . " \"{$text}\" is not a date. Use YYYY-MM-DD HH:MM.";
            }

            if ($sku !== '') {
                $skuKey = mb_strtolower($sku);
                if (isset($seenSku[$skuKey])) $problems['sku'] = "SKU \"{$sku}\" is also used in row {$seenSku[$skuKey]} of this sheet.";
                else $seenSku[$skuKey] = $rowNumber;
            }
            if ($data['product_code']) {
                $codeKey = mb_strtolower($data['product_code']);
                if (isset($seenCode[$codeKey])) $problems['product_code'] = "Product code \"{$data['product_code']}\" is also used in row {$seenCode[$codeKey]} of this sheet.";
                else $seenCode[$codeKey] = $rowNumber;
            }

            $rowImages = [];
            $imageText = $raw['image_files'] ?? '';
            if ($imageText !== '') {
                $names = array_values(array_unique(array_filter(array_map(fn ($n) => $this->imageKey($n), preg_split('/[,;\n\r|]+/', $imageText)))));
                if (count($names) > self::MAX_IMAGES_PER_PRODUCT) $problems['image_files'] = 'A product can have up to ' . self::MAX_IMAGES_PER_PRODUCT . ' images.';
                $missingImages = array_values(array_filter($names, fn ($n) => ! isset($images[$n])));
                if ($missingImages) $problems['image_files'] = 'Image file(s) not uploaded with the sheet: ' . implode(', ', $missingImages) . '.';
                foreach ($names as $n) if (isset($images[$n])) $rowImages[$n] = $images[$n];
            }

            $rules = $this->productFieldRules(null, $data['sale_starts_at'] !== null);
            unset($rules['stock_reason']);
            foreach (array_keys($problems) as $field) unset($rules[$field]);

            $validator = Validator::make($data, $rules, $this->productFieldMessages() + [
                'sku.unique' => "SKU \"{$sku}\" already exists in the store (it may belong to an archived product).",
                'product_code.unique' => 'This product code already exists in the store.',
                'compare_at_amount.gte' => 'MRP / compare price must be equal to or higher than the selling price.',
            ], [
                'name' => 'product name', 'sku' => 'SKU', 'price' => 'selling price', 'compare_at_amount' => 'MRP / compare price',
                'sale_price' => 'sale price', 'sale_starts_at' => 'sale start', 'sale_ends_at' => 'sale end',
                'stock_quantity' => 'stock quantity', 'reorder_level' => 'reorder level', 'sort_order' => 'sort order',
                'short_description' => 'short description', 'product_code' => 'product code',
            ]);

            $messages = array_values($problems);
            if ($validator->fails()) $messages = array_merge($messages, $validator->errors()->all());

            if ($messages) {
                $errors[] = ['row' => $rowNumber, 'sku' => mb_substr($sku, 0, 100), 'name' => mb_substr($data['name'], 0, 120), 'messages' => array_values(array_unique($messages))];
                continue;
            }

            $valid[] = ['row' => $rowNumber, 'data' => $validator->validated(), 'images' => $rowImages];
        }

        return [$valid, $errors, $skippedExamples];
    }

    /** Saves each valid row in its own transaction, the same way the product form does. */
    private function saveRows(array $valid, $currency, string $fileName): array
    {
        $imported = [];
        $errors = [];
        $reason = mb_substr('Opening stock from bulk import (' . $fileName . ')', 0, 255);

        foreach ($valid as $row) {
            $data = $row['data'] + ['stock_reason' => $reason];
            $paths = [];
            try {
                foreach ($row['images'] as $image) $paths[] = $this->copyImage($image);

                $product = DB::transaction(function () use ($data, $currency, $paths) {
                    $product = Product::create($this->productAttributes($data));
                    $product->prices()->create([
                        'currency_id' => $currency->id, 'pricing_type' => 'regular',
                        'amount' => $data['price'], 'compare_at_amount' => $data['compare_at_amount'] ?? null,
                        'is_default' => true, 'active' => true,
                    ]);
                    $this->syncSalePrice($product, $currency, $data);
                    $this->saveInventory($product, (int) $data['stock_quantity'], $data);
                    foreach ($paths as $index => $path) {
                        $product->images()->create(['media_type' => 'image', 'file_path' => $path, 'alt_text' => $data['name'], 'title' => $data['name'], 'featured' => $index === 0, 'active' => true, 'sort_order' => $index]);
                    }
                    return $product;
                });

                $imported[] = ['row' => $row['row'], 'id' => $product->id, 'name' => mb_substr($product->name, 0, 120), 'sku' => $product->sku, 'active' => (bool) $product->active, 'images' => count($paths)];
            } catch (ValidationException $e) {
                foreach ($paths as $path) $this->removeSavedImage($path);
                $errors[] = ['row' => $row['row'], 'sku' => $data['sku'], 'name' => $data['name'], 'messages' => collect($e->errors())->flatten()->all()];
            } catch (\Throwable $e) {
                foreach ($paths as $path) $this->removeSavedImage($path);
                report($e);
                $errors[] = ['row' => $row['row'], 'sku' => $data['sku'], 'name' => $data['name'], 'messages' => ['This product could not be saved. Please check the row and try again.']];
            }
        }

        return [$imported, $errors];
    }

    private function codeValue(string $value): string
    {
        $value = trim($value);
        // Excel can turn a numeric code like 1001 into "1001.0".
        return preg_match('/^\d+\.0+$/', $value) ? preg_replace('/\.0+$/', '', $value) : $value;
    }

    private function moneyValue(string $value): string
    {
        $clean = str_replace(['₹', ',', ' ', 'Rs.', 'Rs', 'INR'], '', trim($value));
        if (is_numeric($clean)) return (string) round((float) $clean, 3);
        return $clean;
    }

    private function wholeNumber(string $value): string
    {
        $clean = str_replace([',', ' '], '', trim($value));
        if (is_numeric($clean) && floor((float) $clean) == (float) $clean) return (string) (int) $clean;
        return $clean;
    }

    private function yesNo(string $value, bool $default): ?bool
    {
        $v = mb_strtolower(trim($value));
        if ($v === '') return $default;
        if (in_array($v, ['yes', 'y', 'true', '1', 'active', 'on', 'visible', 'show'], true)) return true;
        if (in_array($v, ['no', 'n', 'false', '0', 'inactive', 'off', 'hidden', 'hide'], true)) return false;
        return null;
    }

    private function dateValue(string $value): ?string
    {
        $value = trim($value);
        // Excel stores dates as a day count from 1899-12-30, with the time as a fraction.
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            $seconds = (int) round(((float) $value - 25569) * 86400);
            return Carbon::createFromTimestampUTC($seconds)->format('Y-m-d H:i:s');
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i', 'Y-m-d', 'd/m/Y H:i', 'd/m/Y', 'd-m-Y H:i', 'd-m-Y', 'd.m.Y H:i', 'd.m.Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!' . $format, $value);
                if ($date && $date->format($format) === $value) return $date->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                // try the next format
            }
        }
        return null;
    }

    private function buildTemplate($categories): XlsxWriter
    {
        $keys = array_keys(self::COLUMNS);
        $headerRow = [];
        $exampleRow = [];
        foreach (self::COLUMNS as $key => [$required, , $example]) {
            $headerRow[] = ['v' => $key . ($required ? '*' : ''), 's' => $required ? XlsxWriter::STYLE_HEADER_REQUIRED : XlsxWriter::STYLE_HEADER_OPTIONAL];
            if ($key === 'category') $example = $categories->first()?->name ?? 'Your category name';
            $exampleRow[] = ['v' => $example, 's' => XlsxWriter::STYLE_EXAMPLE];
        }

        $widths = array_map(fn ($key) => match ($key) {
            'name', 'short_description', 'description' => 34,
            'image_files' => 36,
            'category', 'product_type' => 22,
            'sku', 'sale_starts_at', 'sale_ends_at', 'product_code' => 18,
            default => 14,
        }, $keys);

        $col = fn (string $key) => XlsxWriter::columnLetter(array_search($key, $keys, true));
        $lastRow = self::SAMPLE_ROWS_WITH_DROPDOWNS;
        $categoryCount = max(1, $categories->count());
        $validations = [
            ['range' => $col('category') . "2:{$col('category')}{$lastRow}", 'formula' => 'Lists!$A$2:$A$' . ($categoryCount + 1), 'error' => 'Use a store category from the list (or its ID).', 'promptTitle' => 'Category', 'prompt' => 'Pick a store category from the list.'],
            ['range' => $col('product_type') . "2:{$col('product_type')}{$lastRow}", 'formula' => 'Lists!$B$2:$B$' . (count(self::PRODUCT_TYPES) + 1)],
            ['range' => $col('weight_unit') . "2:{$col('weight_unit')}{$lastRow}", 'list' => array_keys(self::WEIGHT_UNITS)],
        ];
        foreach (['active', 'featured', 'is_digital'] as $flag) {
            $validations[] = ['range' => $col($flag) . "2:{$col($flag)}{$lastRow}", 'list' => ['Yes', 'No']];
        }

        // Instructions sheet.
        $s = XlsxWriter::STYLE_BOLD;
        $guide = [
            [['v' => 'PoojaGo store products: bulk upload guide', 's' => XlsxWriter::STYLE_TITLE]],
            [],
            [['v' => 'How to use this file', 's' => $s]],
            ['1. Fill the "Products" sheet: one product per row, starting from row 3 (or overwrite the grey example row in row 2).'],
            ['2. Keep the headings in row 1 exactly as they are. Columns marked * (dark heading) are required.'],
            ['3. Rows whose SKU starts with EXAMPLE- are always skipped, so the example row never gets imported.'],
            ['4. Images: type the image file names in the image_files column (comma separated), then choose those same files in the "Product images" box when you upload this sheet. Up to ' . self::MAX_IMAGE_FILES . ' image files per upload; you can also add images later from Edit product.'],
            ['5. Save as Excel Workbook (.xlsx) or CSV, and upload it from Admin > Store > Manage Store > Bulk import. Up to ' . self::MAX_ROWS . ' products per file.'],
            ['6. Every row is checked first. If any row has a problem you get a list of row numbers and what to fix, and nothing is saved unless you choose to import the valid rows anyway.'],
            [],
            [['v' => 'Column', 's' => XlsxWriter::STYLE_HEADER_REQUIRED], ['v' => 'Required', 's' => XlsxWriter::STYLE_HEADER_REQUIRED], ['v' => 'What to enter', 's' => XlsxWriter::STYLE_HEADER_REQUIRED], ['v' => 'Example', 's' => XlsxWriter::STYLE_HEADER_REQUIRED]],
        ];
        foreach (self::COLUMNS as $key => [$required, $help, $example]) {
            if ($key === 'category') $example = $categories->first()?->name ?? '';
            $guide[] = [['v' => $key, 's' => $s], $required ? 'Yes' : 'No', ['v' => $help, 's' => XlsxWriter::STYLE_WRAP], $example === null ? '' : (string) $example];
        }
        $guide[] = [];
        $guide[] = [['v' => 'Your active store categories', 's' => $s]];
        $guide[] = [['v' => 'Category ID', 's' => XlsxWriter::STYLE_HEADER_OPTIONAL], ['v' => 'Category name (use in the category column)', 's' => XlsxWriter::STYLE_HEADER_OPTIONAL]];
        foreach ($categories as $category) $guide[] = [$category->id, $category->name];
        if ($categories->isEmpty()) $guide[] = ['', 'No active categories yet. Create one under Store Categories before importing.'];
        $guide[] = [];
        $guide[] = [['v' => 'Product types', 's' => $s]];
        foreach (self::PRODUCT_TYPES as $label) $guide[] = ['', $label];

        $lists = [[['v' => 'Categories', 's' => $s], ['v' => 'Product types', 's' => $s]]];
        $categoryNames = $categories->pluck('name')->values()->all();
        $typeLabels = array_values(self::PRODUCT_TYPES);
        for ($i = 0, $n = max(count($categoryNames), count($typeLabels)); $i < $n; $i++) {
            $lists[] = [$categoryNames[$i] ?? null, $typeLabels[$i] ?? null];
        }

        return (new XlsxWriter())
            ->addSheet('Products', [$headerRow, $exampleRow], $widths, true, false, $validations)
            ->addSheet('Instructions', $guide, [22, 12, 80, 30])
            ->addSheet('Lists', $lists, [30, 22], false, true);
    }
}
