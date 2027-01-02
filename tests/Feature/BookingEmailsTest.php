<?php

namespace Tests\Feature;

use App\Mail\BookingNoticeMail;
use App\Models\Booking;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Priests and devotees are emailed when the team assigns, changes or cancels; the team is told who needs a call. */
class BookingEmailsTest extends TestCase
{
    use DatabaseTransactions;

    private int $poojaId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store.frontend_url' => 'https://poojago.com']);
        Mail::fake();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $admin = User::query()->findOrFail($this->user('Mail Admin', 'mail-admin@example.test'));
        $admin->roles()->attach($role->id);
        $this->actingAs($admin);
        $this->poojaId = DB::table('poojas')->insertGetId(['pooja_code' => 'ME' . Str::upper(Str::random(8)), 'name' => 'Mail Homam', 'slug' => 'mail-' . Str::lower(Str::random(8)),
            'status' => 'active', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $name, ?string $email): int
    {
        return User::query()->forceCreate(['name' => $name, 'email' => $email, 'mobile' => '9' . random_int(100000000, 999999999), 'password' => bcrypt('x'), 'status' => 'active'])->id;
    }

    private function priest(string $name, ?string $email): int
    {
        return DB::table('pujari_profiles')->insertGetId(['user_id' => $this->user($name, $email), 'pujari_number' => 'PJR-' . Str::upper(Str::random(8)), 'display_name' => $name,
            'experience_years' => 7, 'verification_status' => 'approved', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function booking(int $days = 3, string $status = 'confirmed'): Booking
    {
        $profileId = DB::table('customer_profiles')->insertGetId(['user_id' => $this->user('Devotee', 'devotee-' . Str::lower(Str::random(6)) . '@example.test'), 'customer_number' => 'C-' . Str::random(10), 'created_at' => now(), 'updated_at' => now()]);
        $currencyId = DB::table('currencies')->where('code', 'INR')->value('id')
            ?? DB::table('currencies')->insertGetId(['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('bookings')->insertGetId([
            'customer_profile_id' => $profileId, 'pooja_id' => $this->poojaId, 'currency_id' => $currencyId, 'booking_id' => 'PNB-M-' . Str::upper(Str::random(8)),
            'reference_id' => (string) Str::uuid(), 'status' => $status, 'booking_date' => now('Asia/Kolkata')->addDays($days)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:30:00', 'duration_minutes' => 90,
            'devotee_name' => 'Lata <b>Rao</b>', 'devotee_phone' => '9812312312', 'devotee_email' => 'private@example.test', 'total_amount' => 4321, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('booking_sankalpams')->insert(['booking_id' => $id, 'gotram' => 'Kashyapa', 'created_at' => now(), 'updated_at' => now()]);

        return Booking::query()->findOrFail($id);
    }

    private function assign(Booking $booking, int $priest)
    {
        return $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $priest])->assertSessionHasNoErrors();
    }

    private function assertMailed(string $kind, string $email, int $times = 1): void
    {
        $this->assertCount($times, Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->kind === $kind && $mail->hasTo($email)), "$kind to $email");
    }

    public function test_assigning_and_changing_a_priest_emails_everyone_once(): void
    {
        $one = $this->priest('First Pandit', 'first@example.test');
        $two = $this->priest('Second Pandit', 'second@example.test');
        $booking = $this->booking();
        $devotee = $booking->customerProfile->user->email;
        // Only asked for by the devotee: never told, so never "no longer needed".
        DB::table('booking_assignments')->insert(['booking_id' => $booking->id, 'pujari_profile_id' => $two, 'status' => 'requested', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->assign($booking, $one)->assertSessionHas('success', fn ($text) => str_contains($text, 'Emailed: First Pandit') && str_contains($text, 'the customer'));
        $this->assertNull(session('error'));
        $this->assertMailed(BookingNoticeMail::PRIEST_NEW, 'first@example.test');
        $this->assertMailed(BookingNoticeMail::DEVOTEE_PRIEST, $devotee);
        Mail::assertSentCount(2);

        // Saving the same priest again (to change the notes) sends nothing.
        $this->assign($booking, $one)->assertSessionHas('success', 'Priest assigned successfully.');
        Mail::assertSentCount(2);

        $this->assign($booking, $two);
        $this->assertMailed(BookingNoticeMail::PRIEST_NEW, 'second@example.test');
        $this->assertMailed(BookingNoticeMail::PRIEST_MOVED, 'first@example.test');
        $this->assertMailed(BookingNoticeMail::DEVOTEE_PRIEST, $devotee, 2);
        Mail::assertSentCount(5);
    }

    public function test_each_person_reads_only_what_they_need(): void
    {
        $priest = \App\Models\PujariProfile::query()->findOrFail($this->priest('Reading Pandit', 'read@example.test'));
        $booking = $this->booking();

        $mail = new BookingNoticeMail(BookingNoticeMail::PRIEST_NEW, $booking, $priest);
        $this->assertStringStartsWith('New booking for you: Mail Homam, ', $mail->envelope()->subject);
        foreach (['Reading Pandit', 'Mail Homam', '9:00 AM IST', '90 minutes', '9812312312', 'Kashyapa', $booking->booking_id] as $text) {
            $mail->assertSeeInHtml($text)->assertSeeInText($text);
        }
        foreach (['4321', '4,321', 'private@example.test'] as $text) {
            $mail->assertDontSeeInHtml($text)->assertDontSeeInText($text);
        }
        $mail->assertDontSeeInHtml('<b>Rao</b>', false);
        // Poojas are online: the priest gets no address.
        $mail->assertDontSeeInHtml('Address')->assertDontSeeInText('Address');

        foreach ([BookingNoticeMail::PRIEST_MOVED, BookingNoticeMail::PRIEST_CANCELLED] as $kind) {
            (new BookingNoticeMail($kind, $booking, $priest))->assertSeeInHtml('You do not need to do anything')->assertDontSeeInHtml('9812312312')->assertDontSeeInHtml('Kashyapa');
        }

        $changed = new BookingNoticeMail(BookingNoticeMail::DEVOTEE_PRIEST, $booking, $priest, true);
        $this->assertStringStartsWith('Your priest has changed: ', $changed->envelope()->subject);
        $changed->assertSeeInHtml('Reading Pandit will now perform')->assertSeeInHtml('https://poojago.com/dashboard/bookings/pooja/' . $booking->booking_id)
            ->assertDontSeeInHtml((string) $priest->user->mobile)->assertDontSeeInHtml('read@example.test');
    }

    public function test_cancelling_and_restoring_a_booking_tells_the_priest_and_the_customer(): void
    {
        $booking = $this->booking();
        $this->assign($booking, $this->priest('Cancel Pandit', 'cancel@example.test'));
        $status = fn (string $to) => $this->post(route('admin.bookings.status', $booking), ['status' => $to, 'reason' => 'Priest is <i>unwell</i>'])->assertSessionHasNoErrors();
        $devotee = $booking->customerProfile->user->email;

        $status('cancelled')->assertSessionHas('success', fn ($text) => str_contains($text, 'Emailed: Cancel Pandit') && str_contains($text, 'the customer (9812312312)'));
        $this->assertMailed(BookingNoticeMail::DEVOTEE_CANCELLED, $devotee);
        $this->assertSame('Priest is <i>unwell</i>', Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->kind === BookingNoticeMail::DEVOTEE_CANCELLED)->first()->why);
        $this->assertMailed(BookingNoticeMail::PRIEST_CANCELLED, 'cancel@example.test');
        $status('confirmed');
        $this->assertMailed(BookingNoticeMail::PRIEST_NEW, 'cancel@example.test', 2);
        $this->assertMailed(BookingNoticeMail::DEVOTEE_RESTORED, $devotee);
        $status('in_progress');
        Mail::assertSentCount(6);
    }

    public function test_only_a_customer_with_a_booking_ahead_hears_that_it_is_cancelled(): void
    {
        $cancel = fn (Booking $booking) => $this->post(route('admin.bookings.status', $booking), ['status' => 'cancelled', 'reason' => 'Test'])->assertSessionHasNoErrors();

        // Never paid, or already over.
        foreach ([$this->booking(3, 'pending_payment'), $this->booking(3, 'payment_failed'), $this->booking(-1)] as $booking) {
            $cancel($booking)->assertSessionHas('success', 'Booking status updated.');
        }
        Mail::assertNothingSent();

        // Paid but the slot was gone: no priest yet, and the customer still hears.
        $paid = $this->booking(3, 'payment_received_pending_resolution');
        $cancel($paid);
        $this->assertMailed(BookingNoticeMail::DEVOTEE_CANCELLED, $paid->customerProfile->user->email);
        Mail::assertSentCount(1);

        // No email anywhere: the team is asked to call.
        $silent = $this->booking();
        $silent->customerProfile->user->forceFill(['email' => null])->save();
        $silent->forceFill(['devotee_email' => null])->save();
        $cancel($silent)->assertSessionHas('error', fn ($text) => str_contains($text, 'the customer (9812312312) has no email saved'));
        $this->assertSame('cancelled', $silent->fresh()->status);
    }

    public function test_the_cancellation_email_says_why_and_what_happens_to_the_money(): void
    {
        $booking = $this->booking();
        $mail = fn () => new BookingNoticeMail(BookingNoticeMail::DEVOTEE_CANCELLED, $booking->fresh(), why: 'Priest is <i>unwell</i>');

        $this->assertStringStartsWith('Your booking is cancelled: Mail Homam, ', $mail()->envelope()->subject);
        $mail()->assertSeeInHtml('9:00 AM IST')->assertSeeInHtml($booking->booking_id)->assertSeeInHtml('Priest is')->assertDontSeeInHtml('<i>unwell</i>', false)
            ->assertSeeInHtml('https://poojago.com/dashboard/bookings/pooja/' . $booking->booking_id)->assertDontSeeInHtml('refund')->assertDontSeeInHtml('Amount paid')->assertSeeInHtml('because you booked a pooja on Pooja Go');

        foreach (['paid' => 4321, 'failed' => 999] as $status => $amount) {
            DB::table('booking_payments')->insert(['booking_id' => $booking->id, 'gateway' => 'payu', 'gateway_order_id' => 'T-' . Str::random(12), 'amount' => $amount, 'currency' => 'INR',
                'payment_status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        $mail()->assertSeeInHtml('₹4,321.00')->assertSeeInHtml('full refund or a new date')->assertSeeInText('₹4,321.00')->assertSeeInText('5 to 7 working days');

        (new BookingNoticeMail(BookingNoticeMail::DEVOTEE_RESTORED, $booking))->assertSeeInHtml('is confirmed and will go ahead')->assertDontSeeInHtml('4,321');
    }

    public function test_the_team_is_told_who_needs_a_call(): void
    {
        $priest = $this->priest('Silent Pandit', null);
        $booking = $this->booking();
        $this->assign($booking, $priest)->assertSessionHas('error', fn ($text) => str_contains($text, 'Please call to tell them: Silent Pandit (9') && str_contains($text, 'no email saved'));
        $this->assertSame('assigned', $booking->fresh()->status);
        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('No email saved. Please call this priest');

        config(['mail.default' => 'log']);
        $this->assign($this->booking(), $this->priest('Off Pandit', 'off@example.test'))->assertSessionHas('error', fn ($text) => str_contains($text, 'mail settings are not filled in'));
        $this->assertCount(0, Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->hasTo('off@example.test')));
    }

    public function test_nothing_is_sent_for_a_pooja_that_is_over(): void
    {
        $this->assign($this->booking(-1), $this->priest('Late Pandit', 'late@example.test'))->assertSessionHas('success', 'Priest assigned successfully.');
        Mail::assertNothingSent();
    }

    public function test_a_mail_problem_never_stops_the_assignment(): void
    {
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $booking = $this->booking();
        $this->assign($booking, $this->priest('Down Pandit', 'down@example.test'))->assertSessionHas('error', fn ($text) => str_contains($text, 'could not be sent'));
        $this->assertSame('assigned', $booking->fresh()->status);
    }

    public function test_direct_priest_bookings_tell_the_priest_too(): void
    {
        $priest = $this->priest('Direct Pandit', 'direct@example.test');
        $serviceId = DB::table('pujari_services')->insertGetId(['pujari_profile_id' => $priest, 'service_name' => 'Vratham', 'price' => 100, 'duration_minutes' => 60, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $make = fn (string $status, ?int $userId = null) => DB::table('priest_bookings')->insertGetId(['booking_number' => 'PRB-M-' . Str::upper(Str::random(8)), 'pujari_profile_id' => $priest, 'pujari_service_id' => $serviceId,
            'booking_date' => now('Asia/Kolkata')->addDays(2)->toDateString(), 'start_time' => '07:00:00', 'end_time' => '08:00:00', 'duration_minutes' => 60, 'first_name' => 'Ravi', 'last_name' => 'K',
            'email' => 'ravi@example.test', 'user_id' => $userId, 'mobile' => '9800000000', 'address' => '1 Street', 'city' => 'Hyderabad', 'state' => 'Telangana', 'pincode' => '500001', 'service_name' => 'Vratham', 'service_amount' => 100, 'total_amount' => 100,
            'booking_status' => $status, 'payment_status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);
        $set = fn (int $id, string $to) => $this->patch(route('admin.priest-bookings.status', $id), ['booking_status' => $to])->assertSessionHasNoErrors();

        // Under review: the priest was never told, so only the customer hears that it is cancelled.
        $set($make('payment_review'), 'cancelled')->assertSessionHas('success', fn ($text) => str_contains($text, 'Emailed: the customer (9800000000)'));
        $this->assertMailed(BookingNoticeMail::DEVOTEE_CANCELLED, 'ravi@example.test');
        Mail::assertSentCount(1);

        $id = $make('payment_review', $this->user('Ravi', 'ravi-account@example.test'));
        $set($id, 'confirmed')->assertSessionHas('success', fn ($text) => str_contains($text, 'Booking marked as confirmed. Emailed: Direct Pandit'));
        $this->assertMailed(BookingNoticeMail::PRIEST_NEW, 'direct@example.test');
        $this->get(route('admin.priest-bookings.show', $id))->assertOk()->assertSee('direct@example.test');
        $set($id, 'cancelled');
        $this->assertMailed(BookingNoticeMail::PRIEST_CANCELLED, 'direct@example.test');
        $this->assertMailed(BookingNoticeMail::DEVOTEE_CANCELLED, 'ravi@example.test', 2);
        $set($make('confirmed'), 'completed');
        Mail::assertSentCount(4);

        // Only a booking made while signed in has a page in My Bookings.
        $mail = fn (int $id) => new BookingNoticeMail(BookingNoticeMail::DEVOTEE_CANCELLED, \App\Models\PriestBooking::query()->findOrFail($id));
        $mail($id)->assertSeeInHtml('Namaste, Ravi K')->assertSeeInHtml('/dashboard/bookings/priest/PRB-M-')->assertDontSeeInHtml('1 Street');
        $mail($make('cancelled'))->assertSeeInHtml('Vratham')->assertDontSeeInHtml('/dashboard/bookings/');
    }
}
