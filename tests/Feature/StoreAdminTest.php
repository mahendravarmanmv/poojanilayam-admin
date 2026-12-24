<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\CustomerProfile;
use App\Models\Inventory;
use App\Models\InventoryLocation;
use App\Models\InventoryReservation;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPrice;
use App\Models\Role;
use App\Models\StoreServiceablePincode;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Store admin screens. Runs against the local test database inside a transaction,
 * and stores uploaded images in a temporary folder that is deleted afterwards.
 */
class StoreAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $imageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Store Admin', 'email' => 'store-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        Currency::query()->firstOrCreate(['code' => 'INR'], ['name' => 'Indian Rupee', 'symbol' => '₹', 'decimal_places' => 2, 'is_active' => true]);

        $this->imageRoot = storage_path('framework/testing/store-images-' . Str::random(6));
        config(['store.frontend_public_path' => $this->imageRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->imageRoot);
        parent::tearDown();
    }

    private function category(): ProductCategory
    {
        return ProductCategory::query()->forceCreate([
            'category_code' => 'TC-' . Str::upper(Str::random(8)), 'name' => 'Test Category', 'slug' => 'test-category-' . Str::lower(Str::random(6)),
            'sort_order' => 0, 'featured' => false, 'active' => true,
        ]);
    }

    private function productPayload(ProductCategory $category, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Brass Kalash ' . Str::random(4),
            'sku' => 'SKU-' . Str::upper(Str::random(8)),
            'product_category_id' => $category->id,
            'price' => 500,
            'stock_quantity' => 10,
            'active' => 1,
        ], $overrides);
    }

    public function test_an_archived_product_can_be_found_and_restored(): void
    {
        $this->actingAs($this->admin);
        $data = $this->productPayload($this->category());
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', $data['sku'])->firstOrFail();
        $this->delete(route('admin.products.destroy', $product));

        $this->get(route('admin.products.index', ['search' => $data['sku']]))->assertOk()->assertDontSee($data['name']);
        $this->get(route('admin.products.index', ['search' => $data['sku'], 'status' => 'archived']))->assertOk()
            ->assertSee($data['name'])->assertSee(route('admin.products.restore', $product->id));

        $this->patch(route('admin.products.restore', $product->id))->assertRedirect(route('admin.products.edit', $product));
        $product->refresh();
        $this->assertNull($product->deleted_at);
        $this->assertFalse((bool) $product->active, 'A restored product stays hidden until the admin switches it on.');
        $this->assertSame(10, (int) $product->inventories()->sum('quantity_available'));
        $this->get(route('admin.products.edit', $product))->assertOk();
        // Nothing left to restore.
        $this->patch(route('admin.products.restore', $product->id))->assertNotFound();
    }

    public function test_only_an_archived_product_without_orders_can_be_deleted_forever(): void
    {
        $this->actingAs($this->admin);
        $data = $this->productPayload($this->category());
        $this->post(route('admin.products.store'), $data + ['images' => [UploadedFile::fake()->image('diya.jpg', 60, 60)]])->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', $data['sku'])->firstOrFail();
        $file = $this->imageRoot . '/' . $product->images()->value('file_path');
        $this->assertFileExists($file);
        $forever = route('admin.products.force-destroy', $product->id);
        $archive = route('admin.products.index', ['search' => $data['sku'], 'status' => 'archived']);

        // A product still in the shop has to be archived first.
        $this->delete($forever)->assertNotFound();
        $this->delete(route('admin.products.destroy', $product));
        $this->get($archive)->assertOk()->assertSee($forever);

        $order = $this->order('cod', 'delivered', 'paid');
        $item = \App\Models\OrderItem::query()->forceCreate(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $data['name'], 'product_sku' => $data['sku'],
            'quantity' => 1, 'unit_price' => 500, 'line_total' => 500]);
        $this->get($archive)->assertOk()->assertSee('Kept because it is in 1 past order.')->assertDontSee($forever);
        $this->delete($forever)->assertSessionHasErrors('product');
        $this->assertSame($product->id, (int) $item->fresh()->product_id);
        $this->assertFileExists($file);

        $item->delete();
        $cart = \App\Models\Cart::query()->forceCreate(['user_id' => $this->admin->id, 'cart_token' => Str::random(40), 'currency_code' => 'INR', 'status' => 'active']);
        \App\Models\CartItem::query()->forceCreate(['cart_id' => $cart->id, 'product_id' => $product->id, 'product_name' => $data['name'], 'sku' => $data['sku'], 'quantity' => 1, 'unit_price' => 500, 'line_total' => 500]);
        $this->delete($forever)->assertSessionHasNoErrors()->assertRedirect(route('admin.products.index', ['status' => 'archived']));
        $this->assertNull(Product::withTrashed()->find($product->id));
        $this->assertSame(0, Inventory::query()->where('product_id', $product->id)->count());
        $this->assertSame(0, \App\Models\CartItem::query()->where('product_id', $product->id)->count());
        $this->assertFileDoesNotExist($file);
        $this->delete($forever)->assertNotFound();
    }

    public function test_guests_cannot_open_store_admin_pages(): void
    {
        $this->get(route('admin.store-settings.edit'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.products.index'))->assertRedirect(route('admin.login'));
    }

    public function test_store_settings_are_saved_and_need_one_payment_method(): void
    {
        $this->actingAs($this->admin)->get(route('admin.store-settings.edit'))->assertOk()->assertSee('Store Settings');

        $values = [
            'store_shipping_flat_fee' => 60, 'store_free_shipping_threshold' => 799,
            'store_cod_enabled' => 1, 'store_online_payment_enabled' => 1, 'store_restrict_to_serviceable_pincodes' => 0,
            'store_default_delivery_days_min' => 2, 'store_default_delivery_days_max' => 5,
            'store_low_stock_threshold' => 3, 'store_max_quantity_per_item' => 5, 'store_payment_window_minutes' => 20,
        ];
        $this->actingAs($this->admin)->put(route('admin.store-settings.update'), $values)->assertRedirect(route('admin.store-settings.edit'));
        $this->assertSame('60', SystemSetting::query()->where('key', 'store.shipping_flat_fee')->value('value'));
        $this->assertSame('20', SystemSetting::query()->where('key', 'store.payment_window_minutes')->value('value'));

        $this->actingAs($this->admin)->put(route('admin.store-settings.update'), array_merge($values, ['store_cod_enabled' => 0, 'store_online_payment_enabled' => 0]))
            ->assertSessionHasErrors('store_cod_enabled');
        $this->actingAs($this->admin)->put(route('admin.store-settings.update'), array_merge($values, ['store_default_delivery_days_max' => 1]))
            ->assertSessionHasErrors('store_default_delivery_days_max');
    }

    public function test_pincodes_can_be_added_in_bulk_toggled_and_removed(): void
    {
        $this->actingAs($this->admin)->post(route('admin.store-settings.pincodes.store'), [
            'pincodes' => "500001, 500002\n500003", 'city' => 'Hyderabad', 'shipping_fee' => 30, 'cod_available' => 0,
        ])->assertRedirect();
        $this->assertSame(3, StoreServiceablePincode::query()->whereIn('pincode', ['500001', '500002', '500003'])->count());
        $this->assertFalse((bool) StoreServiceablePincode::query()->where('pincode', '500001')->value('cod_available'));

        $this->actingAs($this->admin)->post(route('admin.store-settings.pincodes.store'), ['pincodes' => '012345, 12345'])
            ->assertSessionHasErrors('pincodes');

        $pin = StoreServiceablePincode::query()->where('pincode', '500002')->first();
        $this->actingAs($this->admin)->patch(route('admin.store-settings.pincodes.update', $pin), ['is_active' => 0, 'cod_available' => 1])->assertRedirect();
        $this->assertFalse((bool) $pin->fresh()->is_active);

        $this->actingAs($this->admin)->delete(route('admin.store-settings.pincodes.destroy', $pin))->assertRedirect();
        $this->assertNull($pin->fresh());
    }

    public function test_product_is_created_with_gallery_sale_price_and_opening_stock(): void
    {
        $category = $this->category();
        $payload = $this->productPayload($category, [
            'sale_price' => 450, 'sale_ends_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'reorder_level' => 4,
            'images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('side.png')],
        ]);

        $this->actingAs($this->admin)->post(route('admin.products.store'), $payload)->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        $this->assertSame(2, $product->images()->count());
        $this->assertSame(1, $product->images()->where('featured', true)->count());
        foreach ($product->images as $image) {
            $this->assertFileExists($this->imageRoot . '/' . $image->file_path);
        }
        $sale = $product->prices()->where('pricing_type', 'sale')->first();
        $this->assertEquals(450, (float) $sale->amount);
        $this->assertTrue((bool) $sale->active);

        $inventory = Inventory::query()->where('product_id', $product->id)->first();
        $this->assertSame(10, (int) $inventory->quantity_available);
        $this->assertSame(4, (int) $inventory->reorder_level);
        $this->assertSame('opening_stock', InventoryTransaction::query()->where('inventory_id', $inventory->id)->value('transaction_type'));

        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->productPayload($category, ['sale_price' => 600]))
            ->assertSessionHasErrors('sale_price');
    }

    public function test_stock_update_keeps_held_units_and_is_logged(): void
    {
        $category = $this->category();
        $payload = $this->productPayload($category);
        $this->actingAs($this->admin)->post(route('admin.products.store'), $payload);
        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        $inventory = Inventory::query()->where('product_id', $product->id)->first();
        $inventory->update(['quantity_reserved' => 3, 'quantity_available' => 7]);

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), array_merge($payload, ['stock_quantity' => 2]))
            ->assertSessionHasErrors('stock_quantity');

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), array_merge($payload, ['stock_quantity' => 15, 'stock_reason' => 'New delivery']))
            ->assertRedirect(route('admin.products.index'));
        $inventory->refresh();
        $this->assertSame(15, (int) $inventory->quantity_on_hand);
        $this->assertSame(3, (int) $inventory->quantity_reserved);
        $this->assertSame(12, (int) $inventory->quantity_available);
        $log = InventoryTransaction::query()->where('inventory_id', $inventory->id)->latest('id')->first();
        $this->assertSame('restock', $log->transaction_type);
        $this->assertSame(5, (int) $log->quantity_change);
        $this->assertSame('New delivery', $log->reason);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $product))->assertOk()->assertSee('Stock history')->assertSee('New delivery');
        $this->actingAs($this->admin)->get(route('admin.products.index', ['stock' => 'in', 'sort' => 'stock']))->assertOk()->assertSee($product->name);
    }

    public function test_gallery_images_can_be_removed_and_the_main_image_changed(): void
    {
        $category = $this->category();
        $payload = $this->productPayload($category, ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]]);
        $this->actingAs($this->admin)->post(route('admin.products.store'), $payload);
        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        [$first, $second] = $product->images()->orderBy('sort_order')->get()->all();

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), array_merge($payload, [
            'images' => [], 'remove_images' => [$first->id], 'primary_image' => $second->id,
        ]))->assertRedirect();

        $this->assertNull($first->fresh());
        $this->assertFileDoesNotExist($this->imageRoot . '/' . $first->file_path);
        $this->assertTrue((bool) $second->fresh()->featured);
    }

    private function order(string $method, string $status, string $paymentStatus): Order
    {
        $customer = User::query()->forceCreate([
            'name' => 'Customer', 'email' => 'cust-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $profile = CustomerProfile::query()->forceCreate(['user_id' => $customer->id, 'customer_number' => 'C-' . Str::upper(Str::random(10)), 'profile_status' => 'complete']);

        $order = Order::query()->forceCreate([
            'order_id' => 'PN-TEST-' . Str::upper(Str::random(8)),
            'reference_id' => 'CHK-TEST-' . Str::upper(Str::random(8)),
            'customer_profile_id' => $profile->id,
            'currency_code' => 'INR', 'subtotal' => 500, 'discount_amount' => 0, 'tax_amount' => 0, 'shipping_amount' => 0, 'total_amount' => 500,
            'status' => $status, 'fulfillment_status' => $status, 'payment_status' => $paymentStatus, 'payment_method' => $method,
            'placed_at' => now(),
        ]);
        Payment::query()->forceCreate([
            'payment_id' => 'PAY-' . Str::upper(Str::random(12)), 'reference_id' => 'REF-' . Str::upper(Str::random(12)),
            'payable_type' => Order::class, 'payable_id' => $order->id, 'customer_profile_id' => $profile->id,
            'gateway_name' => $method, 'gateway_reference' => $order->order_id . '-1', 'currency_code' => 'INR',
            'amount' => 500, 'net_amount' => 500, 'status' => $paymentStatus === 'paid' ? 'paid' : 'pending', 'payment_context' => 'store_order',
        ]);

        return $order;
    }

    public function test_unpaid_online_orders_cannot_be_processed_and_cancelling_releases_held_stock(): void
    {
        $order = $this->order('cashfree', 'awaiting_payment', 'pending');
        $location = InventoryLocation::query()->firstOrCreate(['location_code' => 'STORE-MAIN'], ['name' => 'Main', 'location_type' => 'store', 'country' => 'India', 'active' => true]);
        $category = $this->category();
        $product = Product::query()->forceCreate(['product_category_id' => $category->id, 'product_code' => 'P-' . Str::random(8), 'sku' => 'S-' . Str::random(8), 'name' => 'Held Item', 'slug' => 'held-' . Str::lower(Str::random(6)), 'active' => true, 'sort_order' => 0]);
        $inventory = Inventory::query()->forceCreate(['product_id' => $product->id, 'inventory_location_id' => $location->id, 'quantity_on_hand' => 5, 'quantity_reserved' => 2, 'quantity_available' => 3, 'track_inventory' => true, 'active' => true]);
        InventoryReservation::query()->forceCreate(['inventory_id' => $inventory->id, 'reference_type' => Order::class, 'reference_id' => $order->id, 'quantity' => 2, 'status' => 'reserved', 'reserved_at' => now()]);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertOk()->assertSee('has not paid yet');
        $this->actingAs($this->admin)->post(route('admin.orders.status', $order), ['status' => 'processing', 'notes' => 'Pack it'])
            ->assertSessionHasErrors('status');
        $this->assertSame('awaiting_payment', $order->fresh()->status);

        $this->actingAs($this->admin)->post(route('admin.orders.status', $order), ['status' => 'cancelled', 'notes' => 'Customer asked to cancel'])
            ->assertRedirect(route('admin.orders.show', $order));
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('failed', $order->fresh()->payment_status);
        $inventory->refresh();
        $this->assertSame(0, (int) $inventory->quantity_reserved);
        $this->assertSame(5, (int) $inventory->quantity_available);
        $this->assertSame(5, (int) $inventory->quantity_on_hand);
    }

    public function test_cod_cash_can_be_marked_collected_once(): void
    {
        $order = $this->order('cod', 'pending', 'pending');

        $this->actingAs($this->admin)->get(route('admin.orders.index', ['payment_method' => 'cod', 'payment_status' => 'pending']))
            ->assertOk()->assertSee($order->order_id);
        $this->actingAs($this->admin)->post(route('admin.orders.mark-paid', $order))->assertRedirect();
        $this->actingAs($this->admin)->post(route('admin.orders.mark-paid', $order))->assertRedirect();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('paid', Payment::query()->where('payable_id', $order->id)->value('status'));
        $this->assertSame(1, $order->statusHistories()->count());

        $online = $this->order('cashfree', 'pending', 'paid');
        $this->actingAs($this->admin)->post(route('admin.orders.mark-paid', $online))->assertSessionHasErrors('payment');
    }

    public function test_razorpay_orders_show_their_payment_id_refunds_and_filter(): void
    {
        $order = $this->order('razorpay', 'cancelled', 'paid');
        $payment = Payment::query()->where('payable_id', $order->id)->sole();
        $payment->update(['gateway_reference' => 'order_RZ1', 'paid_at' => now(), 'metadata' => ['gateway_payment_id' => 'pay_RZ1', 'refunded_amount' => 200]]);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Online (Razorpay)')->assertSee('from the Razorpay dashboard')->assertSee('pay_RZ1')->assertSee('Refunded ₹200.00');
        $this->get(route('admin.orders.index', ['payment_method' => 'razorpay']))->assertOk()->assertSee($order->order_id);
        $this->get(route('admin.payments.index', ['gateway' => 'razorpay', 'search' => 'pay_RZ1']))->assertOk()->assertSee($order->order_id)->assertSee('pay_RZ1');

        $order->update(['payment_status' => 'refunded']);
        $payment->update(['status' => 'refunded', 'refunded_at' => now()]);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertDontSee('from the Razorpay dashboard')->assertDontSee('has not paid yet');

        // Cancelling an order that was already refunded keeps it marked as refunded.
        $order->update(['status' => 'pending', 'fulfillment_status' => 'pending']);
        $this->post(route('admin.orders.status', $order), ['status' => 'cancelled', 'notes' => 'Refunded'])->assertRedirect();
        $this->assertSame('refunded', $order->fresh()->payment_status);
    }
}
