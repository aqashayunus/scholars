<?php

namespace App\Services\Google;

use App\Models\Course;
use App\Models\LiveClass;
use App\Models\Teacher;
use App\Services\TimetableService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Google Calendar → Scholars. The admin creates classes in admin@'s Google
 * Calendar with the course code in the title ("[OS-012] Maths Form 1"); this
 * turns each occurrence into a Scholars class session, moves it when the event
 * moves and cancels it when the event is cancelled or deleted. It goes through
 * TimetableService, so teachers, students and parents get the same in-app
 * notifications as for a class made in Scholars, and the reminder emails run
 * off the class rows as usual. Sessions made in Scholars (no google_event_id)
 * are never touched.
 */
class GoogleCalendarSync
{
    /** Matches "[OS-12]", "[os-012]", "[ OS-7 ]" in an event title. */
    private const CODE_PATTERN = '/\[\s*OS-(\d+)\s*\]/i';

    public const LAST_RUN_KEY = 'google-calendar-sync:last-run';

    public function __construct(
        private GoogleWorkspaceClient $google,
        private TimetableService $timetable,
    ) {}

    /**
     * @return array{created: list<string>, rescheduled: list<string>, updated: list<string>, cancelled: list<string>, unlinked: list<string>, skipped: list<string>}
     */
    public function run(bool $dryRun = false, int $days = 60): array
    {
        // What this sync changes in Scholars came from Google: don't push it back.
        return GoogleCalendarPush::muted(fn () => $this->pull($dryRun, $days));
    }

    /**
     * @return array{created: list<string>, rescheduled: list<string>, updated: list<string>, cancelled: list<string>, unlinked: list<string>, skipped: list<string>}
     */
    private function pull(bool $dryRun, int $days): array
    {
        $result = ['created' => [], 'rescheduled' => [], 'updated' => [], 'cancelled' => [], 'unlinked' => [], 'skipped' => []];
        $tz = (string) config('app.timezone');
        $from = now()->subDay();
        $to = now()->addDays($days);
        $seen = [];

        foreach ($this->google->eventsBetween($from, $to) as $event) {
            $eventId = (string) ($event['id'] ?? '');
            if ($eventId === '') {
                continue;
            }
            $seen[] = $eventId;
            $summary = trim((string) ($event['summary'] ?? ''));
            $existing = LiveClass::where('google_event_id', $eventId)->first()
                ?? $this->pushedFromScholars($event, $eventId, $dryRun);

            // Cancelled in Google (one week of a weekly class, or the whole event)
            if (($event['status'] ?? '') === 'cancelled') {
                if ($existing && $existing->getRawOriginal('status') !== 'cancelled') {
                    $result['cancelled'][] = $this->describe($existing->title, $existing->scheduled_at);
                    if (! $dryRun) {
                        $this->timetable->cancelByAdmin($existing->id, 'Cancelled in Google Calendar');
                    }
                }

                continue;
            }

            $startRaw = $event['start']['dateTime'] ?? null;
            $endRaw = $event['end']['dateTime'] ?? null;
            if (! $startRaw || ! $endRaw) {
                $result['skipped'][] = ($summary ?: '(no title)').' (all-day event)';

                continue;
            }
            $startAt = Carbon::parse($startRaw)->setTimezone($tz);
            $endAt = Carbon::parse($endRaw)->setTimezone($tz);

            $course = $this->courseFromTitle($summary);
            if (! $course) {
                if (! $existing) {
                    $result['unlinked'][] = $this->describe($summary ?: '(no title)', $startAt);
                }

                continue;
            }

            $title = trim((string) preg_replace(self::CODE_PATTERN, '', $summary)) ?: $course->title;
            $duration = max(15, min(300, (int) $startAt->diffInMinutes($endAt)));
            // For an event Scholars pushed, Scholars decides the teacher (the
            // guest may be left out on the test site by the allowlist).
            $teacherId = $existing && isset($event['extendedProperties']['private'][GoogleCalendarPush::PROPERTY])
                ? $existing->teacher_id
                : ($this->teacherFromGuests($event) ?? $course->teacher_id);
            $meetingUrl = $event['hangoutLink'] ?? $existing?->meeting_url;

            if (! $existing) {
                if ($endAt->isPast()) {
                    continue; // never create a class that has already ended
                }
                $result['created'][] = $this->describe($title, $startAt).' → '.$course->sync_code;
                if (! $dryRun) {
                    $this->timetable->createSession($course, $teacherId, $title, $startAt, $duration, $meetingUrl, [
                        'google_event_id' => $eventId,
                        'google_synced_at' => now(),
                    ]);
                }

                continue;
            }

            if ($existing->getRawOriginal('status') === 'cancelled') {
                continue; // cancelled in Scholars: leave it cancelled
            }

            if ($existing->scheduled_at->getTimestamp() !== $startAt->getTimestamp()) {
                $result['rescheduled'][] = $this->describe($title, $existing->scheduled_at).' → '.$startAt->format('D d M, g:ia');
                if (! $dryRun) {
                    $this->timetable->rescheduleByAdmin($existing->id, [
                        'scheduled_date' => $startAt->format('Y-m-d'),
                        'scheduled_time' => $startAt->format('H:i'),
                        'duration_minutes' => $duration,
                        'reason' => 'Moved in Google Calendar',
                        'meeting_url' => $meetingUrl,
                    ], null);
                    $existing->refresh();
                }
            }

            $changes = array_filter([
                'title' => $title,
                'duration_minutes' => $duration,
                'meeting_url' => $meetingUrl,
                'course_id' => $course->id,
                'teacher_id' => $teacherId,
            ], fn ($value, $key) => $existing->{$key} != $value, ARRAY_FILTER_USE_BOTH);

            if ($changes !== []) {
                $result['updated'][] = $this->describe($title, $startAt).' ('.implode(', ', array_keys($changes)).')';
            }
            if (! $dryRun) {
                $existing->update($changes + ['google_synced_at' => now()]);
            }
        }

        // Deleted from Google entirely: upcoming synced sessions no longer in the calendar
        $gone = LiveClass::whereNotNull('google_event_id')
            ->whereNotIn('google_event_id', $seen)
            ->where('scheduled_at', '>=', now())
            ->where('scheduled_at', '<=', $to)
            ->where('status', '!=', 'cancelled')
            ->get();
        foreach ($gone as $liveClass) {
            $result['cancelled'][] = $this->describe($liveClass->title, $liveClass->scheduled_at).' (removed from Google Calendar)';
            if (! $dryRun) {
                $this->timetable->cancelByAdmin($liveClass->id, 'Removed from Google Calendar');
            }
        }

        if (! $dryRun) {
            Cache::forever(self::LAST_RUN_KEY, now()->toIso8601String());
        }

        return $result;
    }

