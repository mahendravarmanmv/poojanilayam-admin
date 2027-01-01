<?php

namespace App\Services\Meetings;

use App\Models\GoogleMeetConnection;
use Illuminate\Database\QueryException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Talks to Google Meet for the account connected in the admin (Settings, Google Meet).
 * Same file in the website and the admin: change both together.
 *
 * The refresh token is encrypted with a key made from GOOGLE_MEET_CLIENT_SECRET, because the two
 * sites have different APP_KEYs. Nothing here logs a token, secret or link.
 */
class GoogleMeet
{
    public const SCOPE = 'https://www.googleapis.com/auth/meetings.space.created';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    public static function configured(): bool
    {
        return filled(config('services.google_meet.client_id')) && filled(config('services.google_meet.client_secret'));
    }

    /** The connected account, or null: not configured, not connected, or the tables are not there yet. */
    public static function connection(): ?GoogleMeetConnection
    {
        return self::configured() ? self::whenTablesExist(fn () => GoogleMeetConnection::query()->latest('id')->first()) : null;
    }

    public static function tablesExist(): bool
    {
        return (bool) self::whenTablesExist(function () {
            GoogleMeetConnection::query()->limit(1)->get(['id']);
            DB::table('booking_meetings')->limit(1)->get(['id']);

            return true;
        });
    }

    /** Runs $callback, or gives null when the code reached a server before its tables did. */
    public static function whenTablesExist(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (QueryException $e) {
            if ($e->getCode() === '42S02') {
                return null;
            }

            throw $e;
        }
    }

