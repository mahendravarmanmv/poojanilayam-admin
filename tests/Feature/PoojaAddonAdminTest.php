<?php

namespace Tests\Feature;

use App\Models\PoojaExtra;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pooja add-ons saved in admin land in pooja_extras / pooja_extra_options the way the website booking page reads them.
 */
class PoojaAddonAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $poojaId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Addon Admin', 'email' => 'addon-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        if (! DB::table('currencies')->where('code', 'INR')->exists()) {
            DB::table('currencies')->insert(['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'created_at' => now(), 'updated_at' => now()]);
        }

        $categoryId = DB::table('pooja_categories')->insertGetId([
            'category_code' => 'PX' . Str::upper(Str::random(6)), 'name' => 'Homams', 'slug' => 'homams-' . Str::lower(Str::random(5)),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->poojaId = DB::table('poojas')->insertGetId([
            'pooja_category_id' => $categoryId, 'pooja_code' => 'PJ-' . Str::upper(Str::random(8)), 'name' => 'Addon Test Homam',
            'slug' => 'addon-test-homam-' . Str::lower(Str::random(5)), 'duration_minutes' => 60, 'status' => 'active', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function create(): PoojaExtra
    {
        $this->actingAs($this->admin)->post(route('admin.pooja-addons.store'), [
            'pooja_id' => $this->poojaId, 'name' => 'Offerings', 'sort_order' => 1, 'is_active' => 1,
            'options' => [
                ['name' => 'Annadanam', 'description' => 'Food for 10 devotees', 'price' => '1100', 'is_active' => 1],
                ['name' => '', 'price' => ''], // empty row is ignored
                ['name' => 'Prasadam delivery', 'price' => '251.50', 'is_active' => 1],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return PoojaExtra::query()->where('pooja_id', $this->poojaId)->with('options')->firstOrFail();
    }

    public function test_admin_creates_add_ons_with_items(): void
    {
        $addon = $this->create();

        $this->assertTrue($addon->is_active);
        $this->assertSame('multiple', $addon->selection_type);
        $this->assertSame('OFFERINGS', $addon->code);
        $this->assertSame(['Annadanam', 'Prasadam delivery'], $addon->options->sortBy('sort_order')->pluck('name')->all());
        $this->assertEquals(251.50, $addon->options->firstWhere('name', 'Prasadam delivery')->price);
        $this->assertNotNull($addon->options->first()->currency_id);

        $this->actingAs($this->admin)->get(route('admin.pooja-addons.index', ['pooja_id' => $this->poojaId]))
            ->assertOk()->assertSee('Addon Test Homam')->assertSee('Annadanam')->assertSee('₹1,100.00');
        $this->actingAs($this->admin)->get(route('admin.pooja-addons.edit', $addon))
            ->assertOk()->assertSee('value="Prasadam delivery"', false);
    }

    public function test_update_keeps_item_ids_and_hides_items_already_booked(): void
    {
        $addon = $this->create();
        [$anna, $prasadam] = [$addon->options->firstWhere('name', 'Annadanam'), $addon->options->firstWhere('name', 'Prasadam delivery')];

        // Prasadam delivery has been booked once, so removing it must only hide it.
        DB::table('booking_extras')->insert([
            'booking_id' => $this->fakeBookingId(), 'pooja_extra_id' => $addon->id, 'pooja_extra_option_id' => $prasadam->id,
            'name' => 'Prasadam delivery', 'code' => $prasadam->code, 'quantity' => 1, 'unit_price' => 251.5, 'total_price' => 251.5,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin)->put(route('admin.pooja-addons.update', $addon), [
            'pooja_id' => $this->poojaId, 'name' => 'Sevas', 'is_active' => 1,
            'options' => [
                ['id' => $anna->id, 'name' => 'Annadanam for 20', 'price' => '2100', 'is_active' => 1],
                ['name' => 'Rudrabhishekam', 'price' => '501', 'is_active' => 1],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('Sevas', $addon->fresh()->name);
        $this->assertEquals(2100, DB::table('pooja_extra_options')->where('id', $anna->id)->value('price'));
        $this->assertSame(0, (int) DB::table('pooja_extra_options')->where('id', $prasadam->id)->value('is_active'));
        $this->assertTrue(DB::table('pooja_extra_options')->where('pooja_extra_id', $addon->id)->where('name', 'Rudrabhishekam')->exists());
    }

    public function test_validation_needs_a_named_priced_item(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pooja-addons.store'), [
            'pooja_id' => $this->poojaId, 'name' => 'Offerings', 'options' => [['name' => 'Annadanam', 'price' => '']],
        ])->assertSessionHasErrors('options.0.price');

        $this->actingAs($this->admin)->post(route('admin.pooja-addons.store'), [
            'pooja_id' => $this->poojaId, 'name' => 'Offerings', 'options' => [['name' => '', 'price' => '']],
        ])->assertSessionHasErrors('options');
    }

    public function test_toggle_and_delete(): void
    {
        $addon = $this->create();

        $this->actingAs($this->admin)->patch(route('admin.pooja-addons.toggle-status', $addon))->assertRedirect();
        $this->assertFalse($addon->fresh()->is_active);

        $this->actingAs($this->admin)->delete(route('admin.pooja-addons.destroy', $addon))->assertRedirect(route('admin.pooja-addons.index'));
        $this->assertFalse(DB::table('pooja_extras')->where('id', $addon->id)->exists());
        $this->assertFalse(DB::table('pooja_extra_options')->where('pooja_extra_id', $addon->id)->exists());
    }

    private function fakeBookingId(): int
    {
        $user = User::query()->forceCreate([
            'name' => 'Devotee', 'email' => 'devotee-' . Str::lower(Str::random(8)) . '@example.test', 'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $profileId = DB::table('customer_profiles')->insertGetId([
            'user_id' => $user->id, 'customer_number' => 'CUST-' . Str::upper(Str::random(8)), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('bookings')->insertGetId([
            'customer_profile_id' => $profileId, 'pooja_id' => $this->poojaId, 'currency_id' => DB::table('currencies')->where('code', 'INR')->value('id'),
            'booking_id' => 'PNB-ADDON-' . Str::upper(Str::random(6)), 'reference_id' => (string) Str::uuid(), 'status' => 'confirmed',
            'booking_date' => now()->addDay()->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:00:00',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
