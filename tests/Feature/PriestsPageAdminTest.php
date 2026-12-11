<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdminPriestsPageController;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Priests page content screen (texts and banner image of the website's /priests page).
 * Runs on the local test database inside a transaction; uploads go to a temporary folder.
 */
class PriestsPageAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $imageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Priests Page Admin', 'email' => 'priests-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        $this->imageRoot = storage_path('framework/testing/priests-images-' . Str::random(6));
        config(['store.frontend_public_path' => $this->imageRoot]);

        SystemSetting::query()->where('group', AdminPriestsPageController::GROUP)->delete();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->imageRoot);
        parent::tearDown();
    }

    private function fields(): array
    {
        $fields = [];
        foreach (AdminPriestsPageController::FIELDS as $key => $field) {
            $fields[str_replace('priests_page.', '', $key)] = $field[2];
        }

        return $fields;
    }

    public function test_screen_needs_an_admin(): void
    {
        $this->get(route('admin.priests-page.edit'))->assertRedirect();
        $this->put(route('admin.priests-page.update'), $this->fields())->assertRedirect();
        $this->assertSame(0, SystemSetting::query()->where('group', 'priests_page')->count());
    }

    public function test_screen_shows_the_defaults(): void
    {
        $this->actingAs($this->admin)->get(route('admin.priests-page.edit'))
            ->assertOk()
            ->assertSee('Priests Page')
            ->assertSee('Find the right priest for')
            ->assertSee('Currently using the default image.');
    }

    public function test_texts_and_banner_image_are_saved_and_removed(): void
    {
        $fields = ['hero_title' => 'Book Vedic Pandits', 'hero_highlight' => ''] + $this->fields();

        $this->actingAs($this->admin)->put(route('admin.priests-page.update'), $fields + [
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 1600, 1200),
        ])->assertRedirect(route('admin.priests-page.edit'));

        $this->assertSame('Book Vedic Pandits', SystemSetting::query()->where('key', 'priests_page.hero_title')->value('value'));
        $this->assertSame('', SystemSetting::query()->where('key', 'priests_page.hero_highlight')->value('value'));
        $this->assertSame(count(AdminPriestsPageController::FIELDS) + 1, SystemSetting::query()->where('group', 'priests_page')->count());

        $path = SystemSetting::query()->where('key', 'priests_page.hero_image')->value('value');
        $this->assertStringStartsWith('images/priests-page/hero-', $path);
        $this->assertFileExists($this->imageRoot . '/' . $path);

        $this->actingAs($this->admin)->put(route('admin.priests-page.update'), $fields + ['remove_hero_image' => '1'])
            ->assertRedirect(route('admin.priests-page.edit'));
        $this->assertNull(SystemSetting::query()->where('key', 'priests_page.hero_image')->value('value'));
        $this->assertFileDoesNotExist($this->imageRoot . '/' . $path);
    }

    public function test_required_texts_are_validated(): void
    {
        $this->actingAs($this->admin)->put(route('admin.priests-page.update'), ['hero_title' => '', 'step_2_text' => str_repeat('x', 201)] + $this->fields())
            ->assertSessionHasErrors(['hero_title', 'step_2_text']);
        $this->assertSame(0, SystemSetting::query()->where('group', 'priests_page')->count());
    }
}
