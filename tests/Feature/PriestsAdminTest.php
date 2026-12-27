<?php

namespace Tests\Feature;

use App\Models\PriestBooking;
use App\Models\PujariProfile;
use App\Models\Review;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Adding, editing and deleting priests, their reviews and their bookings. */
class PriestsAdminTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::query()->forceCreate([
            'name' => 'Test Admin', 'email' => 'admin-' . Str::lower(Str::random(10)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $role = Role::query()->firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'is_active' => true]);
        $user->roles()->syncWithoutDetaching([$role->id]);
        $this->actingAs($user);
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Zqveda Sharma', 'display_name' => 'Sri Zqveda Sharma',
            'email' => 'zq-' . Str::lower(Str::random(8)) . '@example.test', 'phone' => '9811122233',
            'experience_years' => 5, 'specialization' => 'Vedic Rituals',
            'is_active' => '1', 'verification_status' => 'approved',
        ], $overrides);
    }

    private function priest(array $overrides = []): PujariProfile
    {
        $form = $this->form($overrides);
        $this->post(route('admin.verifications.pujaris.store'), $form)->assertSessionHasNoErrors();

        return PujariProfile::query()->whereHas('user', fn ($query) => $query->where('email', $form['email']))->sole();
    }

    public function test_the_list_and_the_priest_page_show_when_a_priest_registered_in_india_time(): void
    {
        $priest = $this->priest();
        // 20:30 UTC on the 22nd is 2:00 AM on the 23rd in India.
        $priest->forceFill(['created_at' => '2026-12-22 20:30:00'])->save();

        $this->get(route('admin.verifications.pujaris.index', ['search' => $priest->user->email]))->assertOk()
            ->assertSeeInOrder(['<th>Registered</th>', '23 Dec 2026', '2:00 AM'], false);
        $this->get(route('admin.verifications.pujaris.show', $priest))->assertOk()
            ->assertSee('Registered 23 Dec 2026, 2:00 AM');
    }

    private function booking(PujariProfile $priest, array $overrides = []): PriestBooking
    {
        $service = $priest->services()->create(['service_name' => 'Zq Homam', 'price' => 1000, 'duration_minutes' => 60, 'is_active' => true]);
        $timing = $priest->availabilities()->create(['availability_type' => 'recurring', 'day_of_week' => 1, 'start_time' => '06:00', 'end_time' => '12:00', 'status' => 'available']);

        return PriestBooking::create(array_merge([
            'booking_number' => 'PRB-T-' . Str::upper(Str::random(8)), 'pujari_profile_id' => $priest->id,
            'pujari_service_id' => $service->id, 'pujari_availability_id' => $timing->id,
            'booking_date' => now()->addDays(3)->toDateString(), 'start_time' => '07:00:00', 'end_time' => '08:00:00', 'duration_minutes' => 60,
            'first_name' => 'Zqravi', 'last_name' => 'Kumar', 'email' => 'zqravi@example.test', 'mobile' => '9876543210',
            'address' => '1 Test Street', 'city' => 'Hyderabad', 'state' => 'Telangana', 'pincode' => '500001',
            'service_name' => 'Zq Homam', 'service_amount' => 1000,
            'tax_details' => [['tax_id' => 1, 'name' => 'GST', 'code' => 'GST', 'percentage' => 18, 'amount' => 180]],
            'tax_amount' => 180, 'total_amount' => 1180, 'booking_status' => 'confirmed', 'payment_status' => 'paid',
        ], $overrides));
    }

    private function review(PujariProfile $priest): Review
    {
        $user = User::query()->forceCreate(['name' => 'Zq Devotee', 'email' => 'dev-' . Str::lower(Str::random(8)) . '@example.test', 'password' => bcrypt(Str::random(20)), 'status' => 'active']);
        $customer = DB::table('customer_profiles')->insertGetId(['user_id' => $user->id, 'customer_number' => 'CUST-T-' . $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return Review::create([
            'review_id' => 'REV-' . Str::upper(Str::random(12)), 'customer_profile_id' => $customer,
            'reviewable_type' => PujariProfile::class, 'reviewable_id' => $priest->id, 'rating' => 5,
            'review_text' => 'Zq wonderful', 'status' => 'pending', 'customer_visible' => false, 'submitted_at' => now(),
        ]);
    }

    public function test_wrong_details_get_a_message_and_not_a_server_error(): void
    {
        $this->priest();

        foreach (['9811122233', '+91 98111 22233'] as $phone) {
            $this->post(route('admin.verifications.pujaris.store'), $this->form(['phone' => $phone]))->assertSessionHasErrors('phone');
        }
        $this->post(route('admin.verifications.pujaris.store'), $this->form(['phone' => 'hello phone']))->assertSessionHasErrors('phone');
        $this->post(route('admin.verifications.pujaris.store'), $this->form(['phone' => '9811122244', 'name' => str_repeat('a', 180)]))->assertSessionHasErrors('name');

        $other = $this->priest(['phone' => '9811122255']);
        $this->put(route('admin.verifications.pujaris.update', $other), $this->form(['email' => $other->user->email]))->assertSessionHasErrors('phone');
        $this->put(route('admin.verifications.pujaris.update', $other), $this->form(['email' => $other->user->email, 'phone' => '9811122255']))->assertSessionHasNoErrors();
    }

    public function test_the_specialization_can_be_emptied(): void
    {
        $priest = $this->priest();
        $this->assertSame(1, $priest->experiences()->count());

        $this->put(route('admin.verifications.pujaris.update', $priest), $this->form(['email' => $priest->user->email, 'specialization' => '']))->assertSessionHasNoErrors();
        $this->assertSame(0, $priest->experiences()->count());
    }

    public function test_a_priest_with_bookings_is_switched_off_and_keeps_everything(): void
    {
        $priest = $this->priest();
        $booking = $this->booking($priest);

        $this->delete(route('admin.verifications.pujaris.destroy', $priest))->assertRedirect()->assertSessionHas('error');

        $this->assertFalse((bool) $priest->fresh()->is_active);
        $this->assertNotNull($priest->fresh()->user);
        $this->assertNotNull($booking->fresh());
    }

    public function test_deleting_a_priest_removes_the_reviews_and_frees_the_email(): void
    {
        $priest = $this->priest();
        $email = $priest->user->email;
        $review = $this->review($priest);

        $this->delete(route('admin.verifications.pujaris.destroy', $priest))->assertSessionHas('success');
        $this->assertNull(PujariProfile::find($priest->id));
        $this->assertNull(Review::find($review->id));

        $this->priest(['email' => $email]);
    }

    public function test_reviews_show_the_priest_and_can_be_published_and_removed(): void
    {
        $priest = $this->priest();
        $review = $this->review($priest);

        $this->get(route('admin.reviews.index', ['q' => 'Zqveda']))->assertOk()
            ->assertSee('Sri Zqveda Sharma')->assertDontSee('PujariProfile')->assertSee('Reviews &amp; Ratings', false);
        $this->get(route('admin.reviews.index', ['q' => 'Nobody Zqx']))->assertOk()->assertDontSee('Sri Zqveda Sharma');

        $this->patch(route('admin.reviews.approve', $review));
        $this->assertTrue($review->fresh()->customer_visible);
        $this->get(route('admin.reviews.show', $review))->assertOk()->assertSee('Remove from website');

        $this->patch(route('admin.reviews.reject', $review));
        $this->assertFalse($review->fresh()->customer_visible);
    }

    public function test_bookings_are_found_and_shown_in_plain_words(): void
    {
        $booking = $this->booking($this->priest());
        $expired = $this->booking($this->priest(['phone' => '9811122266', 'display_name' => 'Sri Other Priest']), [
            'first_name' => 'Zqleft', 'booking_status' => 'pending_payment', 'payment_status' => 'pending', 'payment_expires_at' => now()->subHour(),
        ]);

        foreach (['Zqravi Kumar', 'Zqveda Sharma'] as $search) {
            $this->get(route('admin.priest-bookings.index', compact('search')))->assertOk()
                ->assertSee($booking->booking_number)->assertDontSee($expired->booking_number);
        }

        $this->get(route('admin.priest-bookings.show', $booking))->assertOk()
            ->assertSee('GST')->assertSee('180.00')->assertDontSee('tax_id');
        $this->get(route('admin.priest-bookings.show', $expired))->assertOk()->assertSee('Not paid (expired)');
    }
}
