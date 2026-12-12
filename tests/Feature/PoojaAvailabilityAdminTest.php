<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pooja Availability saved in admin creates exactly the IST slots the website reads.
 */
class PoojaAvailabilityAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $poojaId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Availability Admin', 'email' => 'avail-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        $categoryId = DB::table('pooja_categories')->insertGetId([
            'category_code' => 'PV' . Str::upper(Str::random(6)), 'name' => 'Poojas', 'slug' => 'poojas-' . Str::lower(Str::random(5)),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->poojaId = DB::table('poojas')->insertGetId([
            'pooja_category_id' => $categoryId, 'pooja_code' => 'PJ-' . Str::upper(Str::random(8)), 'name' => 'Availability Pooja',
            'slug' => 'availability-pooja-' . Str::lower(Str::random(5)), 'duration_minutes' => 60, 'status' => 'active', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dates_follow_india_time_just_after_midnight_ist(): void
    {
        // 00:30 IST on 16 Dec is still 15 Dec in UTC (the app timezone).
        Carbon::setTestNow(Carbon::parse('2026-12-16 00:30', 'Asia/Kolkata'));

        $this->actingAs($this->admin)->post(route('admin.pooja-availability.store'), [
            'pooja_id' => $this->poojaId, 'schedule_type' => 'specific_date', 'schedule_date' => '2026-12-16',
            'start_time' => '10:00', 'end_time' => '12:00', 'slot_duration_minutes' => 60, 'capacity' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.pooja-availability.index'));

        // Yesterday in India is a past date even though it is still "today" in UTC.
        $this->actingAs($this->admin)->post(route('admin.pooja-availability.store'), [
            'pooja_id' => $this->poojaId, 'schedule_type' => 'specific_date', 'schedule_date' => '2026-12-15',
            'start_time' => '14:00', 'end_time' => '15:00', 'slot_duration_minutes' => 60, 'capacity' => 2,
        ])->assertSessionHasErrors('schedule_date');

        $slots = DB::table('booking_slots as bs')
            ->join('temple_pooja_schedules as s', 's.id', '=', 'bs.temple_pooja_schedule_id')
            ->where('s.pooja_id', $this->poojaId)
            ->orderBy('bs.start_time')
            ->get(['bs.slot_date', 'bs.start_time', 'bs.capacity']);

        $this->assertSame(['10:00:00', '11:00:00'], $slots->pluck('start_time')->all());
        $this->assertSame('2026-12-16', Carbon::parse($slots->first()->slot_date)->toDateString());
    }

    public function test_overlapping_availability_is_rejected(): void
    {
        $payload = [
            'pooja_id' => $this->poojaId, 'schedule_type' => 'specific_date', 'schedule_date' => now('Asia/Kolkata')->addDays(3)->toDateString(),
            'start_time' => '10:00', 'end_time' => '12:00', 'slot_duration_minutes' => 60, 'capacity' => 2,
        ];

        $this->actingAs($this->admin)->post(route('admin.pooja-availability.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.pooja-availability.store'), ['start_time' => '11:00', 'end_time' => '13:00'] + $payload)
            ->assertSessionHasErrors('schedule_date');
    }
}
