<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\PriestUpdate;
use App\Models\PujariProfile;
use App\Models\Role;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The team sends a priest a private link, and accepts or refuses what the priest changed through it. */
class PriestUpdateLinkAdminTest extends TestCase
{
    use DatabaseTransactions;

    private function signIn(): void
    {
        $admin = User::query()->forceCreate(['name' => 'Test Admin', 'email' => 'ul-' . Str::lower(Str::random(10)) . '@example.test', 'password' => bcrypt(Str::random(20)), 'status' => 'active']);
        $role = Role::query()->firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'is_active' => true]);
        $admin->roles()->syncWithoutDetaching([$role->id]);
        $this->actingAs($admin);
    }

    private function priest(?string $mobile = '9812345670'): PujariProfile
    {
        $user = User::query()->forceCreate(['name' => 'Zqkarthik Sharma', 'email' => 'zqlink@example.test', 'mobile' => $mobile, 'password' => 'x', 'status' => 'active']);
        UserProfile::query()->create(['user_id' => $user->id, 'first_name' => 'Zqkarthik', 'last_name' => 'Sharma', 'display_name' => 'Zqkarthik Sharma']);
        $priest = PujariProfile::create([
            'user_id' => $user->id, 'pujari_number' => 'PUJ-' . Str::upper(Str::random(8)), 'display_name' => 'Zqkarthik Sharma', 'location' => 'Hyderabad',
            'experience_years' => 12, 'profile_status' => 'submitted', 'verification_status' => 'pending', 'is_active' => false,
        ]);
        $priest->services()->create(['service_name' => 'Ganapathi Homam', 'price' => 3100, 'duration_minutes' => 90, 'is_active' => true, 'sort_order' => 1]);
        $priest->services()->create(['service_name' => 'Old Vratham', 'price' => 900, 'duration_minutes' => 60, 'is_active' => true, 'sort_order' => 2]);

        return $priest;
    }

    private function sent(PujariProfile $priest, array $details): PriestUpdate
    {
        PriestUpdate::issue($priest);
        $update = PriestUpdate::query()->where('pujari_profile_id', $priest->id)->first();
        $update->update(['details' => $details, 'submitted_at' => now()]);

        return $update->fresh();
    }

    private function decide(PujariProfile $priest, PriestUpdate $update, array $accept, string $decision = 'accept')
    {
        return $this->post(route('admin.verifications.pujaris.update-link.decide', $priest), ['version' => $update->version(), 'decision' => $decision, 'accept' => $accept]);
    }

    public function test_the_link_is_made_shown_once_and_cancelled(): void
    {
        $priest = $this->priest();
        $this->post(route('admin.verifications.pujaris.update-link.store', $priest))->assertRedirect(route('admin.login'));
        $this->assertDatabaseMissing('priest_updates', ['pujari_profile_id' => $priest->id]);

        $this->signIn();
        config(['store.frontend_url' => 'https://poojago.com']);
        $show = route('admin.verifications.pujaris.show', $priest);
        $this->get($show)->assertOk()->assertSee('Make a link')->assertSee('Still missing: Photo, Main specialization, Languages, A few lines about you, Available days and times.');

        $this->post(route('admin.verifications.pujaris.update-link.store', $priest))->assertRedirect($show . '#update-link');
        $token = session('priest_update_token');
        $this->assertNotNull(PriestUpdate::findByToken($token));
        $this->assertDatabaseMissing('priest_updates', ['token_hash' => $token]);
        $this->get($show)->assertSee('https://poojago.com/priest-update/' . $token)->assertSee('https://wa.me/919812345670?text=', false)->assertSee('Not opened yet');
        $this->get($show)->assertDontSee($token)->assertSee('Cancel link');

        $this->delete(route('admin.verifications.pujaris.update-link.destroy', $priest));
        $this->assertNull(PriestUpdate::findByToken($token));
    }

    public function test_a_priest_without_a_mobile_number_gets_no_link(): void
    {
        $this->signIn();
        $priest = $this->priest(null);
        $this->post(route('admin.verifications.pujaris.update-link.store', $priest))->assertSessionHas('error');
        $this->assertDatabaseMissing('priest_updates', ['pujari_profile_id' => $priest->id]);
    }

    public function test_old_and_new_are_shown_and_everything_is_saved_on_accept(): void
    {
        $this->signIn();
        $priest = $this->priest();
        [$homam, $old] = $priest->services()->orderBy('id')->get()->all();
        $language = Language::query()->firstOrCreate(['name' => 'Telugu'], ['code' => 'te']);
        $priest->availabilities()->create(['availability_type' => 'recurring', 'day_of_week' => 2, 'start_time' => '08:00:00', 'end_time' => '10:00:00', 'status' => 'available']);
        $priest->availabilities()->create(['availability_type' => 'specific', 'availability_date' => now()->addDays(5)->toDateString(), 'start_time' => '08:00:00', 'end_time' => '10:00:00', 'status' => 'available']);

        $update = $this->sent($priest, [
            'photo' => 'images/priests/zq-not-there.webp', 'location' => 'Chennai <b>', 'experience_years' => 15, 'specialization' => 'Homam', 'languages' => [$language->id], 'bio' => "One\nTwo",
            'services' => ['rows' => [['id' => $homam->id, 'name' => 'Ganapathi Homam', 'price' => 3500, 'duration' => 120], ['id' => null, 'name' => 'Zqgriha Pravesham', 'price' => 5000, 'duration' => 120]], 'removed' => [$old->id]],
            'times' => ['days' => [0, 1], 'windows' => [['06:00', '12:00'], ['16:00', '20:00']]],
        ]);

        $this->get(route('admin.verifications.pujaris.index', ['changes' => 1]))->assertOk()->assertSee('Zqkarthik Sharma')->assertSee('Changes to check')->assertSee('changed their details');
        $this->get(route('admin.verifications.pujaris.show', $priest))->assertOk()
            ->assertSee('Ganapathi Homam, 90 min')->assertSee('Standard: ₹3,100')->assertSee('Ganapathi Homam, 120 min')->assertSee('Standard: ₹3,500')->assertSee('Removed')->assertSee('New pooja')
            ->assertSee('Tuesday: 8:00 AM to 10:00 AM')->assertSee('Monday, Sunday: 6:00 AM to 12:00 PM and 4:00 PM to 8:00 PM')
            ->assertSee('Chennai &lt;b&gt;', false)->assertSee('images/priests/zq-not-there.webp');

        $this->decide($priest, $update, array_keys(PriestUpdate::DETAILS))->assertSessionHasNoErrors()->assertSessionHas('success');

        $priest = PujariProfile::find($priest->id);
        $this->assertSame(['Chennai <b>', 15, "One\nTwo", 'pending', 'submitted'], [$priest->location, (int) $priest->experience_years, $priest->bio, $priest->verification_status, $priest->profile_status]);
        $this->assertSame('images/priests/zq-not-there.webp', $priest->user->profile->profile_photo);
        $this->assertSame('Homam', $priest->experiences()->value('title'));
        $this->assertSame([$language->id], $priest->languages()->pluck('language_id')->all());
        $this->assertSame([3500.0, 120], [(float) $homam->fresh()->price, $homam->fresh()->duration_minutes]);
        $this->assertNull($old->fresh()); // no bookings, so it is really gone
        // Typed before the central list existed: it waits for the team as a new pooja.
        $griha = $priest->services()->where('service_name', 'Zqgriha Pravesham')->sole();
        $this->assertSame([false, 'pending'], [$griha->is_active, $griha->pooja->status]);
        $this->assertSame(4, $priest->availabilities()->where('availability_type', 'recurring')->count());
        $this->assertSame(1, $priest->availabilities()->where('availability_type', 'specific')->count());
        $this->assertNull($update->fresh()->details);
        $this->assertNotNull($update->fresh()->reviewed_by);
    }

    public function test_only_ticked_details_are_saved_and_refusing_saves_nothing(): void
    {
        $this->signIn();
        $priest = $this->priest();

        $update = $this->sent($priest, ['location' => 'Chennai', 'bio' => 'Hello']);
        $this->decide($priest, $update, [])->assertSessionHas('error');
        $this->assertNotNull($update->fresh()->details);
        $this->decide($priest, $update, ['bio', 'verification_status']);
        $this->assertSame(['Hyderabad', 'Hello', 'pending'], array_values($priest->fresh()->only(['location', 'bio', 'verification_status'])));

        $update = $this->sent($priest, ['location' => 'Chennai']);
        $this->decide($priest, $update, ['location'], 'refuse')->assertSessionHas('success');
        $this->assertSame('Hyderabad', $priest->fresh()->location);
        $this->assertNull($update->fresh()->submitted_at);
    }

    public function test_the_team_cannot_accept_something_they_have_not_seen(): void
    {
        $this->signIn();
        $priest = $this->priest();
        $seen = $this->sent($priest, ['location' => 'Chennai']);
        PriestUpdate::query()->whereKey($seen->id)->first()->update(['details' => ['location' => 'Delhi']]);

        $this->decide($priest, $seen, ['location'])->assertSessionHas('error');
        $this->assertSame('Hyderabad', $priest->fresh()->location);
    }

    public function test_replaced_and_refused_photos_are_removed_but_only_from_the_priest_folder(): void
    {
        $this->signIn();
        $public = storage_path('framework/testing/' . Str::random(8));
        mkdir($public . '/images/priests', 0755, true);
        config(['store.frontend_public_path' => $public]);
        $file = function (string $name) use ($public) {
            file_put_contents("{$public}/images/priests/{$name}", 'x');

            return "images/priests/{$name}";
        };

        try {
            $priest = $this->priest();
            $priest->user->profile->update(['profile_photo' => $file('old.webp')]);
            $this->decide($priest, $this->sent($priest, ['photo' => $file('refused.webp')]), [], 'refuse');
            $this->assertFileDoesNotExist("{$public}/images/priests/refused.webp");
            $this->assertFileExists("{$public}/images/priests/old.webp");

            $this->decide($priest, $this->sent($priest, ['photo' => $file('new.webp')]), ['photo']);
            $this->assertFileDoesNotExist("{$public}/images/priests/old.webp");
            $this->assertFileExists("{$public}/images/priests/new.webp");

            file_put_contents("{$public}/keep.txt", 'x');
            \App\Services\Admin\PriestChanges::deletePhoto('images/priests/../../keep.txt');
            $this->assertFileExists("{$public}/keep.txt");
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($public);
        }
    }
}
