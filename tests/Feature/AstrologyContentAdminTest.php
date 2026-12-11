<?php

namespace Tests\Feature;

use App\Models\DailyHoroscope;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\ZodiacSign;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Astrology content screens: daily horoscopes, zodiac signs and page texts.
 * Runs on the local test database inside a transaction; uploads go to a temporary folder.
 */
class AstrologyContentAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $imageRoot;
    private string $date = '2031-03-14';

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Astrology Admin', 'email' => 'astro-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        $this->imageRoot = storage_path('framework/testing/astrology-images-' . Str::random(6));
        config(['store.frontend_public_path' => $this->imageRoot]);

        DailyHoroscope::query()->whereDate('horoscope_date', $this->date)->delete();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->imageRoot);
        parent::tearDown();
    }

    private function sign(string $slug): ZodiacSign
    {
        return ZodiacSign::query()->where('slug', $slug)->firstOrFail();
    }

    public function test_screens_need_an_admin(): void
    {
        $this->get(route('admin.horoscopes.index'))->assertRedirect();
        $this->get(route('admin.astrology-page.edit'))->assertRedirect();
    }

    public function test_index_edit_and_sign_screens_render(): void
    {
        $this->actingAs($this->admin)->get(route('admin.horoscopes.index', ['month' => '2031-03']))
            ->assertOk()->assertSee('March 2031')->assertSee('14 Mar 2031');

        $this->actingAs($this->admin)->get(route('admin.horoscopes.edit', $this->date))
            ->assertOk()->assertSee('Horoscope for 14 March 2031')->assertSee('Aries')->assertSee('Pisces');

        $this->actingAs($this->admin)->get(route('admin.zodiac-signs.index'))
            ->assertOk()->assertSee('Mesha')->assertSee('Meena');

        $this->actingAs($this->admin)->get(route('admin.horoscopes.edit', '2031-02-30'))->assertNotFound();
    }

    public function test_saving_a_date_creates_updates_and_clears_entries(): void
    {
        $aries = $this->sign('aries');
        $leo = $this->sign('leo');

        $this->actingAs($this->admin)->put(route('admin.horoscopes.update', $this->date), [
            'entries' => [
                $aries->id => ['summary' => 'Aries test line', 'rating' => '4.5', 'love' => 'Love test', 'lucky_color' => 'Red', 'status' => 'published'],
                $leo->id => ['summary' => 'Leo draft line', 'status' => 'draft'],
            ],
        ])->assertRedirect(route('admin.horoscopes.edit', $this->date))->assertSessionHas('success');

        $entry = DailyHoroscope::query()->where('zodiac_sign_id', $aries->id)->whereDate('horoscope_date', $this->date)->first();
        $this->assertSame('Aries test line', $entry->summary);
        $this->assertSame(4.5, $entry->rating);
        $this->assertSame('Red', $entry->lucky_color);
        $this->assertSame('draft', DailyHoroscope::query()->where('zodiac_sign_id', $leo->id)->whereDate('horoscope_date', $this->date)->value('status'));

        // Edit Aries, clear Leo; "save and next" moves to the following day.
        $this->actingAs($this->admin)->put(route('admin.horoscopes.update', $this->date), [
            'after_save' => 'next',
            'entries' => [
                $aries->id => ['summary' => 'Aries changed', 'status' => 'published'],
                $leo->id => ['summary' => ''],
            ],
        ])->assertRedirect(route('admin.horoscopes.edit', '2031-03-15'));

        $this->assertSame(1, DailyHoroscope::query()->whereDate('horoscope_date', $this->date)->count());
        $this->assertSame('Aries changed', DailyHoroscope::query()->whereDate('horoscope_date', $this->date)->value('summary'));
        $this->assertNull(DailyHoroscope::query()->whereDate('horoscope_date', $this->date)->value('love'));
    }

    public function test_details_without_a_summary_are_rejected(): void
    {
        $aries = $this->sign('aries');

        $this->actingAs($this->admin)->from(route('admin.horoscopes.edit', $this->date))
            ->put(route('admin.horoscopes.update', $this->date), [
                'entries' => [$aries->id => ['summary' => '', 'love' => 'Only love text']],
            ])
            ->assertRedirect(route('admin.horoscopes.edit', $this->date))
            ->assertSessionHasErrors("entries.{$aries->id}.summary");

        $this->actingAs($this->admin)->put(route('admin.horoscopes.update', $this->date), [
            'entries' => [$aries->id => ['summary' => 'x', 'rating' => '7']],
        ])->assertSessionHasErrors("entries.{$aries->id}.rating");

        $this->assertSame(0, DailyHoroscope::query()->whereDate('horoscope_date', $this->date)->count());
    }

    public function test_copy_from_prefills_and_delete_removes_a_date(): void
    {
        $aries = $this->sign('aries');
        DailyHoroscope::query()->create([
            'zodiac_sign_id' => $aries->id, 'horoscope_date' => '2031-03-13', 'summary' => 'Copied source line', 'status' => 'published',
        ]);

        $this->actingAs($this->admin)->get(route('admin.horoscopes.edit', ['date' => $this->date, 'copy_from' => '2031-03-13']))
            ->assertOk()->assertSee('Copied source line');
        $this->assertSame(0, DailyHoroscope::query()->whereDate('horoscope_date', $this->date)->count());

        $this->actingAs($this->admin)->delete(route('admin.horoscopes.destroy', '2031-03-13'))
            ->assertRedirect(route('admin.horoscopes.index', ['month' => '2031-03']));
        $this->assertSame(0, DailyHoroscope::query()->whereDate('horoscope_date', '2031-03-13')->count());
    }

    public function test_zodiac_sign_can_be_edited(): void
    {
        $aries = $this->sign('aries');

        $this->actingAs($this->admin)->put(route('admin.zodiac-signs.update', $aries), [
            'name' => 'Mesha', 'english_name' => 'Aries', 'symbol' => '♈', 'date_range' => 'Mar 21 – Apr 19',
            'element' => 'Fire', 'ruling_planet' => 'Mars', 'description' => 'Test about text',
            'status' => 'active', 'sort_order' => 1,
        ])->assertRedirect(route('admin.zodiac-signs.index'));

        $this->assertSame('Test about text', $aries->fresh()->description);
        $this->assertSame('aries', $aries->fresh()->slug);
    }

    public function test_page_content_and_hero_image_are_saved(): void
    {
        $fields = [];
        foreach (\App\Http\Controllers\Admin\AdminAstrologyPageController::FIELDS as $key => $field) {
            $fields[str_replace('astrology.', '', $key)] = $field[2];
        }
        $fields['hero_title'] = 'Rashiphal Test';

        $this->actingAs($this->admin)->put(route('admin.astrology-page.update'), $fields + [
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 1600, 600),
        ])->assertRedirect(route('admin.astrology-page.edit'));

        $this->assertSame('Rashiphal Test', SystemSetting::query()->where('key', 'astrology.hero_title')->value('value'));
        $path = SystemSetting::query()->where('key', 'astrology.hero_image')->value('value');
        $this->assertStringStartsWith('images/astrology/hero-', $path);
        $this->assertFileExists($this->imageRoot . '/' . $path);

        // Going back to the default image removes the uploaded file.
        $this->actingAs($this->admin)->put(route('admin.astrology-page.update'), $fields + ['remove_hero_image' => '1'])
            ->assertRedirect(route('admin.astrology-page.edit'));
        $this->assertNull(SystemSetting::query()->where('key', 'astrology.hero_image')->value('value'));
        $this->assertFileDoesNotExist($this->imageRoot . '/' . $path);

        $this->actingAs($this->admin)->put(route('admin.astrology-page.update'), ['hero_title' => ''] + $fields)
            ->assertSessionHasErrors('hero_title');
    }
}
