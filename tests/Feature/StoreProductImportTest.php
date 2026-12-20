<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Excel bulk import of store products. Runs inside a transaction against the local
 * test database; uploaded images go to a temporary folder that is deleted afterwards.
 */
class StoreProductImportTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $imageRoot;
    private ProductCategory $category;
    private array $tempFiles = [];

    private const HEADER = ['name*', 'sku*', 'category*', 'price*', 'stock_quantity*', 'compare_at_price', 'sale_price', 'sale_ends_at', 'product_type', 'weight_unit', 'active', 'featured', 'image_files'];

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Import Admin', 'email' => 'import-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);
        Currency::query()->firstOrCreate(['code' => 'INR'], ['name' => 'Indian Rupee', 'symbol' => '₹', 'decimal_places' => 2, 'is_active' => true]);

        $this->category = ProductCategory::query()->forceCreate([
            'category_code' => 'IC-' . Str::upper(Str::random(8)), 'name' => 'Import Lamps ' . Str::random(5), 'slug' => 'import-lamps-' . Str::lower(Str::random(6)),
            'sort_order' => 0, 'featured' => false, 'active' => true,
        ]);

        $this->imageRoot = storage_path('framework/testing/import-images-' . Str::random(6));
        config(['store.frontend_public_path' => $this->imageRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->imageRoot);
        foreach ($this->tempFiles as $file) @unlink($file);
        parent::tearDown();
    }

    private function xlsx(array $rows, string $name = 'products.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        $this->tempFiles[] = $path;
        (new XlsxWriter())->addSheet('Products', array_merge([self::HEADER], $rows))->save($path);
        return new UploadedFile($path, $name, null, null, true);
    }

    private function sku(): string
    {
        return 'IMP-' . Str::upper(Str::random(8));
    }

    public function test_guests_cannot_use_the_import(): void
    {
        $this->get(route('admin.products.import'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.products.import.template'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.products.import.store'))->assertRedirect(route('admin.login'));
    }

    public function test_import_page_and_products_list_link_open(): void
    {
        $this->actingAs($this->admin)->get(route('admin.products.index'))->assertOk()->assertSee(route('admin.products.import'));
        $this->actingAs($this->admin)->get(route('admin.products.import'))->assertOk()
            ->assertSee('Download sample Excel')->assertSee('Check and import')->assertSee('image_files');
    }

    public function test_sample_excel_has_headers_example_row_and_categories(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.products.import.template'));
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        $path = $response->baseResponse->getFile()->getPathname();
        $rows = (new SpreadsheetReader())->read($path, 'xlsx', 10, 'Products');
        $this->assertSame('name*', $rows[1][0]);
        $this->assertContains('stock_quantity*', $rows[1]);
        $this->assertContains('image_files', $rows[1]);
        $this->assertStringStartsWith('EXAMPLE-', $rows[2][1]);

        $guide = (new SpreadsheetReader())->read($path, 'xlsx', 200, 'Instructions');
        $this->assertTrue(collect($guide)->flatten()->contains($this->category->name));
    }

    public function test_valid_rows_are_imported_with_prices_stock_and_images(): void
    {
        $skuA = $this->sku();
        $skuB = $this->sku();
        $file = $this->xlsx([
            ['Example product', 'EXAMPLE-DIYA-001', $this->category->name, 499, 25],
            ['Brass Diya', $skuA, mb_strtoupper($this->category->name), '₹1,299', 12, 1499, 999, '2030-01-31 23:59', 'Diya / Lamp', 'g', 'Yes', 'yes', 'front.jpg, side.png'],
            ['Cotton Wicks', $skuB, (string) $this->category->id, 49.5, 0, null, null, null, 'samagri', null, 'No', null, 'front.jpg'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.products.import.store'), [
            'file' => $file,
            'images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('Side.PNG')],
        ])->assertRedirect(route('admin.products.import'))->assertSessionHas('import_result', fn ($r) => count($r['imported']) === 2 && $r['error_count'] === 0 && $r['skipped_examples'] === 1);

        $this->assertDatabaseMissing('products', ['sku' => 'EXAMPLE-DIYA-001']);

        $diya = Product::query()->where('sku', $skuA)->firstOrFail();
        $this->assertSame($this->category->id, (int) $diya->product_category_id);
        $this->assertSame('diya', $diya->product_type);
        $this->assertTrue($diya->active);
        $this->assertTrue($diya->featured);
        $this->assertNotEmpty($diya->product_code);
        $regular = $diya->prices()->where('is_default', true)->first();
        $this->assertEquals(1299, (float) $regular->amount);
        $this->assertEquals(1499, (float) $regular->compare_at_amount);
        $this->assertEquals(999, (float) $diya->prices()->where('pricing_type', 'sale')->value('amount'));

        $inventory = Inventory::query()->where('product_id', $diya->id)->first();
        $this->assertSame(12, (int) $inventory->quantity_available);
        $log = InventoryTransaction::query()->where('inventory_id', $inventory->id)->first();
        $this->assertSame('opening_stock', $log->transaction_type);
        $this->assertStringContainsString('bulk import', $log->reason);

        $this->assertSame(2, $diya->images()->count());
        $this->assertSame(1, $diya->images()->where('featured', true)->count());
        foreach ($diya->images as $image) $this->assertFileExists($this->imageRoot . '/' . $image->file_path);

        // The same uploaded image used by two products is stored as two separate files.
        $wicks = Product::query()->where('sku', $skuB)->firstOrFail();
        $this->assertFalse($wicks->active);
        $this->assertSame(1, $wicks->images()->count());
        $this->assertNotSame($wicks->images()->value('file_path'), $diya->images()->where('featured', true)->value('file_path'));
        $this->assertSame(0, (int) Inventory::query()->where('product_id', $wicks->id)->value('quantity_available'));
    }

    public function test_any_bad_row_stops_the_import_and_lists_clear_row_errors(): void
    {
        $existing = $this->sku();
        Product::query()->forceCreate(['product_category_id' => $this->category->id, 'product_code' => 'P-' . Str::random(8), 'sku' => $existing, 'name' => 'Existing', 'slug' => 'existing-' . Str::lower(Str::random(6)), 'active' => true, 'sort_order' => 0]);
        $good = $this->sku();
        $dup = $this->sku();

        $file = $this->xlsx([
            ['Good item', $good, $this->category->name, 100, 5],
            ['Unknown category', $this->sku(), 'No Such Category', 100, 5],
            ['Already there', $existing, $this->category->name, 100, 5],
            ['Bad numbers', $this->sku(), $this->category->name, 'abc', -2, 50],
            ['First copy', $dup, $this->category->name, 100, 5],
            ['Second copy', $dup, $this->category->name, 100, 5],
            ['Missing image', $this->sku(), $this->category->name, 100, 5, null, null, null, null, null, 'maybe', null, 'nothere.jpg'],
            ['Sale too high', $this->sku(), $this->category->name, 100, 5, null, 150],
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.products.import.store'), ['file' => $file]);
        $response->assertRedirect(route('admin.products.import'));
        $result = session('import_result');

        $this->assertSame([], $result['imported']);
        $this->assertSame(0, Product::query()->where('sku', $good)->count(), 'Nothing is saved while any row has problems.');
        $this->assertSame(2, $result['not_imported_valid']);
        $byRow = collect($result['errors'])->keyBy('row');
        $this->assertSame([3, 4, 5, 7, 8, 9], $byRow->keys()->all());
        $this->assertStringContainsString('No Such Category', implode(' ', $byRow[3]['messages']));
        $this->assertStringContainsString('already exists', implode(' ', $byRow[4]['messages']));
        $this->assertGreaterThanOrEqual(2, count($byRow[5]['messages']));
        $this->assertStringContainsString('selling price', implode(' ', $byRow[5]['messages']));
        $this->assertStringContainsString('row 6', implode(' ', $byRow[7]['messages']));
        $this->assertStringContainsString('nothere.jpg', implode(' ', $byRow[8]['messages']));
        $this->assertStringContainsString('Yes or No', implode(' ', $byRow[8]['messages']));
        $this->assertStringContainsString('lower than the selling price', implode(' ', $byRow[9]['messages']));

        $this->actingAs($this->admin)->get(route('admin.products.import'))->assertOk()->assertSee('Nothing was imported')->assertSee('Row 3')->assertSee('No Such Category');
    }

    public function test_valid_rows_can_be_imported_while_bad_rows_are_skipped(): void
    {
        $good = $this->sku();
        $file = $this->xlsx([
            ['Good item', $good, $this->category->name, 100, 5],
            ['Bad item', $this->sku(), $this->category->name, null, 5],
        ]);

        $this->actingAs($this->admin)->post(route('admin.products.import.store'), ['file' => $file, 'skip_invalid' => 1])
            ->assertSessionHas('import_result', fn ($r) => count($r['imported']) === 1 && $r['error_count'] === 1 && $r['errors'][0]['row'] === 3);
        $this->assertSame(1, Product::query()->where('sku', $good)->count());
    }

    public function test_csv_files_are_accepted(): void
    {
        $sku = $this->sku();
        $path = tempnam(sys_get_temp_dir(), 'csv');
        $this->tempFiles[] = $path;
        file_put_contents($path, "\xEF\xBB\xBFname*,sku*,category*,price*,stock_quantity*\n\"Kumkum, 50g\",{$sku},\"{$this->category->name}\",60,40\n");

        $this->actingAs($this->admin)->post(route('admin.products.import.store'), ['file' => new UploadedFile($path, 'products.csv', 'text/csv', null, true)])
            ->assertSessionHas('import_result', fn ($r) => count($r['imported']) === 1);
        $this->assertSame('Kumkum, 50g', Product::query()->where('sku', $sku)->value('name'));
    }

    public function test_wrong_files_and_headers_are_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.import.store'), ['file' => UploadedFile::fake()->create('products.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('file');

        $path = tempnam(sys_get_temp_dir(), 'bad');
        $this->tempFiles[] = $path;
        file_put_contents($path, 'not a zip');
        $this->actingAs($this->admin)->post(route('admin.products.import.store'), ['file' => new UploadedFile($path, 'products.xlsx', null, null, true)])
            ->assertSessionHasErrors('file');

        $wrong = tempnam(sys_get_temp_dir(), 'hdr');
        $this->tempFiles[] = $wrong;
        (new XlsxWriter())->addSheet('Products', [['Title', 'Code'], ['A', 'B']])->save($wrong);
        $this->actingAs($this->admin)->post(route('admin.products.import.store'), ['file' => new UploadedFile($wrong, 'products.xlsx', null, null, true)])
            ->assertSessionHasErrors(['file' => 'The first row must hold the column headings from the sample sheet. Missing: sku, category, price, stock_quantity.']);

        $this->actingAs($this->admin)->post(route('admin.products.import.store'), ['file' => $this->xlsx([['Example', 'EXAMPLE-1', $this->category->name, 1, 1]])])
            ->assertSessionHasErrors('file');
    }

    public function test_uploaded_images_are_resized_and_saved_as_webp(): void
    {
        $sku = $this->sku();
        $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Big Photo Item', 'sku' => $sku, 'product_category_id' => $this->category->id,
            'price' => 100, 'stock_quantity' => 1, 'active' => 1,
            'images' => [UploadedFile::fake()->image('photo.jpg', 3000, 2000), UploadedFile::fake()->image('logo.png', 400, 400)],
        ])->assertRedirect(route('admin.products.index'));

        $paths = Product::query()->where('sku', $sku)->firstOrFail()->images()->orderBy('sort_order')->pluck('file_path')->all();
        $this->assertCount(2, $paths);
        foreach ($paths as $path) {
            $this->assertStringEndsWith('.webp', $path);
            $this->assertSame('image/webp', getimagesize($this->imageRoot . '/' . $path)['mime']);
        }
        [$width, $height] = getimagesize($this->imageRoot . '/' . $paths[0]);
        $this->assertSame([1600, 1067], [$width, $height]);
        $this->assertSame(400, getimagesize($this->imageRoot . '/' . $paths[1])[0], 'Small images are not enlarged.');

        $importSku = $this->sku();
        $this->actingAs($this->admin)->post(route('admin.products.import.store'), [
            'file' => $this->xlsx([['Imported Photo', $importSku, $this->category->name, 10, 1, null, null, null, null, null, 'Yes', null, 'photo.jpg']]),
            'images' => [UploadedFile::fake()->image('photo.jpg', 800, 600)],
        ])->assertSessionHas('import_result', fn ($r) => count($r['imported']) === 1);
        $this->assertStringEndsWith('.webp', Product::query()->where('sku', $importSku)->firstOrFail()->images()->value('file_path'));
    }
}
