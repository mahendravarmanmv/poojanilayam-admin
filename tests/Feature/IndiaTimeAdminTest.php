<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Donation;
use App\Models\DonationType;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Timestamps are stored in UTC and must be shown, filtered and typed in India time (UTC + 5:30).
 * 20:30 UTC on 22 December is 2:00 AM on 23 December in India, so both the time and the date differ.
 */
class IndiaTimeAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-22 20:30:00', 'UTC'));
        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = $this->user('Time Admin');
        $this->admin->roles()->attach($role->id);
        $this->actingAs($this->admin);
    }

    private function user(string $name): User
    {
        return User::query()->forceCreate([
            'name' => $name, 'email' => 'time-' . Str::lower(Str::random(10)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
    }

    private function donation(string $createdAtUtc): Donation
    {
        $code = 'T' . Str::upper(Str::random(6));
        $type = DonationType::query()->create(['type_code' => $code, 'name' => $code, 'slug' => Str::lower($code), 'description' => 'Test', 'status' => 'active', 'sort_order' => 1]);
        $donation = Donation::query()->create([
            'donation_type_id' => $type->id, 'donation_id' => 'DON-T-' . Str::upper(Str::random(10)), 'reference_id' => 'PND-T-' . Str::upper(Str::random(10)),
            'amount' => 11, 'currency_code' => 'INR', 'status' => 'successful', 'donor_name' => 'Ravi Test', 'donor_email' => 'ravi@example.test',
            'donor_mobile' => '9876543210', 'purpose' => $code, 'paid_at' => $createdAtUtc,
        ]);
        $donation->forceFill(['created_at' => $createdAtUtc])->save();

        return $donation;
    }

    public function test_donation_pages_show_india_time(): void
    {
        $donation = $this->donation('2026-12-23 08:53:15');

        $this->get(route('admin.donations.show', $donation))->assertOk()
            ->assertSee('23 Dec 2026, 02:23 PM')->assertDontSee('08:53 AM');
        $this->get(route('admin.donations.index', ['q' => $donation->donation_id]))->assertOk()->assertSee('23 Dec 2026, 02:23 PM');
    }

    public function test_dashboard_total_counts_paid_donations(): void
    {
        $before = $this->get(route('admin.dashboard'))->assertOk()->viewData('income');
        app()->forgetScopedInstances();
        // 19:00 UTC on the 22nd is already the 23rd in India, so this is money received today.
        $this->donation('2026-12-22 19:00:00');
        $this->donation('2026-12-22 19:05:00')->update(['status' => 'failed']);

        $after = $this->get(route('admin.dashboard'))->assertOk()->viewData('income');
        $this->assertEqualsWithDelta($before['parts']['donation']['amount'] + 11, $after['parts']['donation']['amount'], .001);
        $this->assertEqualsWithDelta($before['today'] + 11, $after['today'], .001);
    }

    public function test_donation_date_filter_uses_india_days(): void
    {
        $lastMinuteOf22 = $this->donation('2026-12-22 18:29:59');
        $firstMinuteOf23 = $this->donation('2026-12-22 18:30:00');
        $lastMinuteOf23 = $this->donation('2026-12-23 18:29:59');
        $firstMinuteOf24 = $this->donation('2026-12-23 18:30:00');

        $this->get(route('admin.donations.index', ['from' => '2026-12-23', 'to' => '2026-12-23']))->assertOk()
            ->assertSee($firstMinuteOf23->donation_id)->assertSee($lastMinuteOf23->donation_id)
            ->assertDontSee($lastMinuteOf22->donation_id)->assertDontSee($firstMinuteOf24->donation_id);
    }

    public function test_order_pages_show_india_time(): void
    {
        $profile = CustomerProfile::query()->forceCreate(['user_id' => $this->user('Customer')->id, 'customer_number' => 'C-' . Str::upper(Str::random(10)), 'profile_status' => 'complete']);
        $order = Order::query()->forceCreate([
            'order_id' => 'PN-TEST-' . Str::upper(Str::random(8)), 'reference_id' => 'CHK-TEST-' . Str::upper(Str::random(8)), 'customer_profile_id' => $profile->id,
            'currency_code' => 'INR', 'subtotal' => 500, 'discount_amount' => 0, 'tax_amount' => 0, 'shipping_amount' => 0, 'total_amount' => 500,
            'status' => 'awaiting_payment', 'fulfillment_status' => 'awaiting_payment', 'payment_status' => 'pending', 'payment_method' => 'payu',
            'placed_at' => now(), 'payment_due_at' => now()->addMinutes(30),
        ]);

        $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Placed 23 Dec 2026, 02:00 AM')->assertSee('until 23 Dec 2026, 02:30 AM');
        $this->get(route('admin.orders.index'))->assertOk()->assertSee('23 Dec 2026, 02:00 AM');
    }

    public function test_sale_times_are_typed_and_shown_in_india_time_but_stored_in_utc(): void
    {
        Currency::query()->updateOrCreate(['code' => 'INR'], ['name' => 'Indian Rupee', 'symbol' => '₹', 'decimal_places' => 2, 'is_active' => true]);
        $category = ProductCategory::query()->forceCreate(['category_code' => 'TC-' . Str::upper(Str::random(8)), 'name' => 'Test', 'slug' => 'test-' . Str::lower(Str::random(6)), 'sort_order' => 0, 'featured' => false, 'active' => true]);
        $sku = 'SKU-' . Str::upper(Str::random(8));
        $this->post(route('admin.products.store'), [
            'name' => 'Time Lamp', 'sku' => $sku, 'product_category_id' => $category->id, 'price' => 500, 'stock_quantity' => 1, 'active' => 1,
            'sale_price' => 450, 'sale_starts_at' => '2027-01-01T00:00', 'sale_ends_at' => '2027-01-31T23:59',
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('sku', $sku)->firstOrFail();
        $sale = $product->prices()->where('pricing_type', 'sale')->firstOrFail();
        $this->assertSame('2026-12-31 18:30:00', $sale->getRawOriginal('effective_from'));
        $this->assertSame('2027-01-31 18:29:00', $sale->getRawOriginal('effective_until'));

        $this->get(route('admin.products.edit', $product))->assertOk()
            ->assertSee('value="2027-01-01T00:00"', false)->assertSee('value="2027-01-31T23:59"', false);
    }

    public function test_horoscope_today_is_the_india_date(): void
    {
        $this->get(route('admin.horoscopes.index'))->assertOk()
            ->assertSee('value="2026-12-23"', false)
            ->assertSeeInOrder(['table-primary', '23 Dec 2026', 'Today', '24 Dec 2026']);
        $this->get(route('admin.horoscopes.edit', '2026-12-23'))->assertOk()->assertSee('Today');
        $this->get(route('admin.horoscopes.edit', '2026-12-22'))->assertOk()->assertDontSee('fw-semibold">Today', false);
    }
}
