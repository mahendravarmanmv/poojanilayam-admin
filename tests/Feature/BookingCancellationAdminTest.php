<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Bookings customers cancel from their website account show in the admin
 * panel with the refund due, and the admin can record that it was paid.
 */
class BookingCancellationAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $customer;

    private int $priestBookingId;

    private int $cancellationId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Refund Admin', 'email' => 'refund-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        $this->customer = User::query()->forceCreate([
            'name' => 'Sita Devotee', 'email' => 'sita-' . Str::lower(Str::random(8)) . '@example.test',
            'mobile' => '98' . random_int(10000000, 99999999), 'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);

        $service = DB::table('pujari_services')->first();
        if (! $service) {
            $this->markTestSkipped('Needs a priest service in the test database.');
        }

        $this->priestBookingId = DB::table('priest_bookings')->insertGetId([
            'booking_number' => 'PRB-CX-' . Str::upper(Str::random(8)),
            'pujari_profile_id' => $service->pujari_profile_id, 'pujari_service_id' => $service->id,
            'booking_date' => now()->addDays(5)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'duration_minutes' => 60,
            'first_name' => 'Sita', 'last_name' => 'Devotee', 'email' => $this->customer->email, 'mobile' => '9876543210',
            'address' => '1 Temple Street', 'city' => 'Hyderabad', 'state' => 'Telangana', 'pincode' => '500001',
            'service_name' => 'Griha Pravesam', 'service_amount' => 2000, 'tax_amount' => 0, 'total_amount' => 2000,
            'booking_status' => 'cancelled', 'payment_status' => 'paid', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->cancellationId = DB::table('customer_booking_cancellations')->insertGetId([
            'booking_type' => 'priest', 'booking_id' => $this->priestBookingId,
            'booking_reference' => DB::table('priest_bookings')->where('id', $this->priestBookingId)->value('booking_number'),
            'user_id' => $this->customer->id, 'previous_status' => 'confirmed', 'reason' => 'Family emergency',
            'service_starts_at' => now()->addDays(5), 'hours_before' => 120, 'policy_rule' => 'in_person_72h',
            'refund_percent' => 100, 'paid_amount' => 2000, 'refund_amount' => 2000, 'refund_status' => 'pending',
            'cancelled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_cancellations_list_and_booking_page_show_the_refund_due(): void
    {
        $this->actingAs($this->admin)->get(route('admin.cancellations.index'))
            ->assertOk()
            ->assertSee('Cancellations &amp; Refunds', false)
            ->assertSee('Sita Devotee')
            ->assertSee('2,000.00')
            ->assertSee('Refund pending');

        $this->get(route('admin.priest-bookings.show', $this->priestBookingId))
            ->assertOk()
            ->assertSee('Cancelled by the customer')
            ->assertSee('Family emergency')
            ->assertSee('Mark refund paid');
    }

    public function test_admin_marks_the_refund_paid_and_the_customer_is_notified(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.priest-bookings.show', $this->priestBookingId))
            ->patch(route('admin.cancellations.refunded', $this->cancellationId), ['refund_reference' => ''])
            ->assertSessionHasErrors('refund_reference');

        $this->patch(route('admin.cancellations.refunded', $this->cancellationId), ['refund_reference' => 'CF-RFND-123', 'admin_remarks' => 'Paid via Cashfree'])
            ->assertRedirect(route('admin.priest-bookings.show', $this->priestBookingId))
            ->assertSessionHas('success');

        $row = DB::table('customer_booking_cancellations')->where('id', $this->cancellationId)->first();
        $this->assertSame('processed', $row->refund_status);
        $this->assertSame('CF-RFND-123', $row->refund_reference);
        $this->assertSame($this->admin->id, (int) $row->processed_by_user_id);
        $this->assertTrue(DB::table('notifications')->where('user_id', $this->customer->id)->where('event_type', 'booking.refund_processed')->exists());

        // Paying it twice is refused.
        $this->patch(route('admin.cancellations.refunded', $this->cancellationId), ['refund_reference' => 'AGAIN'])
            ->assertSessionHas('error');
    }

    public function test_new_and_older_bookings_show_their_own_refund_rule(): void
    {
        $older = DB::table('priest_bookings')->where('id', $this->priestBookingId)->first();
        // The same booking, cancelled 45.9 hours before: older rule, then the online rule.
        foreach ([[null, 'in_person_72h', 50, 42.5, 'older rule, kept for this booking'], ['online', 'digital_24h', 100, 85, '100% more than 24 hours before the start']] as [$mode, $rule, $percent, $refund, $words]) {
            $id = DB::table('priest_bookings')->insertGetId(['id' => null, 'service_mode' => $mode, 'booking_status' => 'confirmed', 'total_amount' => 85, 'booking_number' => 'PRB-R-' . Str::upper(Str::random(8))] + (array) $older);
            $this->actingAs($this->admin)->get(route('admin.priest-bookings.show', $id))->assertOk()->assertSee($words)->assertSee('Nothing is refunded automatically');

            // Cancelled by the team: no refund is worked out, recorded or sent by itself, and the booking keeps its rule.
            $this->patch(route('admin.priest-bookings.status', $id), ['booking_status' => 'cancelled'])->assertSessionHasNoErrors();
            $this->assertFalse(DB::table('customer_booking_cancellations')->where('booking_type', 'priest')->where('booking_id', $id)->exists());
            $this->assertSame([$mode, 'cancelled', 'paid'], array_values((array) DB::table('priest_bookings')->where('id', $id)->first(['service_mode', 'booking_status', 'payment_status'])));

            // Cancelled by the customer: the list and the booking show the saved amount.
            DB::table('customer_booking_cancellations')->insert(['booking_type' => 'priest', 'booking_id' => $id, 'booking_reference' => 'PRB-R-' . $percent, 'user_id' => $this->customer->id,
                'hours_before' => 45.9, 'policy_rule' => $rule, 'refund_percent' => $percent, 'paid_amount' => 85, 'refund_amount' => $refund, 'refund_status' => 'pending',
                'service_starts_at' => now()->addHours(46), 'cancelled_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $this->get(route('admin.cancellations.index', ['search' => 'PRB-R-' . $percent]))->assertOk()->assertSee('₹' . number_format($refund, 2))->assertSee($percent . '%');
            $this->get(route('admin.priest-bookings.show', $id))->assertOk()->assertSee('Refund due (' . $percent . '%)')->assertDontSee('Refund if the customer cancels');
        }
    }

    public function test_guests_cannot_open_the_refunds_screen(): void
    {
        $this->get(route('admin.cancellations.index'))->assertRedirect();
    }
}