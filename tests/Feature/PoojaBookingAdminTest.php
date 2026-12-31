<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Pooja;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pooja bookings made on the website open, search and update correctly in the admin panel,
 * and editing a pooja keeps its package IDs so in-progress bookings still match.
 */
class PoojaBookingAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $bookingId;

    private int $poojaId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Booking Admin', 'email' => 'booking-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        $currencyId = DB::table('currencies')->where('code', 'INR')->value('id')
            ?? DB::table('currencies')->insertGetId(['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'created_at' => now(), 'updated_at' => now()]);

        $customer = User::query()->forceCreate([
            'name' => 'Ravi Devotee', 'email' => 'ravi-' . Str::lower(Str::random(8)) . '@example.test',
            'mobile' => '98' . random_int(10000000, 99999999), 'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $profileId = DB::table('customer_profiles')->insertGetId([
            'user_id' => $customer->id, 'customer_number' => 'CUST-' . Str::upper(Str::random(8)), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $categoryId = DB::table('pooja_categories')->insertGetId([
            'category_code' => 'PB' . Str::upper(Str::random(6)), 'name' => 'Homams', 'slug' => 'homams-' . Str::lower(Str::random(5)),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->poojaId = DB::table('poojas')->insertGetId([
            'pooja_category_id' => $categoryId, 'pooja_code' => 'PJ-' . Str::upper(Str::random(8)), 'name' => 'Sync Test Homam',
            'slug' => 'sync-test-homam-' . Str::lower(Str::random(5)), 'duration_minutes' => 90, 'status' => 'active', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->bookingId = DB::table('bookings')->insertGetId([
            'customer_profile_id' => $profileId, 'pooja_id' => $this->poojaId, 'currency_id' => $currencyId,
            'booking_id' => 'PNB-TEST-' . Str::upper(Str::random(6)), 'reference_id' => (string) Str::uuid(),
            'booking_type' => 'temple_pooja', 'service_mode' => 'offline', 'status' => 'confirmed',
            'booking_date' => now()->addDays(3)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:30:00',
            'devotee_name' => 'Ravi Devotee', 'devotee_phone' => '9876501234',
            'pooja_amount' => 3501, 'discount_amount' => 500, 'extras_amount' => 1100, 'tax_amount' => 738, 'total_amount' => 4839,
            'package_name' => 'Premium', 'package_includes_samagri' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('booking_sankalpams')->insert([
            'booking_id' => $this->bookingId, 'gotram' => 'Kasyapa', 'purpose_type' => 'health', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('booking_extras')->insert([
            'booking_id' => $this->bookingId, 'name' => 'Annadanam', 'code' => 'ANNA', 'quantity' => 1, 'unit_price' => 1100, 'total_price' => 1100,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('booking_payments')->insert([
            'booking_id' => $this->bookingId, 'gateway' => 'cashfree', 'gateway_order_id' => 'POOJA_TEST_1', 'amount' => 4839,
            'currency' => 'INR', 'payment_status' => 'paid', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_booking_detail_page_shows_the_website_booking(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.bookings.show', $this->bookingId))
            ->assertOk()
            ->assertSee('Sync Test Homam')
            ->assertSee('Premium')
            ->assertSee('Kasyapa')
            ->assertSee('Annadanam')
            ->assertSee('₹4,839.00')
            ->assertSee('POOJA_TEST_1');

        // The dashboard shows the same booking with its devotee and pooja.
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Ravi Devotee')
            ->assertViewHas('week', fn (array $week) => $week['visits']->contains(fn ($visit) => $visit->part === 'pooja' && $visit->id === $this->bookingId && $visit->title === 'Sync Test Homam' && $visit->customer === 'Ravi Devotee'));
    }

    public function test_bookings_can_be_searched_by_devotee_mobile(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.bookings.index', ['search' => '9876501234', 'status' => 'confirmed', 'type' => 'online']))
            ->assertOk()
            ->assertSee('Sync Test Homam')
            ->assertSee('Ravi Devotee');
    }

    /** One more booking like the test booking, changed as given. */
    private function another(array $changes): int
    {
        $row = array_diff_key((array) DB::table('bookings')->find($this->bookingId), ['id' => 1]);

        return DB::table('bookings')->insertGetId($changes + ['booking_id' => 'PNB-HOW-' . Str::upper(Str::random(8)), 'reference_id' => (string) Str::uuid(), 'devotee_name' => 'Zqhow Devotee'] + $row);
    }

    public function test_the_how_label_and_filter_agree_for_every_kind_of_booking(): void
    {
        $templeId = DB::table('temples')->insertGetId(['temple_code' => 'HT-' . Str::random(8), 'name' => 'How Temple', 'slug' => 'how-' . Str::lower(Str::random(8)), 'created_at' => now(), 'updated_at' => now()]);
        $templePooja = DB::table('temple_poojas')->insertGetId(['temple_id' => $templeId, 'pooja_id' => $this->poojaId, 'temple_pooja_code' => 'HTP-' . Str::random(8), 'created_at' => now(), 'updated_at' => now()]);

        // [saved values, label, filter]
        $kinds = [
            [['service_mode' => 'offline'], 'Online', 'online'], // booked directly
            [['service_mode' => 'home'], "At the devotee's home", 'offline'],
            [['service_mode' => 'offline', 'temple_pooja_id' => $templePooja], 'At the temple', 'offline'],
            [['service_mode' => 'offline', 'temple_pooja_id' => $templePooja, 'pooja_id' => null], 'At the temple', 'offline'],
            [['service_mode' => 'temple', 'temple_pooja_id' => $templePooja, 'pooja_id' => null], 'At the temple', 'offline'],
            [['service_mode' => 'hybrid', 'temple_pooja_id' => $templePooja, 'pooja_id' => null], 'Temple or online', 'offline'],
            [['service_mode' => 'online', 'temple_pooja_id' => $templePooja, 'pooja_id' => null], 'Online', 'online'],
        ];
        $expected = ['online' => [], 'offline' => []];
        $this->actingAs($this->admin);

        foreach ($kinds as [$changes, $label, $filter]) {
            $id = $this->another($changes);
            $expected[$filter][] = $id;
            $this->assertSame($label, Booking::query()->findOrFail($id)->serviceModeLabel());
            $this->get(route('admin.bookings.show', $id))->assertOk()->assertSee($label)->assertDontSee('In person');
            $this->assertSame($changes['service_mode'], DB::table('bookings')->where('id', $id)->value('service_mode'));
        }

        foreach ($expected as $how => $ids) {
            $listed = $this->get(route('admin.bookings.index', ['search' => 'Zqhow', 'type' => $how]))->assertOk()
                ->assertSee('value="' . $how . '" selected', false)->viewData('bookings');
            $this->assertEqualsCanonicalizing($ids, $listed->pluck('id')->all(), $how);
        }

        $all = $this->get(route('admin.bookings.index', ['search' => 'Zqhow']))->assertOk()->assertSee('At the temple')->viewData('bookings');
        $this->assertCount(count($kinds), $all);
    }

    public function test_the_how_filter_keeps_the_other_filters_and_adds_no_query_per_booking(): void
    {
        $this->actingAs($this->admin);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('admin.bookings.index', ['search' => 'Zqhow', 'status' => 'confirmed', 'type' => 'online']))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->another([]);
        $count();
        $one = $count();
        $this->another([]);
        $this->another([]);
        $this->another(['status' => 'cancelled']);

        $this->assertSame($one, $count());
        $this->assertCount(3, $this->get(route('admin.bookings.index', ['search' => 'Zqhow', 'status' => 'confirmed', 'type' => 'online']))->viewData('bookings'));
        $this->get(route('admin.bookings.index', ['search' => 'Zqhow', 'type' => 'offline']))->assertSee('No bookings found');
    }

    public function test_assigning_a_pujari_and_cancelling_records_history(): void
    {
        $pujariUser = User::query()->forceCreate([
            'name' => 'Pandit Test', 'email' => 'pandit-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $pujariId = DB::table('pujari_profiles')->insertGetId([
            'user_id' => $pujariUser->id, 'pujari_number' => 'PJR-' . Str::upper(Str::random(6)), 'display_name' => 'Pandit Test',
            'verification_status' => 'approved', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.assign', $this->bookingId), ['pujari_id' => $pujariId, 'notes' => 'Bring kalasham'])
            ->assertRedirect(route('admin.bookings.show', $this->bookingId));

        $this->assertSame('assigned', DB::table('bookings')->where('id', $this->bookingId)->value('status'));
        $this->assertSame($pujariId, (int) DB::table('booking_assignments')->where('booking_id', $this->bookingId)->value('pujari_profile_id'));

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.status', $this->bookingId), ['status' => 'cancelled', 'reason' => 'Customer called to cancel'])
            ->assertRedirect();

        $booking = DB::table('bookings')->where('id', $this->bookingId)->first();
        $this->assertSame('cancelled', $booking->status);
        $this->assertNotNull($booking->cancelled_at);
        $this->assertSame(2, DB::table('booking_status_histories')->where('booking_id', $this->bookingId)->count());
    }

    private function slot(int $capacity, int $booked): int
    {
        $scheduleId = DB::table('temple_pooja_schedules')->insertGetId([
            'pooja_id' => $this->poojaId, 'schedule_type' => 'specific', 'schedule_date' => now()->addDays(3)->toDateString(),
            'start_time' => '09:00:00', 'end_time' => '10:30:00', 'slot_duration_minutes' => 90, 'capacity' => $capacity,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $slotId = DB::table('booking_slots')->insertGetId([
            'temple_pooja_schedule_id' => $scheduleId, 'slot_date' => now()->addDays(3)->toDateString(), 'start_time' => '09:00:00',
            'end_time' => '10:30:00', 'capacity' => $capacity, 'booked_count' => $booked, 'status' => 'available', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('bookings')->where('id', $this->bookingId)->update(['booking_slot_id' => $slotId]);

        return $slotId;
    }

    private function changeStatus(string $status)
    {
        return $this->actingAs($this->admin)->post(route('admin.bookings.status', $this->bookingId), ['status' => $status, 'reason' => 'Asked by phone']);
    }

    public function test_status_changes_keep_the_slot_places_right(): void
    {
        $slotId = $this->slot(1, 1);
        $booked = fn () => (int) DB::table('booking_slots')->where('id', $slotId)->value('booked_count');

        $this->changeStatus('in_progress')->assertSessionHasNoErrors();
        $this->assertSame(1, $booked());

        $this->changeStatus('cancelled')->assertSessionHasNoErrors();
        $this->assertSame(0, $booked());

        $this->changeStatus('confirmed')->assertSessionHasNoErrors();
        $this->assertSame(1, $booked());
        $this->assertNull(DB::table('bookings')->where('id', $this->bookingId)->value('cancelled_at'));

        // Someone else took the place meanwhile: confirming still works, with a clear note.
        $this->changeStatus('cancelled');
        DB::table('booking_slots')->where('id', $slotId)->update(['booked_count' => 1]);
        $this->changeStatus('confirmed')->assertSessionHas('success', fn ($message) => str_contains($message, 'already full'));
        $this->assertSame(2, $booked());
    }

    public function test_confirming_an_unpaid_booking_takes_a_place_and_ends_the_hold(): void
    {
        $slotId = $this->slot(2, 0);
        DB::table('bookings')->where('id', $this->bookingId)->update(['status' => 'pending_payment']);
        $lockId = DB::table('booking_slot_locks')->insertGetId([
            'booking_slot_id' => $slotId, 'booking_id' => $this->bookingId, 'lock_token' => (string) Str::uuid(),
            'locked_at' => now(), 'expires_at' => now()->addMinutes(20), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->changeStatus('completed')->assertSessionHasErrors('status');
        $this->changeStatus('confirmed')->assertSessionHasNoErrors();

        $this->assertSame(1, (int) DB::table('booking_slots')->where('id', $slotId)->value('booked_count'));
        $this->assertNotNull(DB::table('booking_slot_locks')->where('id', $lockId)->value('released_at'));
    }

    public function test_only_approved_priests_are_offered_and_only_for_confirmed_bookings(): void
    {
        $make = function (string $name, string $status): int {
            $user = User::query()->forceCreate([
                'name' => $name, 'email' => Str::lower(Str::random(10)) . '@example.test', 'password' => bcrypt(Str::random(20)), 'status' => 'active',
            ]);

            return DB::table('pujari_profiles')->insertGetId([
                'user_id' => $user->id, 'pujari_number' => 'PJR-' . Str::upper(Str::random(6)), 'display_name' => $name,
                'verification_status' => $status, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $approved = $make('Approved Pandit', 'approved');
        $pending = $make('Waiting Pandit', 'pending');

        $this->actingAs($this->admin)->get(route('admin.bookings.show', $this->bookingId))
            ->assertOk()->assertSee('Approved Pandit')->assertDontSee('Waiting Pandit');

        $this->post(route('admin.bookings.assign', $this->bookingId), ['pujari_id' => $pending])->assertSessionHasErrors('pujari_id');

        DB::table('bookings')->where('id', $this->bookingId)->update(['status' => 'pending_payment']);
        $this->post(route('admin.bookings.assign', $this->bookingId), ['pujari_id' => $approved])->assertSessionHasErrors('pujari_id');

        // The private note never reaches the history the devotee reads.
        DB::table('bookings')->where('id', $this->bookingId)->update(['status' => 'confirmed']);
        $this->post(route('admin.bookings.assign', $this->bookingId), ['pujari_id' => $approved, 'notes' => 'Private note'])->assertSessionHasNoErrors();
        $this->assertSame('Priest assigned: Approved Pandit.', DB::table('booking_status_histories')->where('booking_id', $this->bookingId)->latest('id')->value('remarks'));
    }

    public function test_bookings_list_shows_amount_and_finds_by_pooja_even_after_it_is_removed(): void
    {
        Pooja::query()->findOrFail($this->poojaId)->delete();

        $this->actingAs($this->admin)->get(route('admin.bookings.index', ['search' => '9876501234']))
            ->assertOk()->assertSee('Sync Test Homam')->assertSee('₹4,839.00')->assertSee('09:00 AM')->assertSee('Payment failed');

        $this->get(route('admin.bookings.index', ['search' => 'Sync Test Homam']))->assertOk()->assertSee('Ravi Devotee');
    }

    public function test_editing_a_pooja_keeps_package_ids(): void
    {
        $pooja = Pooja::query()->findOrFail($this->poojaId);
        $payload = fn (int $premiumPrice) => [
            'name' => $pooja->name, 'pooja_category_id' => $pooja->pooja_category_id, 'status' => 'active',
            'pricings' => [
                ['title' => 'Standard', 'price' => 1801, 'special_price' => 1601],
                ['title' => 'Premium', 'price' => $premiumPrice, 'includes_samagri' => 1],
            ],
        ];

        $this->actingAs($this->admin)->put(route('admin.poojas.update', $pooja), $payload(3501))->assertRedirect();
        $before = DB::table('pooja_pricing')->where('pooja_id', $pooja->id)->orderBy('id')->pluck('id', 'pricing_type')->all();

        $this->actingAs($this->admin)->put(route('admin.poojas.update', $pooja), $payload(3601))->assertRedirect();
        $after = DB::table('pooja_pricing')->where('pooja_id', $pooja->id)->orderBy('id')->pluck('id', 'pricing_type')->all();

        $this->assertSame($before, $after);
        $this->assertEquals(3601, DB::table('pooja_pricing')->where('id', $after['premium'])->value('amount'));
    }

    public function test_new_pooja_slug_is_only_suffixed_when_the_exact_slug_is_taken(): void
    {
        $base = 'Unique Puja ' . Str::lower(Str::random(5));
        $categoryId = Pooja::query()->findOrFail($this->poojaId)->pooja_category_id;
        $make = fn (string $name) => $this->actingAs($this->admin)->post(route('admin.poojas.store'), [
            'name' => $name, 'pooja_category_id' => $categoryId, 'status' => 'active',
            'pricings' => [['title' => 'Standard', 'price' => 501]],
        ])->assertRedirect();

        $make($base . ' Special');
        $make($base);
        $make($base);

        $slug = Str::slug($base);
        $this->assertTrue(Pooja::query()->where('slug', $slug)->exists());
        $this->assertTrue(Pooja::query()->where('slug', $slug . '-1')->exists());
    }
}
