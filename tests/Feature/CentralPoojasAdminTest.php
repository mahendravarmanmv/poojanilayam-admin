<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\Pooja;
use App\Models\PoojaCategory;
use App\Models\PriestUpdate;
use App\Models\PujariProfile;
use App\Models\PujariService;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\PriestChanges;
use App\Services\Priests\PriestPoojas;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** One pooja list for the team and the priests; each priest keeps their own packages and prices. */
class CentralPoojasAdminTest extends TestCase
{
    use DatabaseTransactions;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'cp-' . Str::random(8) . '@example.test', 'password' => 'x', 'status' => 'active']);
        $admin->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true])->id);
        $this->actingAs($admin);
        $this->category = PoojaCategory::query()->create(['category_code' => 'CP' . Str::random(6), 'name' => 'Zqcategory', 'slug' => 'zq-' . Str::lower(Str::random(6))])->id;
        // Only this test's poojas, so the match page is predictable.
        $sample = $this->pooja('Zqsample');
        PujariService::query()->whereNull('pooja_id')->update(['pooja_id' => $sample->id]);
    }

    private function pooja(string $name, string $status = 'active'): Pooja
    {
        return Pooja::query()->create(['pooja_code' => 'CP-' . Str::random(10), 'name' => $name, 'slug' => Str::slug($name) . '-' . Str::lower(Str::random(5)),
            'duration_minutes' => 60, 'status' => $status, 'is_active' => $status === 'active']);
    }

    private function priest(string $name = 'Zqpriest'): PujariProfile
    {
        $user = User::query()->forceCreate(['name' => $name, 'email' => 'p-' . Str::lower(Str::random(9)) . '@example.test', 'mobile' => '98' . random_int(10000000, 99999999), 'password' => 'x', 'status' => 'active']);

        return PujariProfile::query()->create(['user_id' => $user->id, 'pujari_number' => 'PUJ-' . Str::random(8), 'display_name' => $name, 'experience_years' => 5,
            'profile_status' => 'active', 'verification_status' => 'approved', 'is_active' => true]);
    }

    private function row(string $pooja, array $packages = [['price' => '1000']], array $more = []): array
    {
        $new = str_starts_with($pooja, 'new:');

        return $more + ['pooja' => $new ? 'new' : $pooja, 'new_name' => $new ? substr($pooja, 4) : '', 'duration' => '60', 'active' => '1', 'packages' => array_map(fn ($p) => $p + ['type' => 'standard'], $packages)];
    }

    /** A pooja a priest asked for, with two packages. */
    private function asked(string $name, ?PujariProfile $priest = null): Pooja
    {
        $priest ??= $this->priest();
        PriestPoojas::save($priest, PriestPoojas::values(PriestPoojas::tidy([$this->row("new:{$name}", [['price' => '2500'], ['type' => 'custom', 'title' => 'Complete Ritual Package', 'price' => '5000', 'discount' => '4500', 'samagri' => '1']])])));

        return Pooja::query()->where('name', $name)->sole();
    }

    private function details(string $name, string $status): array
    {
        return ['name' => $name, 'pooja_category_id' => $this->category, 'duration_minutes' => 60, 'status' => $status, 'pricings_shown' => 1];
    }

    private function profile(PujariProfile $priest, array $services, array $shown = []): array
    {
        return ['name' => 'Zq', 'display_name' => $priest->display_name, 'email' => $priest->user->email, 'experience_years' => 5, 'verification_status' => 'approved', 'is_active' => 1,
            'poojas_shown' => 1, 'shown_services' => $shown, 'services' => $services];
    }

    public function test_a_requested_pooja_is_corrected_and_approved_with_its_packages_kept(): void
    {
        $pooja = $this->asked('Zqayusha Homamm');
        $service = $pooja->services()->sole();
        $packages = $service->packages()->get()->toArray();

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('to approve');
        $this->get(route('admin.poojas.index', ['status' => 'pending']))->assertOk()->assertSee('Zqayusha Homamm')->assertSee('Asked for by Zqpriest')->assertDontSee('id="show-' . $pooja->id . '"', false);
        $this->get(route('admin.poojas.edit', $pooja))->assertOk()->assertSee('Save and approve')->assertSee('Complete Ritual Package')->assertSee('₹4,500.00')->assertDontSee('style="', false);

        // Saving for later keeps it hidden; the list switch cannot skip the check.
        $this->put(route('admin.poojas.update', $pooja), $this->details('Zqayusha Homam', 'pending'))->assertSessionHasNoErrors();
        $this->assertSame(['pending', false], [$pooja->fresh()->status, $pooja->fresh()->is_active]);
        $this->patchJson(route('admin.poojas.toggle-status', $pooja))->assertStatus(422);
        $this->delete(route('admin.poojas.destroy', $pooja))->assertSessionHas('error');

        $this->put(route('admin.poojas.update', $pooja), $this->details('Zqayushya Homam', 'active'))->assertSessionHasNoErrors()->assertSessionHas('success');
        $pooja->refresh();
        $this->assertSame(['active', true, 'zqayushya-homam'], [$pooja->status, $pooja->is_active, $pooja->slug]);
        $this->assertSame(['Zqayushya Homam', true], [$service->fresh()->service_name, $service->fresh()->is_active]);
        $this->assertEquals($packages, $service->packages()->get()->toArray());
        $this->assertSame(0, $pooja->pricings()->count());
        $this->assertArrayHasKey($pooja->id, array_replace(...array_values(PriestPoojas::choices())));

        // Renaming later reaches the priest too, and the address stays.
        $this->put(route('admin.poojas.update', $pooja), $this->details('Zqayushya Homam Special', 'active'));
        $this->assertSame('Zqayushya Homam Special', $service->fresh()->service_name);
        $this->assertSame('zqayushya-homam', $pooja->fresh()->slug);
    }

    public function test_a_request_can_be_rejected_or_joined_with_a_listed_pooja(): void
    {
        $listed = $this->pooja('Zqlisted Homam');
        $request = $this->asked('Zqlistd Homam', $priest = $this->priest());

        $this->put(route('admin.poojas.update', $request), $this->details('zqlisted  homam', 'active'))->assertSessionHasErrors('name');
        $this->patch(route('admin.poojas.reject', $request), ['review_note' => 'Not a pooja we do'])->assertSessionHas('success');
        $this->assertSame(['rejected', 'Not a pooja we do'], [$request->fresh()->status, $request->fresh()->review_note]);
        $this->assertFalse($request->services()->sole()->is_active);

        $this->patch(route('admin.poojas.use-existing', $request), ['existing_id' => $request->id])->assertSessionHasErrors('existing_id');
        $this->patch(route('admin.poojas.use-existing', $request), ['existing_id' => $listed->id])->assertSessionHas('success');
        $service = $priest->services()->sole();
        $this->assertSame([$listed->id, 'Zqlisted Homam', true, 2], [$service->pooja_id, $service->service_name, $service->is_active, $service->packages()->count()]);
        $this->assertSoftDeleted($request);

        // The priest has both: nothing is lost by accident. A listed pooja cannot be "decided".
        $second = $this->asked('Zqlisted Homaam', $priest);
        $this->patch(route('admin.poojas.use-existing', $second), ['existing_id' => $listed->id])->assertSessionHas('error');
        $this->assertSame(2, $priest->services()->count());
        $this->patch(route('admin.poojas.reject', $listed))->assertSessionHas('error');
        $this->assertSame('active', $listed->fresh()->status);
    }

    public function test_the_priest_pages_choose_poojas_with_packages(): void
    {
        $listed = $this->pooja('Zqlisted Homam');
        $this->get(route('admin.verifications.pujaris.create'))->assertOk()->assertSee('Zqlisted Homam')->assertDontSee('style="', false);

        $email = 'zq-' . Str::lower(Str::random(8)) . '@example.test';
        $form = ['name' => 'Zqnew', 'display_name' => 'Zqnew', 'email' => $email, 'experience_years' => 5, 'verification_status' => 'approved', 'is_active' => 1, 'poojas_shown' => 1];
        $this->post(route('admin.verifications.pujaris.store'), $form + ['services' => [$this->row((string) $listed->id, [['price' => '0']])]])->assertSessionHasErrors('services.0.packages.0.price');
        $this->post(route('admin.verifications.pujaris.store'), $form + ['services' => [$this->row((string) $listed->id, [['price' => '1000'], ['type' => 'premium', 'price' => '2000', 'discount' => '1800']])]])->assertSessionHasNoErrors();
        $priest = PujariProfile::query()->whereHas('user', fn ($q) => $q->where('email', $email))->sole();
        $service = $priest->services()->sole();
        $this->assertSame([$listed->id, 2], [$service->pooja_id, $service->packages()->count()]);

        $this->get(route('admin.verifications.pujaris.edit', $priest))->assertOk()->assertSee('value="1800"', false)->assertDontSee('style="', false);
        $this->get(route('admin.verifications.pujaris.services.index', $priest))->assertRedirect(route('admin.verifications.pujaris.edit', $priest) . '#poojas');

        // The priest asks for a pooja while this page is open: saving the page does not remove it.
        $this->asked('Zqmeanwhile', $priest);
        $this->put(route('admin.verifications.pujaris.update', $priest), $this->profile($priest, [
            $this->row((string) $listed->id, [['price' => '1500']], ['id' => $service->id, 'active' => '0', 'description' => 'At home only']), $this->row('new:Zqtyped Pooja'),
        ], [$service->id]))->assertSessionHasNoErrors()->assertSessionHas('success', fn ($text) => str_contains($text, 'Zqtyped Pooja'));
        $this->assertSame([1500.0, false, 'At home only', 1], [(float) $service->fresh()->price, $service->fresh()->is_active, $service->fresh()->description, $service->packages()->count()]);
        $this->assertSame(3, $priest->services()->count());
        $this->get(route('admin.verifications.pujaris.show', $priest))->assertOk()->assertSee('New pooja, approve it');

        // Taken away; and an older open page without the poojas changes nothing.
        $this->put(route('admin.verifications.pujaris.update', $priest), array_diff_key($this->profile($priest, []), ['poojas_shown' => 1]));
        $this->assertSame(3, $priest->services()->count());
        $this->put(route('admin.verifications.pujaris.update', $priest), $this->profile($priest, [], [$service->id]))->assertSessionHasNoErrors();
        $this->assertNull($service->fresh());
    }

    public function test_changes_with_packages_are_shown_and_saved(): void
    {
        $listed = $this->pooja('Zqlisted Homam');
        $priest = $this->priest();
        PriestPoojas::save($priest, PriestPoojas::values(PriestPoojas::tidy([$this->row((string) $listed->id)])));
        $service = $priest->services()->sole();
        $rows = PriestPoojas::values(PriestPoojas::tidy([$this->row((string) $listed->id, [['price' => '1000', 'discount' => '900'], ['type' => 'premium', 'price' => '3000', 'samagri' => '1']], ['id' => $service->id])]), $priest);

        $compare = PriestChanges::compare($priest, ['services' => ['rows' => $rows, 'removed' => []]])['services'];
        $this->assertSame(["Zqlisted Homam, 60 min\nStandard: ₹1,000"], $compare['old']);
        $this->assertSame(["Zqlisted Homam, 60 min\nStandard: ₹900 instead of ₹1,000\nPremium: ₹3,000, samagri included"], $compare['new']);
        $this->assertSame([], PriestChanges::apply($priest, ['services' => ['rows' => $rows, 'removed' => []]]));
        $this->assertSame(['Standard', 'Premium'], $service->packages()->orderBy('sort_order')->pluck('title')->all());
        $this->assertSame(900.0, (float) $service->fresh()->price);
    }

    public function test_typed_priest_poojas_are_matched_and_old_poojas_archived(): void
    {
        $listed = $this->pooja('Zqsatyanarayana Vratham');
        $old = $this->pooja('Zqdummy Pooja');
        [$one, $two] = [$this->priest('Zqone'), $this->priest('Zqtwo')];
        $save = fn ($priest, $name, $price) => $priest->services()->create(['service_name' => $name, 'price' => $price, 'duration_minutes' => 90, 'is_active' => true]);
        $a = $save($one, 'zqsatyanarayana vrathm', 2100);
        $b = $save($two, 'Zqganapati homam', 3000);
        $c = $save($one, 'ZQ GANAPATHI HOMAM', 3500);
        $d = $save($two, 'Zqganapathi homam special', 9);

        $this->get(route('admin.priest-poojas.index'))->assertOk()->assertSee('value="Zqsatyanarayana Vratham" list', false)->assertSee('Finish step 1 first')->assertDontSee('style="', false);

        // A priest who is not on the website does not hold up step 2.
        $hidden = $this->priest('Zqhidden');
        $hidden->update(['verification_status' => 'pending']);
        $save($hidden, 'Zqwaiting pooja', 5);
        $this->get(route('admin.priest-poojas.index'))->assertSee('Priest not on the website, so this can wait.');

        $row = fn ($service, $name) => ['typed' => $service->service_name, 'use' => 1, 'name' => $name, 'category' => $this->category];
        $this->post(route('admin.priest-poojas.link'), ['rows' => [$row($a, '')]])->assertSessionHasErrors('rows.0.name');
        $this->post(route('admin.priest-poojas.link'), ['rows' => [['use' => null] + $row($a, 'X')]])->assertSessionHasNoErrors()->assertSessionHas('error');
        $this->post(route('admin.priest-poojas.link'), ['rows' => [$row($a, 'Zqsatyanarayana Vratham'), $row($b, 'Zqganapathi Homam'), $row($c, 'zqganapathi homam'), $row($d, 'Zqganapathi Homam')]])
            ->assertSessionHasNoErrors()->assertSessionHas('success')->assertSessionHas('error', fn ($text) => str_contains($text, 'Zqtwo'));

        $new = Pooja::query()->where('name', 'Zqganapathi Homam')->sole();
        $this->assertSame(['active', true, $this->category], [$new->status, $new->is_active, $new->pooja_category_id]);
        $this->assertSame([$listed->id, 2100.0, 'Zqsatyanarayana Vratham'], [$a->fresh()->pooja_id, (float) $a->fresh()->price, $a->fresh()->service_name]);
        $this->assertSame([$new->id, $new->id, null], [$b->fresh()->pooja_id, $c->fresh()->pooja_id, $d->fresh()->pooja_id]);
        $this->assertSame([3000.0, 3500.0], [(float) $b->fresh()->price, (float) $c->fresh()->price]);

        // Only poojas without a priest can be archived.
        $d->delete();
        $this->get(route('admin.priest-poojas.index'))->assertDontSee('Finish step 1 first')->assertSee('Zqdummy Pooja');
        $this->post(route('admin.priest-poojas.archive'), ['poojas' => [$old->id, $new->id]])->assertSessionHas('success');
        $this->assertSoftDeleted($old);
        $this->assertNotSoftDeleted($new);
    }
}
