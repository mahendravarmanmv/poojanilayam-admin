<?php

namespace Tests\Feature;

use App\Mail\BookingNoticeMail;
use App\Models\Booking;
use App\Models\BookingMeeting;
use App\Models\GoogleMeetConnection;
use App\Models\PriestBooking;
use App\Models\Role;
use App\Models\User;
use App\Services\Meetings\BookingMeetings;
use App\Services\Meetings\GoogleMeet;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Settings, Google Meet, and the link of a booking in the admin. Google is always faked here. */
class GoogleMeetAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $poojaId;

    private string $mode = 'ok';

    private array $tokens;

    private int $made = 0;

    private array $revoked = [];

    private string $logged = '';

    protected function setUp(): void
    {
        parent::setUp();
        GoogleMeetConnection::query()->delete();
        BookingMeeting::query()->delete();
        config(['store.frontend_url' => 'https://poojago.com', 'services.google_meet' => ['client_id' => 'meet-client', 'client_secret' => 'meet-secret']]);
        Mail::fake();
        Log::listen(function ($log) {
            $this->logged .= $log->message . json_encode($log->context);
        });

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->findOrFail($this->user('Meet Admin', 'meet-admin@example.test'));
        $this->admin->roles()->attach($role->id);
        $this->actingAs($this->admin);
        $this->poojaId = DB::table('poojas')->insertGetId(['pooja_code' => 'GM' . Str::upper(Str::random(8)), 'name' => 'Meet Homam', 'slug' => 'meet-' . Str::lower(Str::random(8)),
            'duration_minutes' => 90, 'status' => 'active', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->tokens = $this->goodTokens();
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if ($this->mode === 'timeout') {
                throw new ConnectionException('SECRET-DETAIL');
            }
            if (str_contains($request->url(), '/revoke')) {
                $this->revoked[] = $request['token'];

                return Http::response([], 200);
            }
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return match (true) {
                    $this->mode === 'invalid_grant' => Http::response(['error' => 'invalid_grant', 'error_description' => 'SECRET-DETAIL'], 400),
                    $request['grant_type'] === 'authorization_code' => Http::response($this->tokens),
                    default => Http::response(['access_token' => 'SECRET-ACCESS']),
                };
            }

            $this->made++;

            return $this->mode === 'down' ? Http::response('SECRET-DETAIL', 503)
                : Http::response(['name' => 'spaces/A' . $this->made, 'meetingUri' => 'https://meet.google.com/adm-link-' . $this->made]);
        });
    }

    private function goodTokens(string $email = 'meet@example.test'): array
    {
        return ['access_token' => 'SECRET-ACCESS', 'refresh_token' => 'SECRET-REFRESH', 'scope' => 'openid https://www.googleapis.com/auth/userinfo.email ' . GoogleMeet::SCOPE,
            'id_token' => 'x.' . rtrim(strtr(base64_encode(json_encode(['aud' => 'meet-client', 'email' => $email])), '+/', '-_'), '=') . '.x'];
    }

    private function user(string $name, ?string $email): int
    {
        return User::query()->forceCreate(['name' => $name, 'email' => $email, 'mobile' => '9' . random_int(100000000, 999999999), 'password' => bcrypt('x'), 'status' => 'active'])->id;
    }

    private function priest(string $name, string $email): int
    {
        return DB::table('pujari_profiles')->insertGetId(['user_id' => $this->user($name, $email), 'pujari_number' => 'PJR-' . Str::upper(Str::random(8)), 'display_name' => $name,
            'experience_years' => 7, 'verification_status' => 'approved', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function booking(string $status = 'confirmed', array $attributes = []): Booking
    {
        $profileId = DB::table('customer_profiles')->insertGetId(['user_id' => $this->user('Devotee', 'devotee@example.test'), 'customer_number' => 'C-' . Str::random(10), 'created_at' => now(), 'updated_at' => now()]);
        $currencyId = DB::table('currencies')->where('code', 'INR')->value('id')
            ?? DB::table('currencies')->insertGetId(['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('bookings')->insertGetId($attributes + [
            'customer_profile_id' => $profileId, 'pooja_id' => $this->poojaId, 'currency_id' => $currencyId, 'booking_id' => 'PNB-G-' . Str::upper(Str::random(8)),
            'reference_id' => (string) Str::uuid(), 'status' => $status, 'booking_date' => now('Asia/Kolkata')->addDays(3)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:30:00',
            'devotee_name' => 'Lata Rao', 'devotee_phone' => '9812312312', 'total_amount' => 4321, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Booking::query()->findOrFail($id);
    }

    private function priestBooking(int $priestId, string $status): PriestBooking
    {
        $serviceId = DB::table('pujari_services')->insertGetId(['pujari_profile_id' => $priestId, 'service_name' => 'Meet Vratham', 'price' => 2000, 'duration_minutes' => 60, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return PriestBooking::query()->forceCreate(['booking_number' => 'PRB-G-' . strtoupper(uniqid()), 'pujari_profile_id' => $priestId, 'pujari_service_id' => $serviceId,
            'booking_date' => now('Asia/Kolkata')->addDays(3)->toDateString(), 'start_time' => '07:30:00', 'end_time' => '08:30:00', 'duration_minutes' => 60, 'first_name' => 'Ravi', 'last_name' => 'Kumar',
            'email' => 'ravi@example.test', 'mobile' => '9876543210', 'address' => '1 Temple Street', 'city' => 'Hyderabad', 'state' => 'Telangana', 'pincode' => '500001', 'service_name' => 'Meet Vratham',
            'service_amount' => 2000, 'tax_amount' => 0, 'total_amount' => 2000, 'booking_status' => $status, 'payment_status' => 'paid']);
    }

    private function connect(): GoogleMeetConnection
    {
        return app(GoogleMeet::class)->connect('code', 'https://admin.example.test/callback', $this->admin->id);
    }

    private function meeting(Booking|PriestBooking $booking): ?BookingMeeting
    {
        return BookingMeetings::find($booking);
    }

    /** The one email of this kind to this address. */
    private function mail(string $kind, string $to): BookingNoticeMail
    {
        return Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->kind === $kind && $mail->hasTo($to))->sole();
    }

    private function state(): string
    {
        $location = $this->post(route('admin.google-meet.connect'))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return $query['state'];
    }

    public function test_the_page_explains_what_is_missing(): void
    {
        $page = route('admin.google-meet.show');
        $this->get($page)->assertOk()->assertSee('Not connected')->assertSee(route('admin.google-meet.callback'))->assertDontSee('style="', false);
        $this->assertStringEndsWith('/admin/google-meet/callback', route('admin.google-meet.callback'));
        $this->get(route('admin.contact-details.edit'))->assertSee($page, false);

        config(['services.google_meet' => ['client_id' => null, 'client_secret' => null]]);
        $this->get($page)->assertOk()->assertSee('GOOGLE_MEET_CLIENT_ID')->assertDontSee('Create a test link');
        $this->post(route('admin.google-meet.connect'))->assertRedirect($page)->assertSessionHas('error');
        $this->assertNull($this->connection());
    }

    private function connection(): ?GoogleMeetConnection
    {
        return GoogleMeetConnection::query()->latest('id')->first();
    }

    public function test_only_the_admin_team_can_use_the_page_and_the_buttons(): void
    {
        $this->connect();
        $booking = $this->booking();
        $priestBooking = $this->priestBooking($this->priest('Guard Pandit', 'guard@example.test'), 'confirmed');
        $calls = [['get', route('admin.google-meet.show')], ['get', route('admin.google-meet.callback')], ['post', route('admin.google-meet.connect')], ['post', route('admin.google-meet.test')],
            ['delete', route('admin.google-meet.disconnect')], ['post', route('admin.bookings.meeting', $booking)], ['post', route('admin.priest-bookings.meeting', $priestBooking)]];

        foreach ([null, User::query()->findOrFail($this->user('Plain User', 'plain@example.test'))] as $who) {
            foreach ($calls as [$method, $url]) {
                auth()->logout();
                $who && $this->actingAs($who);
                $this->{$method}($url)->assertRedirect(route('admin.login'));
            }
        }
        $this->assertNotNull($this->connection());
        $this->assertSame(0, $this->made);

        // Changing anything needs POST or DELETE, which carry the CSRF token of the "web" group.
        $this->actingAs($this->admin);
        foreach (['admin.google-meet.test', 'admin.google-meet.connect', 'admin.google-meet.disconnect', 'admin.bookings.meeting', 'admin.priest-bookings.meeting'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            $this->assertNotContains('GET', $route->methods(), $name);
            $this->assertContains('web', $route->gatherMiddleware(), $name);
            $this->assertContains('admin', $route->gatherMiddleware(), $name);
            $this->assertContains('throttle:20,1,admin-google-meet', $route->gatherMiddleware(), $name);
        }
    }

    public function test_the_test_button_is_limited(): void
    {
        $this->connect();
        foreach (range(1, 20) as $i) {
            $this->post(route('admin.google-meet.test'))->assertRedirect();
        }
        $this->post(route('admin.google-meet.test'))->assertStatus(429);
        $this->assertSame(20, $this->made);
    }

    public function test_connecting_asks_google_for_the_right_things_and_saves_the_account(): void
    {
        $location = $this->post(route('admin.google-meet.connect'))->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(['meet-client', route('admin.google-meet.callback'), 'code', 'openid email ' . GoogleMeet::SCOPE, 'offline'],
            [$query['client_id'], $query['redirect_uri'], $query['response_type'], $query['scope'], $query['access_type']]);
        $this->assertStringContainsString('consent', $query['prompt']);
        $this->assertStringNotContainsString('secret', $location);

        $waiting = $this->booking();
        BookingMeeting::query()->create(['booking_type' => 'pooja', 'booking_id' => $waiting->id, 'status' => 'pending', 'next_attempt_at' => now()->addHours(4)]);
        $this->get(route('admin.google-meet.callback', ['state' => $query['state'], 'code' => 'the-code']))->assertRedirect(route('admin.google-meet.show'))
            ->assertSessionHas('success', fn ($text) => str_contains($text, 'meet@example.test'));
        $this->assertTrue($this->meeting($waiting)->next_attempt_at->lte(now()));

        $saved = DB::table('google_meet_connections')->sole();
        $this->assertSame('meet@example.test', $saved->account_email);
        $this->assertSame($this->admin->id, (int) $saved->connected_by);
        $this->assertStringNotContainsString('SECRET', $saved->refresh_token);
        $this->assertStringNotContainsString('refresh_token', json_encode($this->connection()));
        $this->get(route('admin.google-meet.show'))->assertSee('Connected')->assertSee('meet@example.test')->assertDontSee('SECRET')->assertDontSee('meet-secret');

        // Another account: only Connect again.
        $this->tokens = $this->goodTokens('other@example.test');
        $this->get(route('admin.google-meet.callback', ['state' => $this->state(), 'code' => 'the-code']))->assertSessionHas('success');
        $this->assertSame('other@example.test', DB::table('google_meet_connections')->sole()->account_email);
        $this->assertStringNotContainsString('SECRET', $this->logged);
    }

    public function test_the_callback_needs_the_state_of_this_admins_session_once(): void
    {
        $callback = fn (array $query) => $this->get(route('admin.google-meet.callback', $query + ['code' => 'the-code']));
        $callback(['state' => 'guess'])->assertSessionHas('error');
        $state = $this->state();
        $callback(['state' => 'guess'])->assertSessionHas('error');
        $callback(['state' => $state])->assertSessionHas('error'); // the wrong guess used it up
        $callback([])->assertSessionHas('error');
        $this->get(route('admin.google-meet.callback') . '?state[]=a&code[]=b')->assertSessionHas('error');

        $state = $this->state();
        $this->travel(16)->minutes();
        $callback(['state' => $state])->assertSessionHas('error');

        // Another admin in the same browser.
        $state = $this->state();
        $other = User::query()->findOrFail($this->user('Other Admin', 'other-admin@example.test'));
        $other->roles()->attach(Role::query()->where('slug', 'admin')->value('id'));
        $this->actingAs($other);
        $callback(['state' => $state])->assertSessionHas('error');
        $this->assertNull($this->connection());

        $state = $this->state();
        $callback(['state' => $state])->assertSessionHas('success');
        $callback(['state' => $state])->assertSessionHas('error'); // never twice
        Http::assertSentCount(1);
    }

    public function test_nothing_is_saved_without_the_meet_permission(): void
    {
        $this->connect();
        $before = $this->connection()->id;
        $try = fn (array $query = ['code' => 'the-code']) => $this->get(route('admin.google-meet.callback', $query + ['state' => $this->state()]));

        $try(['error' => 'access_denied'])->assertSessionHas('error', fn ($text) => str_contains($text, 'not allowed'));
        $this->tokens = ['scope' => 'openid email'] + $this->goodTokens();
        $try()->assertSessionHas('error', fn ($text) => str_contains($text, 'tick the box'));
        $this->tokens = ['refresh_token' => null] + $this->goodTokens();
        $try()->assertSessionHas('error', fn ($text) => str_contains($text, 'lasting permission'));
        $this->tokens = ['id_token' => 'broken'] + $this->goodTokens();
        $try()->assertSessionHas('error');
        $this->mode = 'timeout';
        $try()->assertSessionHas('error', fn ($text) => ! str_contains($text, 'SECRET'));

        $this->assertSame($before, $this->connection()->id);
        $this->assertSame(1, GoogleMeetConnection::query()->count());
        $this->assertStringNotContainsString('SECRET', $this->logged);
    }

    public function test_the_test_link_is_shown_once_and_problems_are_explained(): void
    {
        $this->connect();
        $this->followingRedirects()->post(route('admin.google-meet.test'))->assertOk()->assertSee('https://meet.google.com/adm-link-1')->assertSee('rel="noopener noreferrer"', false);
        $page = $this->get(route('admin.google-meet.show'))->assertDontSee('meet.google.com/adm');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->assertSame(0, BookingMeeting::query()->count());

        $this->mode = 'invalid_grant';
        $this->followingRedirects()->post(route('admin.google-meet.test'))->assertSee('press Connect again')->assertSee('Connect again')->assertDontSee('SECRET');
        $this->assertTrue($this->connection()->needsReconnect());
        $this->assertStringNotContainsString('meet.google.com', $this->logged);
    }

    #[DataProvider('disconnectModes')]
    public function test_disconnecting_gives_the_permission_back(string $mode): void
    {
        $this->connect();
        $this->mode = $mode;
        $this->delete(route('admin.google-meet.disconnect'))->assertSessionHas('success', fn ($text) => str_contains($text, 'did not confirm') === ($mode !== 'ok'));
        $this->assertNull($this->connection());
        $this->assertSame($mode === 'ok' ? ['SECRET-REFRESH'] : [], $this->revoked);
        $this->assertStringNotContainsString('SECRET', $this->logged);
    }

    public static function disconnectModes(): array
    {
        return [['ok'], ['timeout']];
    }

    public function test_the_first_priest_gets_the_same_link_and_another_priest_a_new_one(): void
    {
        $this->connect();
        $booking = $this->booking();
        app(BookingMeetings::class)->sync($booking);
        $link = $this->meeting($booking)->meeting_uri;
        $assign = fn (int $priest) => $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $priest])->assertSessionHasNoErrors();

        $assign($one = $this->priest('First Pandit', 'first@example.test'));
        $this->assertSame($link, $this->meeting($booking)->meeting_uri);
        foreach ([$this->mail(BookingNoticeMail::PRIEST_NEW, 'first@example.test'), $this->mail(BookingNoticeMail::DEVOTEE_PRIEST, 'devotee@example.test')] as $mail) {
            $mail->assertSeeInHtml($link)->assertSeeInText($link)->assertSeeInHtml('Join on Google Meet')->assertSeeInHtml('9:00 AM IST')->assertSeeInHtml('No Google account is needed')->assertDontSeeInHtml('This is a new link');
        }
        $this->mail(BookingNoticeMail::DEVOTEE_PRIEST, 'devotee@example.test')->assertSeeInHtml('one device')->assertSeeInText('one device');
        $this->mail(BookingNoticeMail::PRIEST_NEW, 'first@example.test')->assertDontSeeInHtml('one device');

        $assign($this->priest('Second Pandit', 'second@example.test'));
        $new = $this->meeting($booking)->meeting_uri;
        $this->assertNotSame($link, $new);
        $this->mail(BookingNoticeMail::PRIEST_NEW, 'second@example.test')->assertSeeInHtml($new)->assertDontSeeInHtml($link);
        $changed = Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->kind === BookingNoticeMail::DEVOTEE_PRIEST && $mail->changed)->sole();
        $changed->assertSeeInHtml($new)->assertSeeInHtml('This is a new link')->assertDontSeeInHtml($link);
        $this->mail(BookingNoticeMail::PRIEST_MOVED, 'first@example.test')->assertDontSeeInHtml('meet.google.com')->assertDontSeeInText('meet.google.com');
        foreach (Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->hasTo('first@example.test')) as $mail) {
            $mail->assertDontSeeInHtml($new);
        }
        $this->assertNotNull($this->meeting($booking)->customer_emailed_at);
        $this->assertNotNull($this->meeting($booking)->priest_emailed_at);
        $this->assertSame(2, $this->made);

        // "Email again" goes to the new priest only.
        $this->post(route('admin.bookings.meeting', $booking))->assertSessionHas('success');
        $this->mail(BookingNoticeMail::PRIEST_LINK, 'second@example.test')->assertSeeInHtml($new);
        $this->assertCount(0, Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->kind === BookingNoticeMail::PRIEST_LINK && $mail->hasTo('first@example.test')));
    }

    public function test_cancelling_hides_the_link_and_confirming_again_makes_a_new_one(): void
    {
        $this->connect();
        $booking = $this->booking();
        $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $this->priest('Cancel Pandit', 'cancel@example.test')]);
        $link = $this->meeting($booking)->meeting_uri;
        $status = fn (string $to) => $this->post(route('admin.bookings.status', $booking), ['status' => $to, 'reason' => 'Test'])->assertSessionHasNoErrors();

        $status('cancelled');
        $this->assertSame('cancelled', $this->meeting($booking)->status);
        $this->mail(BookingNoticeMail::DEVOTEE_CANCELLED, 'devotee@example.test')->assertDontSeeInHtml('meet.google.com');
        $this->mail(BookingNoticeMail::PRIEST_CANCELLED, 'cancel@example.test')->assertDontSeeInHtml('meet.google.com');
        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertDontSee('meet.google.com')->assertDontSee('Create link and email it');
        $this->post(route('admin.bookings.meeting', $booking))->assertSessionHas('error');

        $status('confirmed');
        $new = $this->meeting($booking)->meeting_uri;
        $this->assertNotSame($link, $new);
        $this->mail(BookingNoticeMail::DEVOTEE_RESTORED, 'devotee@example.test')->assertSeeInHtml($new)->assertSeeInHtml('This is a new link');
        Mail::sent(BookingNoticeMail::class, fn ($mail) => $mail->kind === BookingNoticeMail::PRIEST_NEW)->last()->assertSeeInHtml($new);
    }

    public function test_confirming_a_paid_booking_by_hand_tells_both_about_the_link(): void
    {
        $this->connect();
        $pooja = $this->booking('payment_received_pending_resolution');
        $this->post(route('admin.bookings.meeting', $pooja))->assertSessionHas('error');
        $this->assertNull($this->meeting($pooja));
        $this->post(route('admin.bookings.status', $pooja), ['status' => 'confirmed', 'reason' => 'Agreed by phone'])->assertSessionHasNoErrors();
        $this->mail(BookingNoticeMail::DEVOTEE_CONFIRMED, 'devotee@example.test')->assertSeeInHtml($this->meeting($pooja)->meeting_uri)->assertDontSeeInHtml('ignore that email');

        $booking = $this->priestBooking($this->priest('Review Pandit', 'review@example.test'), 'payment_review');
        $this->patch(route('admin.priest-bookings.status', $booking), ['booking_status' => 'confirmed'])->assertSessionHasNoErrors();
        $link = $this->meeting($booking)->meeting_uri;
        $this->mail(BookingNoticeMail::DEVOTEE_CONFIRMED, 'ravi@example.test')->assertSeeInHtml($link);
        $this->mail(BookingNoticeMail::PRIEST_NEW, 'review@example.test')->assertSeeInHtml($link);

        $this->patch(route('admin.priest-bookings.status', $booking), ['booking_status' => 'cancelled']);
        $this->assertSame('cancelled', $this->meeting($booking)->status);
    }

    public function test_an_upcoming_booking_can_get_its_link_by_hand(): void
    {
        $this->connect();
        $booking = $this->priestBooking($this->priest('Hand Pandit', 'hand@example.test'), 'confirmed');
        $page = route('admin.priest-bookings.show', $booking);
        $this->get($page)->assertOk()->assertSee('Create link and email it');

        $this->mode = 'down';
        $this->post(route('admin.priest-bookings.meeting', $booking))->assertRedirect($page)->assertSessionHas('error', fn ($text) => str_contains($text, 'Google did not answer'));
        $this->get($page)->assertSee('Waiting for the link');
        Mail::assertNothingSent();

        $this->mode = 'ok';
        $this->post(route('admin.priest-bookings.meeting', $booking))->assertSessionHas('success', fn ($text) => str_contains($text, 'Hand Pandit'));
        $link = $this->meeting($booking)->meeting_uri;
        $this->mail(BookingNoticeMail::DEVOTEE_LINK, 'ravi@example.test')->assertSeeInHtml($link)->assertHasSubject('Your Google Meet link: Meet Vratham, ' . $booking->booking_date->format('D, j M Y') . ', 7:30 AM IST');
        $this->mail(BookingNoticeMail::PRIEST_LINK, 'hand@example.test')->assertSeeInHtml($link);
        $shown = $this->get($page)->assertSee($link)->assertSee('Link ready')->assertSee('Email the link again')->assertDontSee('style="', false);
        $this->assertStringContainsString('no-store', $shown->headers->get('Cache-Control'));
        $this->get(route('admin.priest-bookings.index'))->assertDontSee('meet.google.com');
        $this->getJson(route('admin.search', ['q' => $booking->booking_number]))->assertOk()->assertDontSee('meet.google.com');

        // Too late: the pooja was yesterday.
        $past = $this->booking('confirmed', ['booking_date' => now('Asia/Kolkata')->subDay()->toDateString()]);
        $this->get(route('admin.bookings.show', $past))->assertOk()->assertDontSee('Create link and email it');
        $this->post(route('admin.bookings.meeting', $past))->assertSessionHas('error');
    }

    public function test_a_google_problem_never_stops_the_team(): void
    {
        $this->connect();
        foreach (['timeout', 'down', 'invalid_grant'] as $mode) {
            $this->mode = $mode;
            $booking = $this->booking();
            $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $this->priest('Calm ' . $mode, $mode . '@example.test')])->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertSame('assigned', $booking->fresh()->status);
            $this->mail(BookingNoticeMail::PRIEST_NEW, $mode . '@example.test')->assertSeeInHtml('will follow by email')->assertDontSeeInHtml('Join on Google Meet');
            DB::table('users')->where('email', 'devotee@example.test')->update(['email' => $mode . '-devotee@example.test']);
        }
        $this->assertStringNotContainsString('SECRET', $this->logged);
    }

    #[DataProvider('inactiveCases')]
    public function test_everything_works_as_before_without_google_meet(string $case): void
    {
        if ($case === 'not configured') {
            $this->connect();
            config(['services.google_meet' => ['client_id' => '', 'client_secret' => '']]);
        } elseif ($case === 'no tables') {
            DB::connection()->beforeExecuting(function (string $query) {
                if (str_contains($query, 'booking_meetings') || str_contains($query, 'google_meet_connections')) {
                    throw new QueryException('mysql', $query, [], new class extends \PDOException { protected $code = '42S02'; });
                }
            });
            $this->get(route('admin.google-meet.show'))->assertOk()->assertSee('google-meet.sql');
            $this->post(route('admin.google-meet.connect'))->assertSessionHas('error');
        }

        $booking = $this->booking('payment_received_pending_resolution');
        $this->post(route('admin.bookings.status', $booking), ['status' => 'confirmed', 'reason' => 'Test'])->assertSessionHasNoErrors();
        Mail::assertNothingSent(); // the devotee was told by phone, as today
        $this->post(route('admin.bookings.assign', $booking), ['pujari_id' => $this->priest('Plain Pandit', 'plain-priest@example.test')])->assertSessionHasNoErrors();
        $this->mail(BookingNoticeMail::PRIEST_NEW, 'plain-priest@example.test')->assertDontSeeInHtml('Google Meet')->assertDontSeeInText('Google Meet');
        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertDontSee('Create link and email it');
        $this->post(route('admin.bookings.meeting', $booking))->assertSessionHas('error');
        $this->post(route('admin.bookings.status', $booking), ['status' => 'cancelled', 'reason' => 'Test'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->made);
    }

    public static function inactiveCases(): array
    {
        return [['not configured'], ['not connected'], ['no tables']];
    }
}