    /** Where the admin is sent to choose the Google account. */
    public function connectUrl(string $redirectUri, string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => config('services.google_meet.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email ' . self::SCOPE,
            'access_type' => 'offline',
            // "select_account" lets the team pick another account when they connect again.
            'prompt' => 'consent select_account',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Swaps the code Google sent back for a lasting permission and saves it in place of the old one. */
    public function connect(string $code, string $redirectUri, ?int $adminId): GoogleMeetConnection
    {
        $tokens = $this->send(fn () => Http::asForm()->acceptJson()->connectTimeout(3)->timeout(10)->post(self::TOKEN_URL, $this->client() + [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri,
        ]));

        if (! in_array(self::SCOPE, explode(' ', (string) $tokens->json('scope')), true)) {
            throw new GoogleMeetException('permission_missing');
        }
        if (blank($tokens->json('refresh_token'))) {
            throw new GoogleMeetException('no_lasting_permission');
        }

        $email = $this->emailIn((string) $tokens->json('id_token'));

        return DB::transaction(function () use ($tokens, $email, $adminId) {
            $old = GoogleMeetConnection::query()->lockForUpdate()->pluck('id');
            $new = GoogleMeetConnection::query()->create([
                'account_email' => $email,
                'refresh_token' => self::encrypter()->encryptString((string) $tokens->json('refresh_token')),
                'connected_by' => $adminId,
                'connected_at' => now(),
            ]);
            GoogleMeetConnection::query()->whereKey($old)->delete();

            return $new;
        });
    }

    /**
     * Gives the permission back at Google and forgets it here. It is forgotten here even when Google does not answer.
     *
     * @return bool whether Google confirmed it
     */
    public function disconnect(): bool
    {
        $connection = GoogleMeetConnection::query()->latest('id')->first();
        if (! $connection) {
            return true;
        }

        try {
            $token = self::encrypter()->decryptString($connection->refresh_token);
            $this->send(fn () => Http::asForm()->acceptJson()->connectTimeout(3)->timeout(5)->post(self::REVOKE_URL, ['token' => $token]));
            $revoked = true;
        } catch (Throwable $e) {
            // "invalid_token": Google had already taken it back.
            $revoked = $e instanceof GoogleMeetException && $e->reason === 'invalid_token';
        }
        GoogleMeetConnection::query()->delete();

        return $revoked;
    }

    /**
     * Makes a new meeting anyone with the link can join.
     *
     * @return array{name: string, uri: string}
     */
    public function createSpace(): array
    {
        $connection = self::connection() ?? throw new GoogleMeetException('not_connected');
        if ($connection->needsReconnect()) {
            throw new GoogleMeetException('invalid_grant');
        }

        try {
            $space = $this->send(fn () => Http::withToken($this->accessToken($connection))->acceptJson()->connectTimeout(3)->timeout(5)
                ->post('https://meet.googleapis.com/v2/spaces', ['config' => ['accessType' => 'OPEN']]));
            $name = (string) $space->json('name');
            $uri = (string) $space->json('meetingUri');

            if (! str_starts_with($name, 'spaces/') || strlen($name) > 191 || ! self::isMeetLink($uri)) {
                throw new GoogleMeetException('unexpected_answer');
            }
        } catch (GoogleMeetException $e) {
            GoogleMeetConnection::query()->whereKey($connection->id)->update(['last_error' => $e->reason, 'last_error_at' => now()]);

            throw $e;
        }

        if ($connection->last_error !== null) {
            GoogleMeetConnection::query()->whereKey($connection->id)->update(['last_error' => null, 'last_error_at' => null]);
        }

        return ['name' => $name, 'uri' => $uri];
    }

    public static function isMeetLink(?string $uri): bool
    {
        return strlen((string) $uri) <= 191 && preg_match('~^https://meet\.google\.com/[A-Za-z0-9/_?=&-]+$~D', (string) $uri) === 1;
    }

    /** A saved reason in words for the team. */
    public static function explain(?string $reason): ?string
    {
        return match ($reason) {
            null, '' => null,
            'invalid_grant' => 'Google no longer accepts the saved permission. Please press Connect again.',
            'permission_missing' => 'The Google Meet permission was not ticked on Google\'s page. Please connect again and tick the box for Google Meet.',
            'no_lasting_permission' => 'Google did not give a lasting permission. Please connect again and press Allow on every page.',
            'invalid_client', 'unauthorized_client' => 'Google does not accept the Client ID or Client Secret. Please check both values in the .env file.',
            'redirect_uri_mismatch' => 'The callback address is not saved in Google Cloud. Please add the one shown on this page.',
            'secret_changed' => 'The saved permission cannot be read, because the Client Secret is different from the one used when connecting. Use the same secret on both sites, or connect again.',
            'not_allowed' => 'Google refused to make a link. Please check that the Google Meet API is switched on in Google Cloud.',
            'too_many_requests' => 'Google asked us to slow down. It is tried again by itself.',
            'no_answer', 'google_down' => 'Google did not answer. It is tried again by itself.',
            'not_connected' => 'No Google account is connected.',
            default => 'Google Meet could not make a link (' . $reason . ').',
        };
    }

    private function accessToken(GoogleMeetConnection $connection): string
    {
        try {
            $refreshToken = self::encrypter()->decryptString($connection->refresh_token);
        } catch (Throwable) {
            throw new GoogleMeetException('secret_changed');
        }

        $token = (string) $this->send(fn () => Http::asForm()->acceptJson()->connectTimeout(3)->timeout(5)->post(self::TOKEN_URL, $this->client() + [
            'grant_type' => 'refresh_token', 'refresh_token' => $refreshToken,
        ]))->json('access_token');

        return $token !== '' ? $token : throw new GoogleMeetException('unexpected_answer');
    }

    /** Every problem becomes a GoogleMeetException with a short code, so no request or answer can reach a log. */
    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (GoogleMeetException $e) {
            throw $e;
        } catch (Throwable) {
            throw new GoogleMeetException('no_answer');
        }

        if ($response->successful()) {
            return $response;
        }

        $error = $response->json('error');
        throw new GoogleMeetException(match (true) {
            $response->status() === 429 => 'too_many_requests',
            $response->serverError() => 'google_down',
            // OAuth answers with a code such as "invalid_grant"; the Meet API with an object.
            is_string($error) && preg_match('/^[a-z_]{1,60}$/D', $error) === 1 => $error,
            in_array($response->status(), [401, 403], true) => 'not_allowed',
            default => 'http_' . $response->status(),
        });
    }

    /** The id token came straight from Google over HTTPS, so reading it is enough. */
    private function emailIn(string $idToken): string
    {
        $claims = json_decode((string) base64_decode(strtr(explode('.', $idToken)[1] ?? '', '-_', '+/')), true);
        $email = is_array($claims) && ($claims['aud'] ?? null) === config('services.google_meet.client_id') ? (string) ($claims['email'] ?? '') : '';

        return filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 191 ? $email : throw new GoogleMeetException('unexpected_answer');
    }

    /** @return array{client_id: string, client_secret: string} */
    private function client(): array
    {
        return ['client_id' => (string) config('services.google_meet.client_id'), 'client_secret' => (string) config('services.google_meet.client_secret')];
    }

    private static function encrypter(): Encrypter
    {
        return new Encrypter(hash_hkdf('sha256', (string) config('services.google_meet.client_secret'), 32, 'poojago google meet refresh token'), 'aes-256-gcm');
    }
}
