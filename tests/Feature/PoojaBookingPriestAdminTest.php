<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The website assigns priests to paid poojas (or keeps the one the devotee asked for); the team can change them. */
class PoojaBookingPriestAdminTest extends TestCase
{
    use DatabaseTransactions;

    private int $poojaId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $admin = $this->user('Priest Admin');
        $admin->roles()->attach($role->id);
        $this->actingAs($admin);
        $this->poojaId = DB::table('poojas')->insertGetId([
            'pooja_code' => 'PA' . Str::upper(Str::random(8)), 'name' => 'Diary Homam', 'slug' => 'diary-' . Str::lower(Str::random(8)),
            'status' => 'active', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $name): User
    {
        return User::query()->forceCreate(['name' => $name, 'email' => Str::lower(Str::random(12)) . '@example.test', 'password' => bcrypt('x'), 'status' => 'active']);
    }

    private function priest(string $name): int
    {
        return DB::table('pujari_profiles')->insertGetId([
            'user_id' => $this->user($name)->id, 'pujari_number' => 'PJR-' . Str::upper(Str::random(8)), 'display_name' => $name, 'experience_years' => 7,
            'verification_status' => 'approved', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function booking(string $status, string $from = '09:00:00', string $to = '10:30:00', ?int $priestId = null, string $assignment = 'assigned'): int
    {
        $profileId = DB::table('customer_profiles')->insertGetId(['user_id' => $this->user('Devotee')->id, 'customer_number' => 'C-' . Str::random(10), 'created_at' => now(), 'updated_at' => now()]);
        $currencyId = DB::table('currencies')->where('code', 'INR')->value('id')
            ?? DB::table('currencies')->insertGetId(['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('bookings')->insertGetId([
            'customer_profile_id' => $profileId, 'pooja_id' => $this->poojaId, 'currency_id' => $currencyId, 'booking_id' => 'PNB-D-' . Str::upper(Str::random(8)),
            'reference_id' => (string) Str::uuid(), 'status' => $status, 'booking_date' => now('Asia/Kolkata')->addDays(3)->toDateString(), 'start_time' => $from, 'end_time' => $to,
            'devotee_name' => 'Diary Devotee', 'total_amount' => 1000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($priestId) {
            DB::table('booking_assignments')->insert(['booking_id' => $id, 'pujari_profile_id' => $priestId, 'status' => $assignment, 'is_primary' => true,
                'assigned_at' => $assignment === 'assigned' ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_a_priest_the_devotee_asked_for_is_not_shown_as_assigned(): void
    {
        $priest = $this->priest('Asked Pandit');
        $booking = $this->booking('confirmed', priestId: $priest, assignment: 'requested');

        $this->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('The devotee asked for')->assertSee('Asked Pandit')->assertDontSee('Assigned by the website')->assertDontSee('Change priest')
            ->assertViewHas('statuses', fn (array $statuses) => ! in_array('assigned', $statuses, true));
        $this->get(route('admin.bookings.index', ['search' => 'Diary Homam']))->assertOk()->assertSee('No priest yet')->assertSee('Asked for Asked Pandit');
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('week', fn (array $week) => $week['visits']->contains(fn ($visit) => $visit->id === $booking && $visit->part === 'pooja' && $visit->priest === null));

        $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $priest])->assertSessionHas('success', fn ($text) => str_starts_with($text, 'Priest assigned successfully. Emailed: '));
        $row = DB::table('booking_assignments')->where('booking_id', $booking)->sole();
        $this->assertSame('assigned', $row->status);
        $this->assertSame('assigned', DB::table('bookings')->where('id', $booking)->value('status'));
    }

    public function test_the_team_can_change_a_priest_the_website_assigned(): void
    {
        $auto = $this->priest('Auto Pandit');
        $other = $this->priest('Other Pandit');
        $booking = $this->booking('assigned', priestId: $auto);

        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Assigned by the website')->assertSee('Change priest');
        $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $other])->assertSessionHas('success', fn ($text) => str_starts_with($text, 'Priest assigned successfully. Emailed: '));
        $this->assertSame($other, (int) DB::table('booking_assignments')->where('booking_id', $booking)->sole()->pujari_profile_id);
        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertDontSee('Assigned by the website');
    }

    public function test_a_priest_is_busy_for_the_whole_pooja_when_its_slots_are_shorter(): void
    {
        DB::table('poojas')->where('id', $this->poojaId)->update(['duration_minutes' => 90]);
        $before = $this->priest('Before Pandit');
        $after = $this->priest('After Pandit');
        $free = $this->priest('Later Pandit');
        $this->booking('assigned', '08:00:00', '09:00:00', $before);
        $this->booking('assigned', '10:00:00', '11:00:00', $after);
        $this->booking('assigned', '10:30:00', '11:30:00', $free);

        $this->get(route('admin.bookings.show', $this->booking('confirmed', '09:00:00', '10:00:00')))->assertOk()
            ->assertSee('Before Pandit (7 years, already booked at this time)')->assertSee('After Pandit (7 years, already booked at this time)')
            ->assertSee('Later Pandit (7 years)');
    }

    public function test_priests_ticked_for_the_pooja_come_first(): void
    {
        $this->priest('Aaa Other Pandit');
        $performer = $this->priest('Zzz Performing Pandit');
        $booking = $this->booking('confirmed');
        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('label="Approved priests"', false)->assertDontSee('Perform this pooja');

        DB::table('pooja_priests')->insert(['pooja_id' => $this->poojaId, 'pujari_profile_id' => $performer]);
        $this->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSeeInOrder(['label="Perform this pooja"', 'Zzz Performing Pandit', 'label="Other priests"', 'Aaa Other Pandit'], false);
    }

    public function test_priests_with_another_booking_at_that_time_are_marked(): void
    {
        $busy = $this->priest('Busy Pandit');
        $free = $this->priest('Free Pandit');
        $this->booking('assigned', '10:00:00', '11:30:00', $busy);
        $this->booking('assigned', '10:30:00', '12:00:00', $free);
        $this->booking('cancelled', '09:00:00', '10:30:00', $free);
        $booking = $this->booking('confirmed');

        $this->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('Busy Pandit (7 years, already booked at this time)')->assertSee('Free Pandit (7 years)');

        // The team decides: allowed, with a clear note.
        $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $busy])
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'already has another booking at this time'));
    }
}