    /** When the last real (not dry-run) sync finished, from the button or the scheduler. */
    public static function lastRunAt(): ?Carbon
    {
        $at = Cache::get(self::LAST_RUN_KEY);

        return is_string($at) ? Carbon::parse($at) : null;
    }

    /**
     * An event Scholars pushed (GoogleCalendarPush tags it with the class id)
     * whose id the class row doesn't hold yet, e.g. the sync ran between the
     * event being made and the push saving its id. Links them, so the sync
     * never makes a second class for it.
     *
     * @param  array<string, mixed>  $event
     */
    private function pushedFromScholars(array $event, string $eventId, bool $dryRun): ?LiveClass
    {
        $id = $event['extendedProperties']['private'][GoogleCalendarPush::PROPERTY] ?? null;
        if (! is_numeric($id)) {
            return null;
        }
        $liveClass = LiveClass::whereKey((int) $id)->whereNull('google_event_id')->first();
        if ($liveClass && ! $dryRun) {
            $liveClass->forceFill(['google_event_id' => $eventId])->saveQuietly();
        }

        return $liveClass;
    }

    private function courseFromTitle(string $summary): ?Course
    {
        if (! preg_match(self::CODE_PATTERN, $summary, $m)) {
            return null;
        }

        return Course::findByRefNo((int) $m[1]);
    }

    /**
     * The teacher whose Scholars login email is one of the event's guests
     * (the co-host is added as a guest), else null.
     *
     * @param  array<string, mixed>  $event
     */
    private function teacherFromGuests(array $event): ?int
    {
        $emails = [];
        foreach ((array) ($event['attendees'] ?? []) as $attendee) {
            if (is_array($attendee) && empty($attendee['self']) && isset($attendee['email'])) {
                $emails[] = strtolower((string) $attendee['email']);
            }
        }
        if ($emails === []) {
            return null;
        }

        $teacher = Teacher::whereHas('user', fn ($q) => $q->whereIn('email', $emails))->first();

        return $teacher?->id;
    }

    private function describe(string $title, ?Carbon $at): string
    {
        return $title.($at ? ' on '.$at->format('D d M, g:ia') : '');
    }
}
