<?php

namespace App\Console\Commands;

use App\Services\Google\GoogleCalendarSync;
use Illuminate\Console\Command;
use Throwable;

/**
 * Pull admin@'s Google Calendar into the Scholars timetable. Run by hand any
 * time; it runs on its own every 5 minutes only when GOOGLE_CALENDAR_SYNC=true.
 */
class GoogleSyncCalendar extends Command
{
    protected $signature = 'google:sync-calendar
                            {--dry-run : Show what would change without changing anything}
                            {--days=60 : How many days ahead to sync}';

    protected $description = 'Create, move and cancel Scholars classes from admin@\'s Google Calendar';

    public function handle(GoogleCalendarSync $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->line('Google Calendar → Scholars'.($dryRun ? ' (DRY RUN: nothing is changed)' : '').' · '.now()->format('d M Y, g:ia'));

        try {
            $result = $sync->run($dryRun, max(1, min(180, (int) $this->option('days'))));
        } catch (Throwable $e) {
            $this->error('Sync failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $labels = [
            'created' => 'New classes',
            'rescheduled' => 'Moved',
            'updated' => 'Updated',
            'cancelled' => 'Cancelled',
            'unlinked' => 'Not linked (no valid [OS-…] course code in the title)',
            'skipped' => 'Skipped',
        ];
        $changes = 0;
        foreach ($labels as $key => $label) {
            if ($result[$key] === []) {
                continue;
            }
            $this->newLine();
            $this->line("<info>{$label}: ".count($result[$key]).'</info>');
            foreach ($result[$key] as $line) {
                $this->line("  - {$line}");
            }
            if (! in_array($key, ['unlinked', 'skipped'], true)) {
                $changes += count($result[$key]);
            }
        }

        $this->newLine();
        $this->line($changes === 0 ? 'Everything is already in sync.' : ($dryRun ? "{$changes} change(s) would be made." : "{$changes} change(s) made."));

        return self::SUCCESS;
    }
}
