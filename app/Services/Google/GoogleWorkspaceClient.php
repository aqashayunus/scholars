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

    public const SCOPE_MEET_SETTINGS = 'https://www.googleapis.com/auth/meetings.space.settings';

    /** The only scope Meet accepts for spaces.members.create (adding a co-host). */
    public const SCOPE_MEET_CREATED = 'https://www.googleapis.com/auth/meetings.space.created';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const CALENDAR_URL = 'https://www.googleapis.com/calendar/v3/calendars/';

    private const MEET_URL = 'https://meet.googleapis.com/v2/';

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

    /**
     * Create an event. With conferenceData.createRequest in $event, Google
     * makes a Meet room for it (conferenceDataVersion=1).
     *
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    public function insertEvent(array $event, string $sendUpdates = 'all'): array
    {
        return $this->calendarCall('post', 'events', $event, $sendUpdates);
    }

    /**
     * Change some fields of an event.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public function patchEvent(string $eventId, array $fields, string $sendUpdates = 'all'): array
    {
        return $this->calendarCall('patch', 'events/'.rawurlencode($eventId), $fields, $sendUpdates);
    }

    /** Delete an event; one that is already gone counts as deleted. */
    public function deleteEvent(string $eventId, string $sendUpdates = 'all'): void
    {
        $response = Http::withToken($this->accessToken())->timeout(20)
            ->withQueryParameters(['sendUpdates' => $sendUpdates])
            ->delete(self::CALENDAR_URL.rawurlencode($this->calendarId()).'/events/'.rawurlencode($eventId));

        if ($response->failed() && ! in_array($response->status(), [404, 410], true)) {
            throw new GoogleApiException('Google Calendar', $response->status(), (string) $response->json('error.message', $response->body()));
        }
    }

    /**
     * A Meet room, looked up by its meeting code ("abc-mnop-xyz"). The result's
     * "name" ("spaces/…") is what patchMeetSpace and addMeetCoHost need.
     *
     * @return array<string, mixed>
     */
    public function meetSpace(string $meetingCode): array
    {
        return $this->meetCall('get', 'spaces/'.rawurlencode($meetingCode));
    }

    /**
     * Create a Meet room owned by admin@. Only rooms made this way (not ones
     * Calendar makes) let us add members such as a co-host.
     *
     * @param  array<string, mixed>  $config  e.g. ['accessType' => 'TRUSTED']
     * @return array<string, mixed> with "name", "meetingUri" and "meetingCode"
     */
    public function createMeetSpace(array $config): array
    {
        return $this->meetCall('post', 'spaces', ['config' => $config], self::SCOPE_MEET_CREATED);
    }

    /**
     * Change a Meet room's settings, e.g. ['accessType' => 'TRUSTED'].
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $fields  updateMask paths, e.g. config.accessType
     * @return array<string, mixed>
     */
    public function patchMeetSpace(string $spaceName, array $config, array $fields): array
    {
        return $this->meetCall('patch', $spaceName.'?updateMask='.implode(',', $fields), ['config' => $config]);
    }

    /**
     * Make someone a co-host of a Meet room. Google requires the
     * meetings.space.created scope here; meetings.space.settings gets a 403.
     *
     * @return array<string, mixed>
     */
    public function addMeetCoHost(string $spaceName, string $email): array
    {
        return $this->meetCall('post', $spaceName.'/members', ['email' => $email, 'role' => 'COHOST'], self::SCOPE_MEET_CREATED);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function calendarCall(string $method, string $path, array $body, string $sendUpdates): array
    {
        $url = self::CALENDAR_URL.rawurlencode($this->calendarId()).'/'.$path
            .'?'.http_build_query(['conferenceDataVersion' => 1, 'sendUpdates' => $sendUpdates]);
        $request = Http::withToken($this->accessToken())->timeout(30);
        $response = $method === 'patch' ? $request->patch($url, $body) : $request->post($url, $body);

        if ($response->failed()) {
            throw new GoogleApiException('Google Calendar', $response->status(), (string) $response->json('error.message', $response->body()));
        }

        return (array) $response->json();
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function meetCall(string $method, string $path, array $body = [], string $scope = self::SCOPE_MEET_SETTINGS): array
    {
        $request = Http::withToken($this->accessToken($scope))->timeout(20);
        $response = match ($method) {
            'get' => $request->get(self::MEET_URL.$path),
            'patch' => $request->patch(self::MEET_URL.$path, $body),
            default => $request->post(self::MEET_URL.$path, $body),
        };

        if ($response->failed()) {
            throw new GoogleApiException('Google Meet', $response->status(), (string) $response->json('error.message', $response->body()));
        }

        return (array) $response->json();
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
