<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\LiveClass;
use App\Services\Google\GoogleCalendarPush;
use Illuminate\Console\Command;
use Throwable;

/**
 * Push upcoming class sessions to Google Calendar now, and show what
 * happened, including the Meet settings. Handy for trying the push on the
 * test site; day to day the push runs by itself when a class changes.
 */
class GooglePushClasses extends Command
{
    protected $signature = 'google:push-classes
                            {--days=14 : Upcoming classes in the next N days}
                            {--class= : Only this live class id}
                            {--all : Also re-push classes that already have a Google event}
                            {--dry-run : List what would be pushed, change nothing}';

    protected $description = 'Push upcoming Scholars classes to Google Calendar (with Meet room) and report the result';

    public function handle(GoogleCalendarPush $push): int
    {
        if (! config('services.google_workspace.calendar_push')) {
            $this->warn('GOOGLE_CALENDAR_PUSH is off in .env, so classes are not pushed by themselves. This command pushes anyway.');
        }
        $this->line('Calendar: '.config('services.google_workspace.calendar_id')
            .' | Meet settings: '.(config('services.google_workspace.meet_settings') ? 'on' : 'off')
            .' | Guest allowlist: '.(implode(', ', (array) config('services.google_workspace.guest_allowlist')) ?: 'none (real teachers)'));

        $query = LiveClass::orderBy('scheduled_at');
        if ($this->option('class')) {
            $query->whereKey((int) $this->option('class'));
        } else {
            $query->whereBetween('scheduled_at', [now(), now()->addDays(max(1, (int) $this->option('days')))])
                ->where('status', '!=', 'cancelled');
            if (! $this->option('all')) {
                $query->whereNull('google_event_id');
            }
        }

        $classes = $query->get();
        if ($classes->isEmpty()) {
            $this->info('Nothing to push.');

            return self::SUCCESS;
        }

        $rows = [];
        $failed = 0;
        foreach ($classes as $liveClass) {
            $code = Course::find($liveClass->course_id)->sync_code ?? '-';
            $label = [$liveClass->id, $liveClass->scheduled_at->format('D d M, g:ia'), $code.' '.$liveClass->title];
            if ($this->option('dry-run')) {
                $rows[] = [...$label, $liveClass->google_event_id ? 'would update' : 'would create', ''];

                continue;
            }
            try {
                $result = $push->push($liveClass, true);
                $rows[] = [...$label, $result['action'], implode("\n", $result['meet'])];
            } catch (Throwable $e) {
                $failed++;
                $rows[] = [...$label, 'FAILED', $e->getMessage()];
            }
        }

        $this->table(['Id', 'When', 'Class', 'Result', 'Meet'], $rows);

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
