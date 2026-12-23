<?php

namespace Tests\Feature;

use App\Models\PriestPageLink;
use App\Models\PujariProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The admin sees, shares and changes the short address of a priest's personal page. */
class PriestPersonalPageAdminTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $name): User
    {
        return User::query()->forceCreate([
            'name' => $name, 'email' => 'pp-' . Str::lower(Str::random(10)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
    }

    private function signIn(): void
    {
        $admin = $this->user('Test Admin');
        $role = Role::query()->firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'is_active' => true]);
        $admin->roles()->syncWithoutDetaching([$role->id]);
        $this->actingAs($admin);
    }

    private function priest(string $name, string $status = 'approved'): PujariProfile
    {
        return PujariProfile::create([
            'user_id' => $this->user($name)->id, 'pujari_number' => 'PUJ-' . Str::upper(Str::random(8)), 'display_name' => $name,
            'profile_status' => 'active', 'verification_status' => $status, 'is_active' => true,
        ]);
    }

    private function tag(): string
    {
        return 'zq' . Str::lower(preg_replace('/\d/', 'x', Str::random(8)));
    }

    public function test_the_priest_page_shows_the_link_to_share(): void
    {
        $this->signIn();
        config(['store.frontend_url' => 'https://poojago.com']);
        $tag = $this->tag();

        $this->get(route('admin.verifications.pujaris.show', $this->priest("Sri {$tag} Sharma")))
            ->assertOk()->assertSee("href=\"https://poojago.com/{$tag}sharma\"", false);
        $this->get(route('admin.verifications.pujaris.show', $this->priest("Sri {$tag} Varma", 'pending')))
            ->assertOk()->assertSee('as soon as they are approved')->assertDontSee("{$tag}varma");
    }

    public function test_the_address_can_be_changed_and_is_tidied(): void
    {
        $this->signIn();
        $tag = $this->tag();
        $priest = $this->priest("Sri {$tag} Sharma");
        PriestPageLink::handleFor($priest);

        $this->put(route('admin.verifications.pujaris.page.update', $priest), ['handle' => " {$tag}-Garu "])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame("{$tag}garu", PriestPageLink::handleFor($priest));
        $this->assertDatabaseHas('priest_page_links', ['handle' => "{$tag}sharma", 'pujari_profile_id' => $priest->id, 'is_current' => false]);
    }

    public function test_used_reserved_and_invalid_addresses_are_refused(): void
    {
        $this->signIn();
        $tag = $this->tag();
        $other = $this->priest("Sri {$tag} Rao");
        PriestPageLink::handleFor($other);
        PriestPageLink::assign($other, "{$tag}new");
        $priest = $this->priest("Sri {$tag} Sharma");
        $url = route('admin.verifications.pujaris.page.update', $priest);

        // The other priest's current and earlier addresses, site pages, and bad forms.
        foreach (["{$tag}new", "{$tag}rao", 'store', 'join-as-priest', 'ab', '123abc', str_repeat('a', 41), '<b>'] as $handle) {
            $this->put($url, ['handle' => $handle])->assertSessionHasErrors('handle');
        }

        $this->assertSame("{$tag}sharma", PriestPageLink::handleFor($priest));
    }

    public function test_pending_priests_and_visitors_cannot_set_an_address(): void
    {
        $priest = $this->priest('Sri ' . $this->tag(), 'pending');
        $url = route('admin.verifications.pujaris.page.update', $priest);

        $this->put($url, ['handle' => 'somename'])->assertRedirect(route('admin.login'));

        $this->signIn();
        $this->put($url, ['handle' => 'somename'])->assertSessionHasErrors('handle');
    }

    public function test_a_deleted_priests_address_is_free_only_when_the_admin_chooses_it(): void
    {
        $this->signIn();
        $tag = $this->tag();
        PriestPageLink::query()->create(['handle' => "{$tag}sharma", 'pujari_profile_id' => null, 'is_current' => true]);
        $priest = $this->priest("Sri {$tag} Sharma");

        $this->assertSame("{$tag}sharma2", PriestPageLink::handleFor($priest));
        $this->put(route('admin.verifications.pujaris.page.update', $priest), ['handle' => "{$tag}sharma"])->assertSessionHasNoErrors();
        $this->assertSame("{$tag}sharma", PriestPageLink::handleFor($priest));
    }
}
