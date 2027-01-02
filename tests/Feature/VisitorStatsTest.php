<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Website visitors block on the dashboard. Google is always faked here. */
class VisitorStatsTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Visitors Admin', 'email' => 'visitors-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        $this->keyFile = tempnam(sys_get_temp_dir(), 'ga4');
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    private function connect(): void
    {
        // A throwaway key made for this test run.
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $config = base_path('tests/openssl.cnf');
        $key = openssl_pkey_new($options + ['config' => $config]);
        openssl_pkey_export($key, $pem, null, ['config' => $config]);
        file_put_contents($this->keyFile, json_encode(['client_email' => 'reader@example.test', 'private_key' => $pem]));

        config([
            'services.google_analytics.property_id' => '123456789',
            'services.google_analytics.credentials' => $this->keyFile,
        ]);
    }

    private function row(array $dimensions, array $metrics): array
    {
        $cells = fn (array $values) => array_map(fn ($value) => ['value' => (string) $value], $values);

        return ['dimensionValues' => $cells($dimensions), 'metricValues' => $cells($metrics)];
    }

    private function fakeGoogle(): void
    {
        $today = Carbon::now('Asia/Kolkata');

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-token', 'expires_in' => 3600]),
            '*:runRealtimeReport' => Http::response(['rows' => [$this->row(['half_hour'], [9]), $this->row(['now'], [4])]]),
            '*:batchRunReports' => Http::sequence()
                ->push(['reports' => [
                    ['rows' => [$this->row(['month'], [1234, 5678]), $this->row(['today'], [41, 97])]],
                    ['rows' => [$this->row([$today->format('Ymd')], [41])]],
                    ['rows' => [$this->row([$today->format('Ym')], [1234])]],
                ]])
                ->push(['reports' => [
                    ['rows' => [$this->row(['/'], [300]), $this->row(['/poojas/<b>x</b>'], [120])]],
                    ['rows' => [$this->row(['Hyderabad', 'India'], [80]), $this->row(['Dallas', 'United States'], [7]), $this->row(['(not set)', 'India'], [3])]],
                    ['rows' => [$this->row(['mobile'], [900])]],
                    ['rows' => [$this->row(['google'], [500]), $this->row(['(direct)'], [200])]],
                ]]),
        ]);
    }

    public function test_only_admins_can_see_visitor_numbers(): void
    {
        $this->get(route('admin.dashboard.visitors'))->assertRedirect();
        $this->get(route('admin.dashboard.visitors.online'))->assertRedirect();
    }

    public function test_dashboard_opens_without_calling_google(): void
    {
        $this->connect();
        Http::fake();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Website Visitors')->assertSee(route('admin.dashboard.visitors'), false);

        Http::assertNothingSent();
    }

    public function test_it_explains_the_missing_setup(): void
    {
        config(['services.google_analytics.property_id' => null]);

        $this->actingAs($this->admin)->get(route('admin.dashboard.visitors'))
            ->assertOk()->assertSee('Google Analytics is not connected yet');
    }

    public function test_it_shows_the_numbers_and_reuses_them(): void
    {
        $this->connect();
        $this->fakeGoogle();

        $this->actingAs($this->admin)->get(route('admin.dashboard.visitors'))
            ->assertOk()
            ->assertSeeInOrder(['Online now', '4', 'visitors', 'Today', '41', 'visitors', '97 page views', 'Last 30 days', '1,234', 'visitors', '5,678 page views'])
            ->assertSee('Home page')
            ->assertSee('/poojas/&lt;b&gt;x&lt;/b&gt;', false)
            ->assertSee('Dallas, United States')
            ->assertSee('Unknown city')
            ->assertSee('Mobile')
            ->assertSee('Direct (typed or saved link)')
            ->assertDontSee('style="', false);

        // One token, two report batches and one realtime call; the second visit uses the saved results.
        Http::assertSentCount(4);
        $this->actingAs($this->admin)->get(route('admin.dashboard.visitors'))->assertOk()->assertSee('1,234');
        $this->actingAs($this->admin)->getJson(route('admin.dashboard.visitors.online'))->assertExactJson(['now' => 4, 'half_hour' => 9]);
        Http::assertSentCount(4);
    }

    public function test_a_google_error_does_not_break_the_page_or_hammer_google(): void
    {
        $this->connect();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-token']),
            'analyticsdata.googleapis.com/*' => Http::response(['error' => ['message' => 'denied']], 403),
        ]);

        $this->actingAs($this->admin)->get(route('admin.dashboard.visitors'))->assertOk()->assertSee('could not be loaded from Google');
        Http::assertSentCount(3);
        $this->actingAs($this->admin)->get(route('admin.dashboard.visitors'))->assertOk();
        Http::assertSentCount(3);
    }
}
