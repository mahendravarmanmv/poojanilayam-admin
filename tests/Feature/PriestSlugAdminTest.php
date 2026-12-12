<?php

namespace Tests\Feature;

use App\Models\PujariProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Priests created or edited in the admin get the clean, unique web address
 * (slug) the website uses for /priests/{slug}.
 */
class PriestSlugAdminTest extends TestCase
{
    use DatabaseTransactions;

    private function makePriest(string $name): PujariProfile
    {
        $user = User::query()->forceCreate([
            'name' => $name, 'email' => 'slug-' . Str::lower(Str::random(10)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);

        return PujariProfile::create([
            'user_id' => $user->id,
            'pujari_number' => 'PUJ-' . Str::upper(Str::random(8)),
            'display_name' => $name,
            'profile_status' => 'active',
            'verification_status' => 'approved',
            'is_active' => true,
        ]);
    }

    public function test_new_priests_get_a_unique_slug_from_their_name(): void
    {
        $tag = Str::lower(Str::random(6));

        $first = $this->makePriest("Sri {$tag} Narasimha Shastry");
        $second = $this->makePriest("Sri {$tag} Narasimha Shastry");

        $this->assertSame("sri-{$tag}-narasimha-shastry", $first->slug);
        $this->assertSame("sri-{$tag}-narasimha-shastry-2", $second->slug);
    }

    public function test_editing_the_name_keeps_the_existing_address(): void
    {
        $tag = Str::lower(Str::random(6));
        $priest = $this->makePriest("Sri {$tag} Sharma");

        $priest->update(['display_name' => "Sri {$tag} Sharma Garu"]);

        $this->assertSame("sri-{$tag}-sharma", $priest->fresh()->slug);
    }

    public function test_a_name_without_latin_letters_falls_back_to_the_priest_number(): void
    {
        $priest = $this->makePriest('!!!');

        $this->assertSame(Str::slug($priest->pujari_number), $priest->slug);
    }
}
