<?php

namespace Tests\Feature;

use App\Models\Pooja;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Benefits, instructions and the samagri checklist typed in the pooja form
 * reach the columns/table the website's pooja details page reads.
 */
class PoojaDetailsAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Pooja Admin', 'email' => 'pooja-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        if (! DB::table('currencies')->where('code', 'INR')->exists()) {
            DB::table('currencies')->insert(['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->categoryId = DB::table('pooja_categories')->insertGetId([
            'category_code' => 'PA' . Str::upper(Str::random(6)), 'name' => 'Admin Test', 'slug' => 'admin-test-' . Str::lower(Str::random(5)),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function payload(string $name, array $samagri): array
    {
        return [
            'name' => $name,
            'pooja_category_id' => $this->categoryId,
            'short_description' => 'Short',
            'description' => 'Long',
            'status' => 'active',
            'significance' => "Peace\nProsperity",
            'procedure' => "Sankalpam\nHomam",
            'instructions' => 'Wear traditional clothes',
            'samagri_list' => $samagri,
            'pricings' => [['title' => 'Standard', 'price' => 501, 'special_price' => 451]],
        ];
    }

    public function test_form_limits_give_messages_instead_of_errors(): void
    {
        $this->actingAs($this->admin);
        $base = $this->payload('Limits ' . Str::random(5), []);
        $send = fn (array $change) => $this->post(route('admin.poojas.store'), array_replace_recursive($base, $change));

        $send(['pricings' => [['special_price' => 600]]])->assertSessionHasErrors('pricings.0.special_price');
        $send(['pricings' => [['price' => 0, 'special_price' => null]]])->assertSessionHasErrors('pricings.0.price');
        $send(['pricings' => [1 => ['title' => 'standard', 'price' => 900]]])->assertSessionHasErrors('pricings.1.title');
        $this->post(route('admin.pooja-categories.store'), ['name' => str_repeat('a', 151)])->assertSessionHasErrors('name');
        $this->post(route('admin.gods.store'), ['name' => str_repeat('a', 151), 'is_active' => 1])->assertSessionHasErrors('name');
        $this->assertFalse(Pooja::query()->where('name', $base['name'])->exists());

        // A pooja has no time of its own: a form left open from before cannot set one.
        $send(['duration_minutes' => 75])->assertSessionHasNoErrors();
        $pooja = Pooja::query()->where('name', $base['name'])->sole();
        $this->assertNull($pooja->duration_minutes);
        foreach ([route('admin.poojas.create'), route('admin.poojas.edit', $pooja)] as $url) {
            $this->get($url)->assertOk()->assertSee('Time needed')->assertDontSee('name="duration_minutes"', false);
        }
    }

    public function test_priests_who_perform_the_pooja_can_be_ticked(): void
    {
        $this->actingAs($this->admin);
        $priest = function (string $name, bool $active = true): int {
            $user = User::query()->forceCreate(['name' => $name, 'email' => Str::lower(Str::random(12)) . '@example.test', 'password' => bcrypt('x'), 'status' => 'active']);

            return DB::table('pujari_profiles')->insertGetId(['user_id' => $user->id, 'pujari_number' => 'PJR-' . Str::upper(Str::random(8)), 'display_name' => $name,
                'profile_status' => 'active', 'verification_status' => 'approved', 'is_active' => $active, 'created_at' => now(), 'updated_at' => now()]);
        };
        [$one, $two, $off] = [$priest('Tick One'), $priest('Tick Two'), $priest('Tick Off', false)];
        DB::table('pujari_services')->insert(['pujari_profile_id' => $one, 'service_name' => 'Tick Homam', 'price' => 100, 'duration_minutes' => 60, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $ticked = fn (Pooja $pooja) => $pooja->priests()->orderBy('pujari_profiles.id')->pluck('pujari_profiles.id')->all();

        $this->get(route('admin.poojas.create'))->assertOk()->assertSee('Priests who perform this pooja')->assertSee('Tick One')->assertSee('Tick Homam')->assertDontSee('Tick Off');
        $name = 'Tick Pooja ' . Str::random(5);
        $payload = $this->payload($name, []) + ['priests_shown' => 1];
        $this->post(route('admin.poojas.store'), $payload + ['priest_ids' => [$one, $two]])->assertSessionHasNoErrors();
        $pooja = Pooja::query()->where('name', $name)->firstOrFail();
        $this->assertSame([$one, $two], $ticked($pooja));
        $this->get(route('admin.poojas.index', ['search' => $name]))->assertOk()->assertSee('2 priests');

        // A ticked priest who is switched off stays in the form, so saving does not lose the tick.
        $pooja->priests()->sync([$one, $off]);
        $this->get(route('admin.poojas.edit', $pooja))->assertOk()->assertSee('id="priest_' . $one . '" checked', false)
            ->assertDontSee('id="priest_' . $two . '" checked', false)->assertSee('Tick Off')->assertSee('(not on the website now)');
        $this->get(route('admin.poojas.index', ['search' => $name]))->assertSee('1 priest');

        // A form that did not show the ticks leaves them alone; one that did can clear them.
        $this->put(route('admin.poojas.update', $pooja), $this->payload($name, []))->assertSessionHasNoErrors();
        $this->assertSame([$one, $off], $ticked($pooja));
        $this->put(route('admin.poojas.update', $pooja), $payload + ['priest_ids' => [999999999]])->assertSessionHasErrors('priest_ids.0');
        $this->put(route('admin.poojas.update', $pooja), $payload)->assertSessionHasNoErrors();
        $this->assertSame([], $ticked($pooja));
        $this->get(route('admin.poojas.index', ['search' => $name]))->assertSee('No priests ticked');
    }

    public function test_renaming_keeps_the_page_address_and_the_package(): void
    {
        $this->actingAs($this->admin);
        $name = 'Rename Homam ' . Str::random(5);
        $this->post(route('admin.poojas.store'), $this->payload($name, []))->assertSessionHasNoErrors();
        $pooja = Pooja::query()->where('name', $name)->firstOrFail();
        $tierId = $pooja->pricings()->value('id');

        $change = $this->payload($name . ' New', []);
        $change['pricings'] = [['id' => $tierId, 'title' => 'Silver Package', 'price' => 700]];
        $this->put(route('admin.poojas.update', $pooja), $change)->assertSessionHasNoErrors();

        $this->assertSame($pooja->slug, $pooja->fresh()->slug);
        $this->assertSame([$tierId => 'silver-package'], $pooja->pricings()->pluck('pricing_type', 'id')->all());
        $this->get(route('admin.poojas.edit', $pooja))->assertOk()->assertSee('value="Silver Package"', false);

        $category = \App\Models\PoojaCategory::query()->findOrFail($this->categoryId);
        $this->put(route('admin.pooja-categories.update', $category), ['name' => 'Renamed ' . Str::random(5)])->assertSessionHasNoErrors();
        $this->assertSame($category->slug, $category->fresh()->slug);
    }

    public function test_edit_form_lists_the_default_package_first(): void
    {
        $this->actingAs($this->admin);
        $name = 'Order Homam ' . Str::random(5);
        $this->post(route('admin.poojas.store'), $this->payload($name, []));
        $pooja = Pooja::query()->where('name', $name)->firstOrFail();
        $change = $this->payload($name, []);
        array_unshift($change['pricings'], ['title' => 'Premium', 'price' => 900]);
        $this->put(route('admin.poojas.update', $pooja), $change)->assertSessionHasNoErrors();

        // Premium was added later but is the default now, so it stays on top.
        $this->get(route('admin.poojas.edit', $pooja))->assertOk()->assertSeeInOrder(['value="Premium"', 'value="Standard"'], false);
    }

    public function test_pooja_list_filters_and_shows_the_payable_price(): void
    {
        $this->actingAs($this->admin);
        $tag = Str::random(6);
        $this->post(route('admin.poojas.store'), ['status' => 'inactive'] + $this->payload("Hidden {$tag}", []));
        $this->post(route('admin.poojas.store'), ['is_popular' => 1] + $this->payload("Shown {$tag}", []));

        $this->get(route('admin.poojas.index', ['search' => $tag, 'status' => 'active']))->assertOk()
            ->assertSee("Shown {$tag}")->assertDontSee("Hidden {$tag}")
            ->assertSeeInOrder(['fw-semibold text-nowrap', '₹451.00', '<s class', '₹501.00'], false);
        $this->get(route('admin.poojas.index', ['search' => $tag, 'filter_type' => 'popular']))->assertSee("Shown {$tag}")->assertDontSee("Hidden {$tag}");
    }

    public function test_photos_are_saved_by_real_type_and_removed_with_the_gallery_choice(): void
    {
        $this->actingAs($this->admin);
        $name = 'Photo Homam ' . Str::random(5);
        $files = [];

        try {
            $this->post(route('admin.poojas.store'), $this->payload($name, []) + [
                'primary_image' => \Illuminate\Http\UploadedFile::fake()->image('cover.png', 40, 30),
                'gallery_images' => [\Illuminate\Http\UploadedFile::fake()->image('one.jpg', 40, 30)],
            ])->assertSessionHasNoErrors();

            $pooja = Pooja::query()->where('name', $name)->firstOrFail();
            $files = $pooja->media()->pluck('file_path', 'id')->map(fn ($path) => public_path($path))->all();
            $this->assertCount(2, $files);
            foreach ($files as $file) {
                $this->assertFileExists($file);
            }

            $gallery = $pooja->media()->where('is_featured', false)->value('id');
            $this->put(route('admin.poojas.update', $pooja), $this->payload($name, []) + ['delete_media_ids' => [$gallery]])->assertSessionHasNoErrors();
            $this->assertFileDoesNotExist($files[$gallery]);
            $this->assertSame(1, $pooja->media()->count());
        } finally {
            \Illuminate\Support\Facades\File::delete($files);
        }
    }

    public function test_create_and_update_store_details_and_samagri(): void
    {
        $name = 'Admin Homam ' . Str::random(5);

        $this->actingAs($this->admin)
            ->post(route('admin.poojas.store'), $this->payload($name, ['Ghee', ' ', 'Flowers']))
            ->assertRedirect();

        $pooja = Pooja::query()->where('name', $name)->firstOrFail();
        $detail = DB::table('pooja_details')->where('pooja_id', $pooja->id)->first();

        $this->assertSame("Peace\nProsperity", $detail->benefits);
        $this->assertSame("Sankalpam\nHomam", $detail->procedure);
        $this->assertSame('Wear traditional clothes', $detail->special_instructions);
        $this->assertSame(['Ghee', 'Flowers'], DB::table('pooja_requirements')->where('pooja_id', $pooja->id)->whereNull('deleted_at')->orderBy('sort_order')->pluck('name')->all());

        $this->actingAs($this->admin)
            ->put(route('admin.poojas.update', $pooja), $this->payload($name, ['Camphor']))
            ->assertRedirect();

        $this->assertSame(['Camphor'], DB::table('pooja_requirements')->where('pooja_id', $pooja->id)->whereNull('deleted_at')->pluck('name')->all());

        $this->actingAs($this->admin)
            ->get(route('admin.poojas.edit', $pooja))
            ->assertOk()
            ->assertSee('Peace')
            ->assertSee('Wear traditional clothes')
            ->assertSee('value="Camphor"', false);
    }
}
