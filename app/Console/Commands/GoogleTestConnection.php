<?php

namespace App\Console\Commands;

use App\Services\Google\GoogleAuthException;
use App\Services\Google\GoogleWorkspaceClient;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

/**
 * Read-only check that Scholars can reach admin@'s Google Calendar through the
 * service account. It changes nothing in Google or in Scholars.
 */
class GoogleTestConnection extends Command
{
    protected $signature = 'google:test-connection {--max=10 : How many upcoming events to list}';

    protected $description = 'Read-only check: sign in to Google as admin@ and list upcoming Calendar events';

    public function handle(GoogleWorkspaceClient $google): int
    {
        $this->line('Google Workspace connection test (read-only)');
        $this->newLine();

        // 1. Key file
        try {
            $creds = $google->credentials();
        } catch (Throwable $e) {
            return $this->failStep('1/3 Key file', $e->getMessage(), 'Put the service account JSON key outside public_html and set GOOGLE_SA_KEY_PATH in .env to its full path.');
        }
        $this->info('[OK] 1/3 Key file');
        $this->line("      Service account: {$creds['client_email']}");
        $this->line("      Client ID:       {$creds['client_id']}");

        // 2. Sign in as admin@ through domain-wide delegation
        try {
            $google->accessToken();
        } catch (GoogleAuthException $e) {
            return $this->failStep('2/3 Sign in as '.$google->impersonate(), $e->getMessage(), $e->hint());
        } catch (Throwable $e) {
            return $this->failStep('2/3 Sign in as '.$google->impersonate(), $e->getMessage(), 'Check that this server can reach https://oauth2.googleapis.com.');
        }
        $this->info('[OK] 2/3 Signed in as '.$google->impersonate());

        // 3. Read the calendar
        $max = max(1, min(50, (int) $this->option('max')));
        try {
            $events = $google->upcomingEvents($max);
        } catch (Throwable $e) {
            return $this->failStep('3/3 Read calendar "'.$google->calendarId().'"', $e->getMessage(), 'If it says the API is not enabled, turn on the Google Calendar API in the olympian-scholars-app project.');
        }
        $this->info('[OK] 3/3 Read calendar "'.$google->calendarId().'": '.count($events).' upcoming event(s) in the next 30 days');
        $this->newLine();

        if ($events === []) {
            $this->line('No events yet. Create a test event in admin@\'s Google Calendar and run this again.');

            return self::SUCCESS;
        }

        $tz = config('app.timezone');
        $this->table(
            ['Start', 'Title', 'Meet link', 'Guests', 'Repeats'],
            array_map(function (array $e) use ($tz) {
                $start = $e['start']['dateTime'] ?? $e['start']['date'] ?? null;
                $guests = [];
                foreach ((array) ($e['attendees'] ?? []) as $attendee) {
                    if (is_array($attendee) && empty($attendee['self']) && isset($attendee['email'])) {
                        $guests[] = (string) $attendee['email'];
                    }
                }

                return [
                    $start ? Carbon::parse($start)->setTimezone($tz)->format('D d M, g:ia') : '-',
                    $e['summary'] ?? '(no title)',
                    $e['hangoutLink'] ?? '-',
                    $guests === [] ? '-' : implode(', ', $guests),
                    isset($e['recurringEventId']) ? 'weekly/recurring' : 'once',
                ];
            }, $events)
        );

        $this->newLine();
        $this->info('Connection works. Scholars can read admin@\'s Google Calendar.');

        return self::SUCCESS;
    }

    private function failStep(string $step, string $error, string $hint): int
    {
        $this->error("[FAILED] {$step}");
        $this->line("      Error: {$error}");
        $this->line("      Fix:   {$hint}");

        return self::FAILURE;
    }
}
