<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * google:test-connection signs in as admin@ with the service account and
 * lists upcoming Calendar events. Google is faked; a throwaway key is made
 * at runtime so no key file lives in the repo.
 */
class GoogleTestConnectionTest extends TestCase
{
    private string $keyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $cnf = tempnam(sys_get_temp_dir(), 'ossl');
        file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'config' => $cnf]);
        openssl_pkey_export($key, $pem, null, ['config' => $cnf]);
        @unlink($cnf);

        $this->keyPath = tempnam(sys_get_temp_dir(), 'gsa');
        file_put_contents($this->keyPath, json_encode([
            'type' => 'service_account',
            'client_email' => 'scholars-app@example.iam.gserviceaccount.com',
            'client_id' => '1234567890',
            'private_key' => $pem,
        ]));

        config([
            'services.google_workspace.credentials' => $this->keyPath,
            'services.google_workspace.impersonate' => 'admin@olympianscholars.com',
            'services.google_workspace.calendar_id' => 'primary',
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
        parent::tearDown();
    }

    public function test_it_signs_in_as_admin_and_lists_upcoming_events(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600]),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['items' => [[
                'summary' => '[OS-012] Mathematics Form 1',
                'start' => ['dateTime' => now()->addDay()->toRfc3339String()],
                'hangoutLink' => 'https://meet.google.com/abc-defg-hij',
                'attendees' => [['email' => 'admin@olympianscholars.com', 'self' => true], ['email' => 'cikgu@gmail.com']],
                'recurringEventId' => 'rec1',
            ]]]),
        ]);

        $this->artisan('google:test-connection')
            ->expectsOutputToContain('[OK] 1/3 Key file')
            ->expectsOutputToContain('[OK] 2/3 Signed in as admin@olympianscholars.com')
            ->expectsOutputToContain('1 upcoming event(s)')
            ->expectsOutputToContain('Connection works.')
            ->assertSuccessful();

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://oauth2.googleapis.com/token') {
                return false;
            }
            [, $claims] = explode('.', $request['assertion']);
            $claims = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);

            return $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && $claims['sub'] === 'admin@olympianscholars.com'
                && $claims['scope'] === 'https://www.googleapis.com/auth/calendar.events';
        });
        Http::assertSent(fn ($r) => str_contains($r->url(), 'singleEvents=true') && $r->hasHeader('Authorization', 'Bearer tok-123'));
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET' && ! str_contains($r->url(), 'oauth2'));
    }

    public function test_missing_key_file_fails_with_a_clear_message(): void
    {
        config(['services.google_workspace.credentials' => sys_get_temp_dir().'/does-not-exist.json']);
        Http::fake();

        $this->artisan('google:test-connection')
            ->expectsOutputToContain('[FAILED] 1/3 Key file')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_missing_delegation_explains_what_to_fix(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'error' => 'unauthorized_client',
                'error_description' => 'Client is unauthorized to retrieve access tokens using this method.',
            ], 401),
        ]);

        $this->artisan('google:test-connection')
            ->expectsOutputToContain('[FAILED] 2/3 Sign in as admin@olympianscholars.com')
            ->expectsOutputToContain('Domain-wide delegation is not set up')
            ->assertFailed();
    }
}
