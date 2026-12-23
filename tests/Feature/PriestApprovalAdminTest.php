<?php

namespace Tests\Feature;

use App\Models\PujariProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Priests who registered on the website (/join-as-priest) are checked and approved here. */
class PriestApprovalAdminTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        $user = User::query()->forceCreate([
            'name' => 'Test Admin', 'email' => 'admin-' . Str::lower(Str::random(10)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $role = Role::query()->firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'is_active' => true]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    /** As saved by the website's PriestRegistrar. */
    private function registration(): PujariProfile
    {
        $user = User::query()->forceCreate([
            'name' => 'Zqkarthik Sharma', 'email' => 'zqkarthik@example.test', 'mobile' => '9812345670',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $priest = PujariProfile::create([
            'user_id' => $user->id, 'pujari_number' => 'PUJ-' . Str::upper(Str::random(8)), 'display_name' => $user->name,
            'location' => 'Hyderabad', 'experience_years' => 12,
            'profile_status' => 'submitted', 'verification_status' => 'pending', 'is_active' => false,
        ]);
        $priest->services()->create(['service_name' => 'Ganapathi Homam', 'price' => 3100, 'duration_minutes' => 90, 'is_active' => true]);
        $priest->verifications()->create(['status' => 'pending', 'submitted_at' => now()]);

        return $priest;
    }

    public function test_the_list_shows_the_link_and_filters_by_status(): void
    {
        $this->registration();
        $this->actingAs($this->admin());

        $this->get(route('admin.verifications.pujaris.index', ['status' => 'pending', 'search' => '9812345670']))
            ->assertOk()->assertSee('/join-as-priest')->assertSee('Zqkarthik Sharma')->assertSee('From website');
        $this->get(route('admin.verifications.pujaris.index', ['status' => 'approved', 'search' => 'Zqkarthik']))
            ->assertOk()->assertDontSee('zqkarthik@example.test');
    }

    public function test_approving_puts_the_priest_live_with_timings(): void
    {
        $priest = $this->registration();
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->get(route('admin.verifications.pujaris.show', $priest))->assertOk()
            ->assertSee('9812345670')->assertSee('Ganapathi Homam')->assertSee('name="verification_status"', false);

        $this->post(route('admin.verifications.pujaris.update-status', $priest), ['verification_status' => 'approved'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $priest->refresh();
        $this->assertSame('approved', $priest->verification_status);
        $this->assertTrue((bool) $priest->is_active);
        $this->assertSame('active', $priest->profile_status);
        $this->assertSame($admin->id, (int) $priest->approved_by);
        $this->assertSame(7, $priest->availabilities()->count());
        $this->assertSame(1, $priest->verifications()->count());
        $this->assertSame('approved', $priest->verifications()->first()->status);

        // Approving again keeps timings the team removed or changed.
        $priest->availabilities()->where('day_of_week', 0)->delete();
        $this->post(route('admin.verifications.pujaris.update-status', $priest), ['verification_status' => 'approved']);
        $this->assertSame(6, $priest->availabilities()->count());
        $this->get(route('admin.verifications.pujaris.show', $priest))->assertOk()->assertSee('by Test Admin');
    }

    public function test_rejecting_needs_a_reason_and_keeps_the_priest_hidden(): void
    {
        $priest = $this->registration();
        $this->actingAs($this->admin());
        $url = route('admin.verifications.pujaris.update-status', $priest);

        $this->post($url, ['verification_status' => 'rejected'])->assertSessionHasErrors('remarks');
        $this->post($url, ['verification_status' => 'rejected', 'remarks' => 'Not a priest'])->assertSessionHasNoErrors();

        $priest->refresh();
        $this->assertSame('rejected', $priest->verification_status);
        $this->assertFalse((bool) $priest->is_active);
        $this->assertSame('Not a priest', $priest->verifications()->first()->remarks);
    }

    public function test_deleting_a_registration_lets_the_priest_register_again(): void
    {
        $priest = $this->registration();
        $this->actingAs($this->admin())->delete(route('admin.verifications.pujaris.destroy', $priest))->assertRedirect();

        $this->assertFalse(User::withTrashed()->where('mobile', '9812345670')->orWhere('email', 'zqkarthik@example.test')->exists());
    }

    public function test_only_admins_can_decide(): void
    {
        $priest = $this->registration();
        $this->post(route('admin.verifications.pujaris.update-status', $priest), ['verification_status' => 'approved'])->assertRedirect();
        $this->assertSame('pending', $priest->fresh()->verification_status);
    }
}
