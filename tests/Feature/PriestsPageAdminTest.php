<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdminPriestsPageController;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Priests page content screen (texts of the website's /priests page).
 * Runs on the local test database inside a transaction.
 */
class PriestsPageAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Priests Page Admin', 'email' => 'priests-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        SystemSetting::query()->where('group', AdminPriestsPageController::GROUP)->delete();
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
            ->assertSee('Book a trusted priest')
            ->assertDontSee('Banner image');
    }

    public function test_texts_are_saved(): void
    {
        $fields = ['list_title' => 'Book Vedic Pandits', 'step_2_title' => 'Pick a muhurtham'] + $this->fields();

        $this->actingAs($this->admin)->put(route('admin.priests-page.update'), $fields)
            ->assertRedirect(route('admin.priests-page.edit'));

        $this->assertSame('Book Vedic Pandits', SystemSetting::query()->where('key', 'priests_page.list_title')->value('value'));
        $this->assertSame('Pick a muhurtham', SystemSetting::query()->where('key', 'priests_page.step_2_title')->value('value'));
        $this->assertSame(count(AdminPriestsPageController::FIELDS), SystemSetting::query()->where('group', 'priests_page')->count());

        $this->actingAs($this->admin)->get(route('admin.priests-page.edit'))->assertSee('Book Vedic Pandits');
    }
    public function test_required_texts_are_validated(): void
    {
        $this->actingAs($this->admin)->put(route('admin.priests-page.update'), ['list_title' => '', 'step_2_text' => str_repeat('x', 201)] + $this->fields())
            ->assertSessionHasErrors(['list_title', 'step_2_text']);
        $this->assertSame(0, SystemSetting::query()->where('group', 'priests_page')->count());
    }
}
