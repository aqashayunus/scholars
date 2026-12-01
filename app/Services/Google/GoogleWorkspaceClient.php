<?php

namespace App\Services\Google;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to Google as admin@ through the service account's domain-wide
 * delegation (config/services.php > google_workspace). It signs the OAuth JWT
 * with PHP's OpenSSL, so it needs no Google SDK in vendor.
 */
class GoogleWorkspaceClient
{
    public const SCOPE_CALENDAR_EVENTS = 'https://www.googleapis.com/auth/calendar.events';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const CALENDAR_URL = 'https://www.googleapis.com/calendar/v3/calendars/';

    /** @var array<string, mixed>|null */
    private ?array $credentials = null;

    public function keyPath(): ?string
    {
        return config('services.google_workspace.credentials');
    }

    public function impersonate(): string
    {
        return (string) config('services.google_workspace.impersonate');
    }

    public function calendarId(): string
    {
        return (string) config('services.google_workspace.calendar_id', 'primary');
    }

    /**
     * The service account key file, checked for the fields the sign-in needs.
     *
     * @return array<string, mixed>
     */
    public function credentials(): array
    {
        if ($this->credentials !== null) {
            return $this->credentials;
        }

        $path = $this->keyPath();
        if (! $path) {
            throw new RuntimeException('GOOGLE_SA_KEY_PATH is not set in .env.');
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("The key file was not found or cannot be read: {$path}");
        }

        $json = json_decode((string) file_get_contents($path), true);
        if (! is_array($json) || ($json['type'] ?? null) !== 'service_account') {
            throw new RuntimeException('The key file is not a Google service account JSON key.');
        }
        foreach (['client_email', 'client_id', 'private_key'] as $field) {
            if (empty($json[$field])) {
                throw new RuntimeException("The key file is missing \"{$field}\".");
            }
        }

        return $this->credentials = $json;
    }

    /** An access token acting as admin@, cached until shortly before it expires. */
    public function accessToken(string $scope = self::SCOPE_CALENDAR_EVENTS): string
    {
        $creds = $this->credentials();
        $cacheKey = 'google_ws_token:'.md5($creds['client_email'].'|'.$this->impersonate().'|'.$scope);

        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->signedJwt($creds, $scope),
        ]);

        if ($response->failed()) {
            $error = (string) $response->json('error', 'http_'.$response->status());
            $description = (string) $response->json('error_description', $response->body());

            throw new GoogleAuthException($error, $description);
        }

        $token = (string) $response->json('access_token');
        Cache::put($cacheKey, $token, max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }

    /**
     * Upcoming events on the calendar, recurring classes expanded into their
     * single sessions, earliest first.
     *
     * @return list<array<string, mixed>>
     */
    public function upcomingEvents(int $max = 10, int $days = 30): array
    {
        $response = Http::withToken($this->accessToken())->timeout(20)
            ->get(self::CALENDAR_URL.rawurlencode($this->calendarId()).'/events', [
                'timeMin' => now()->toRfc3339String(),
                'timeMax' => now()->addDays($days)->toRfc3339String(),
                'singleEvents' => 'true',
                'orderBy' => 'startTime',
                'maxResults' => $max,
            ]);

        if ($response->failed()) {
            $message = (string) $response->json('error.message', $response->body());

            throw new RuntimeException("Google Calendar returned HTTP {$response->status()}: {$message}");
        }

        return array_values($response->json('items', []));
    }

    /**
     * Every event occurrence between two times, recurring events expanded and
     * cancelled occurrences included (status "cancelled"), across all pages.
     *
     * @return list<array<string, mixed>>
     */
    public function eventsBetween(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $events = [];
        $pageToken = null;

        do {
            $query = [
                'timeMin' => $from->format(DATE_RFC3339),
                'timeMax' => $to->format(DATE_RFC3339),
                'singleEvents' => 'true',
                'showDeleted' => 'true',
                'maxResults' => 250,
            ];
            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }

            $response = Http::withToken($this->accessToken())->timeout(30)
                ->get(self::CALENDAR_URL.rawurlencode($this->calendarId()).'/events', $query);

            if ($response->failed()) {
                $message = (string) $response->json('error.message', $response->body());

                throw new RuntimeException("Google Calendar returned HTTP {$response->status()}: {$message}");
            }

            foreach ((array) $response->json('items', []) as $item) {
                if (is_array($item)) {
                    $events[] = $item;
                }
            }
            $pageToken = $response->json('nextPageToken');
        } while ($pageToken);

        return $events;
    }

    /** @param array<string, mixed> $creds */
    private function signedJwt(array $creds, string $scope): string
    {
        $now = time();
        $segments = [
            $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url((string) json_encode([
                'iss' => $creds['client_email'],
                'sub' => $this->impersonate(),
                'scope' => $scope,
                'aud' => self::TOKEN_URL,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];

        $key = openssl_pkey_get_private((string) $creds['private_key']);
        if ($key === false || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The private key in the key file could not be used to sign in.');
        }
        $segments[] = $this->base64Url($signature);

        return implode('.', $segments);
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
