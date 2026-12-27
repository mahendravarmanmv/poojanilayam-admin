<?php

namespace Tests\Feature;

use App\Mail\PriestApprovedMail;
use App\Models\PujariProfile;
use App\Models\Role;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A priest gets one email, with their page link, when the team approves them. */
class PriestApprovalEmailTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store.frontend_url' => 'https://poojago.com']);

        $admin = User::query()->forceCreate(['name' => 'Test Admin', 'email' => 'ae-' . Str::lower(Str::random(10)) . '@example.test', 'password' => bcrypt(Str::random(20)), 'status' => 'active']);
        $role = Role::query()->firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'is_active' => true]);
        $admin->roles()->syncWithoutDetaching([$role->id]);
        $this->actingAs($admin);
    }

    private function registration(?string $email = 'zqmail@example.test'): PujariProfile
    {
        $user = User::query()->forceCreate(['name' => 'Zqmail <b>Sharma</b>', 'email' => $email, 'mobile' => '9812345671', 'password' => 'x', 'status' => 'active']);
        UserProfile::query()->create(['user_id' => $user->id, 'first_name' => 'Zqmail', 'last_name' => 'Sharma', 'display_name' => $user->name]);
        $priest = PujariProfile::create([
            'user_id' => $user->id, 'pujari_number' => 'PUJ-' . Str::upper(Str::random(8)), 'display_name' => $user->name, 'location' => 'Hyderabad',
            'experience_years' => 12, 'profile_status' => 'submitted', 'verification_status' => 'pending', 'is_active' => false,
        ]);
        $priest->services()->create(['service_name' => 'Ganapathi Homam', 'price' => 11000, 'duration_minutes' => 90, 'is_active' => true, 'sort_order' => 1]);
        $priest->verifications()->create(['status' => 'pending', 'submitted_at' => now()]);

        return $priest;
    }

    private function decide(PujariProfile $priest, string $status, array $more = [])
    {
        return $this->post(route('admin.verifications.pujaris.update-status', $priest), ['verification_status' => $status] + $more);
    }

    private function edit(PujariProfile $priest, string $status, bool $active)
    {
        return $this->put(route('admin.verifications.pujaris.update', $priest), [
            'name' => 'Zqmail Sharma', 'display_name' => 'Zqmail Sharma', 'email' => $priest->user->email, 'phone' => '9812345671',
            'experience_years' => 12, 'verification_status' => $status,
        ] + ($active ? ['is_active' => '1'] : []))->assertSessionHasNoErrors();
    }

    public function test_approving_sends_one_email_with_the_page_link(): void
    {
        Mail::fake();
        $priest = $this->registration();

        $this->decide($priest, 'approved')->assertSessionMissing('error');
        $this->assertStringContainsString('was sent to zqmail@example.test', session('success'));
        Mail::assertSent(PriestApprovedMail::class, 1);
        Mail::assertSent(PriestApprovedMail::class, fn ($mail) => $mail->hasTo('zqmail@example.test'));

        $mail = new PriestApprovedMail($priest->fresh());
        $mail->assertHasSubject('Congratulations! Your priest profile is live on Pooja Go');
        foreach (['Hyderabad', '₹11,000', 'Every day: 6:00 AM to 8:00 PM'] as $text) {
            $mail->assertSeeInHtml($text)->assertSeeInText($text);
        }
        $mail->assertSeeInHtml('https://poojago.com/zqmail')->assertSeeInText('Your page: https://poojago.com/zqmail');
        $mail->assertDontSeeInHtml('<b>Sharma</b>', false);

        // Saving again, or hiding and approving again, sends nothing more.
        $this->decide($priest, 'approved');
        $this->decide($priest, 'pending');
        $this->decide($priest, 'approved')->assertSessionHas('success', 'Priest approved. The profile is now live on the website.');
        $this->edit($priest, 'approved', false);
        $this->edit($priest, 'approved', true);
        Mail::assertSent(PriestApprovedMail::class, 1);
    }

    public function test_approving_from_the_edit_page_emails_once_the_priest_is_live(): void
    {
        Mail::fake();
        $priest = $this->registration();

        $this->edit($priest, 'approved', false);
        Mail::assertNothingSent();
        $this->edit($priest, 'approved', true);
        $this->edit($priest, 'approved', true);
        Mail::assertSent(PriestApprovedMail::class, 1);
        $this->assertNotNull($priest->fresh()->approved_at);
    }

    public function test_rejecting_or_an_older_approved_priest_sends_nothing(): void
    {
        Mail::fake();
        $priest = $this->registration();
        $this->decide($priest, 'rejected', ['remarks' => 'Test']);
        $this->decide($priest, 'pending');

        $priest->verifications()->delete();
        $priest->update(['verification_status' => 'approved', 'profile_status' => 'active']);
        $this->edit($priest, 'approved', true);
        Mail::assertNothingSent();
    }

    public function test_a_mail_problem_never_stops_the_approval(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $priest = $this->registration();
        $this->decide($priest, 'approved')->assertSessionHas('success', 'Priest approved. The profile is now live on the website.');
        $this->assertStringContainsString('could not be sent', session('error'));
        $this->assertSame('approved', $priest->fresh()->verification_status);
    }

    public function test_the_team_is_told_when_no_email_can_go_out(): void
    {
        config(['mail.default' => 'log']);
        $this->decide($this->registration(), 'approved');
        $this->assertStringContainsString('mail settings are not filled in', session('error'));

        config(['mail.default' => 'array']);
        User::query()->where('email', 'zqmail@example.test')->update(['email' => null, 'mobile' => null]);
        $this->decide($this->registration(null), 'approved');
        $this->assertStringContainsString('no valid email address', session('error'));
    }
}
