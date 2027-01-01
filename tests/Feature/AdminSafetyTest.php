<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\WebpPhoto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminSafetyTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(string $status = 'active'): User
    {
        $admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'safe-' . Str::random(8) . '@example.test', 'password' => bcrypt('Secret#12345'), 'status' => $status]);
        $admin->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true])->id);

        return $admin;
    }

    public function test_a_switched_off_admin_cannot_enter(): void
    {
        $this->actingAs($this->admin())->get(route('admin.horoscopes.index'))->assertOk();

        $response = $this->actingAs($this->admin('inactive'))->get(route('admin.horoscopes.index'));
        $this->assertNotSame(200, $response->getStatusCode());
    }

    public function test_pages_send_the_security_headers(): void
    {
        $response = $this->get('https://localhost' . route('admin.login', [], false));

        $response->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_the_horoscope_page_does_not_ask_the_database_for_each_day(): void
    {
        $this->actingAs($this->admin());
        DB::enableQueryLog();
        $this->get(route('admin.horoscopes.index'))->assertOk();

        $this->assertLessThanOrEqual(3, collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'daily_horoscopes'))->count());
    }

    public function test_uploaded_photos_are_made_small(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pg-photo-' . Str::random(8);
        File::makeDirectory($directory);

        try {
            $name = WebpPhoto::save(UploadedFile::fake()->image('wide.jpg', 2400, 1200), $directory, 'photo', 1000);
            [$width, $height, $type] = getimagesize($directory . DIRECTORY_SEPARATOR . $name);

            $this->assertSame(['photo.webp', 1000, 500, IMAGETYPE_WEBP], [$name, $width, $height, $type]);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
