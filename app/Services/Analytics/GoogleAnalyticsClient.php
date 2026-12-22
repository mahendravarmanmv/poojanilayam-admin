<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Small Google Analytics Data API client (read-only). It signs in with a service account
 * key file, so no extra Composer package has to be uploaded to the server.
 */
class GoogleAnalyticsClient
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API_URL = 'https://analyticsdata.googleapis.com/v1beta/properties/';
    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    public function propertyId(): ?string
    {
        $id = trim((string) config('services.google_analytics.property_id'));

        return ctype_digit($id) ? $id : null;
    }

    public function isConfigured(): bool
    {
        return $this->propertyId() !== null && is_file($this->keyPath());
    }

    /**
     * @param  array<int, array<string, mixed>>  $requests  at most 5 (Google's limit per call)
     * @return array<int, array<string, mixed>>  one report per request, in the same order
     */
    public function batchRunReports(array $requests): array
    {
        return $this->post('batchRunReports', ['requests' => $requests])['reports'] ?? [];
    }

    /** @return array<string, mixed> */
    public function runRealtimeReport(array $request): array
    {
        return $this->post('runRealtimeReport', $request);
    }

    private function post(string $method, array $body): array
    {
        return Http::withToken($this->accessToken())
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(10)
            ->post(self::API_URL . $this->propertyId() . ':' . $method, $body)
            ->throw()
            ->json() ?? [];
    }

    private function keyPath(): string
    {
        $path = (string) config('services.google_analytics.credentials');
        $isAbsolute = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path);

        return $isAbsolute ? $path : base_path($path);
    }

    private function accessToken(): string
    {
        $key = json_decode((string) file_get_contents($this->keyPath()), true);

        if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('The Google Analytics key file is not a valid service account key.');
        }

        // Google's tokens last 60 minutes. Stored encrypted, because the cache lives in the database.
        $cacheKey = 'analytics.token.' . md5($key['client_email'] . $key['private_key']);
        if ($cached = Cache::get($cacheKey)) {
            return Crypt::decryptString($cached);
        }

        $now = time();
        $encode = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $unsigned = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $encode(json_encode([
            'iss' => $key['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_UNESCAPED_SLASHES));

        if (!@openssl_sign($unsigned, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The private key in the Google Analytics key file could not be read.');
        }

        $token = (string) Http::asForm()->acceptJson()->connectTimeout(5)->timeout(10)
            ->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned . '.' . $encode($signature),
            ])
            ->throw()
            ->json('access_token');

        if ($token === '') {
            throw new RuntimeException('Google did not return an access token.');
        }

        Cache::put($cacheKey, Crypt::encryptString($token), now()->addMinutes(50));

        return $token;
    }
}
