<?php

namespace App\Services\Google;

use App\Models\Course;
use App\Models\LiveClass;
use App\Models\Teacher;
use Illuminate\Support\Str;
use Throwable;

/**
 * Scholars → Google Calendar. Each class session made, moved, edited or
 * cancelled in Scholars becomes an event in the configured calendar
 * ("[OS-012] Title"), with a Meet room. The teacher is the only guest, so
 * students and parents keep joining through Scholars (fee check, join time
 * for attendance) and get Scholars' own emails and reminders.
 *
 * With meet_settings on, the Meet room is also set to Trusted access with
 * auto-record, and the teacher is made co-host. A Meet failure never stops
 * the calendar push: it is reported in the result.
 *
 * The other direction (Google → Scholars) is GoogleCalendarSync, which runs
 * inside muted() so its own changes are not pushed back.
 */
class GoogleCalendarPush
{
    /** Private extended property on the event: the Scholars live_classes id. */
    public const PROPERTY = 'scholarsLiveClassId';

    private static int $muted = 0;

    public function __construct(private GoogleWorkspaceClient $google) {}

    public static function enabled(): bool
    {
        return self::$muted === 0 && (bool) config('services.google_workspace.calendar_push');
    }

    /**
     * Run $callback without pushing the class changes it makes.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function muted(callable $callback): mixed
    {
        self::$muted++;
        try {
            return $callback();
        } finally {
            self::$muted--;
        }
    }

    /**
     * Create, update or delete the class's Google event.
     *
     * @return array{action: string, meet: list<string>}
     */
    public function push(LiveClass $liveClass, bool $applyMeetSettings = false): array
    {
        $course = Course::find($liveClass->course_id);
        $teacher = $liveClass->teacher_id ? Teacher::with('user')->find($liveClass->teacher_id) : null;
        $sendUpdates = (string) config('services.google_workspace.send_updates', 'all');

        if ($liveClass->getRawOriginal('status') === 'cancelled') {
            if ($liveClass->google_event_id) {
                $this->google->deleteEvent($liveClass->google_event_id, $sendUpdates);

                return ['action' => 'deleted', 'meet' => []];
            }

            return ['action' => 'skipped: cancelled', 'meet' => []];
        }

        if (! $course) {
            return ['action' => 'skipped: no course', 'meet' => []];
        }
        if ($liveClass->scheduled_at->copy()->addMinutes($liveClass->duration_minutes ?: 60)->isPast()) {
            return ['action' => 'skipped: already ended', 'meet' => []];
        }

        $body = $this->eventBody($liveClass, $course, $teacher);
        $event = null;
        $created = false;

        if ($liveClass->google_event_id) {
            try {
                $event = $this->google->patchEvent($liveClass->google_event_id, $body, $sendUpdates);
            } catch (GoogleApiException $e) {
                if (! $e->isGone()) {
                    throw $e;
                }
                // Deleted in Google by hand: make it again below.
            }
        }

        if ($event === null) {
            $body['conferenceData'] = ['createRequest' => [
                'requestId' => (string) Str::uuid(),
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ]];
            $event = $this->google->insertEvent($body, $sendUpdates);
            $created = true;
        }

        $liveClass->forceFill([
            'google_event_id' => (string) ($event['id'] ?? $liveClass->google_event_id),
            'meeting_url' => $event['hangoutLink'] ?? $liveClass->meeting_url,
            'google_synced_at' => now(),
        ])->saveQuietly();

        $meet = ($created || $applyMeetSettings) && config('services.google_workspace.meet_settings')
            ? $this->applyMeetSettings($event, $this->guestEmail($teacher))
            : [];

        return ['action' => $created ? 'created' : 'updated', 'meet' => $meet];
    }

    /** Remove an event whose class was deleted from Scholars. */
    public function remove(string $eventId): void
    {
        $this->google->deleteEvent($eventId, (string) config('services.google_workspace.send_updates', 'all'));
    }

    /**
     * @return array<string, mixed>
     */
    private function eventBody(LiveClass $liveClass, Course $course, ?Teacher $teacher): array
    {
        $tz = (string) config('app.timezone');
        $start = $liveClass->scheduled_at->copy()->setTimezone($tz);
        $end = $start->copy()->addMinutes($liveClass->duration_minutes ?: 60);
        $guest = $this->guestEmail($teacher);

        return [
            'summary' => '['.$course->sync_code.'] '.$liveClass->title,
            'description' => trim(implode("\n", [
                $course->title,
                $teacher?->user?->name ? 'Teacher: '.$teacher->user->name : '',
                '',
                'Students and parents join through Olympia Scholars: '.url('/'),
            ])),
            'start' => ['dateTime' => $start->toRfc3339String(), 'timeZone' => $tz],
            'end' => ['dateTime' => $end->toRfc3339String(), 'timeZone' => $tz],
            'attendees' => $guest ? [['email' => $guest]] : [],
            'guestsCanInviteOthers' => false,
            'guestsCanSeeOtherGuests' => false,
            'reminders' => ['useDefault' => true],
            'extendedProperties' => ['private' => [self::PROPERTY => (string) $liveClass->id]],
        ];
    }

    /** The teacher's login email, unless the allowlist (test site) leaves it out. */
    private function guestEmail(?Teacher $teacher): ?string
    {
        $email = strtolower((string) $teacher?->user?->email);
        if ($email === '') {
            return null;
        }
        $allowlist = (array) config('services.google_workspace.guest_allowlist', []);

        return $allowlist === [] || in_array($email, $allowlist, true) ? $email : null;
    }

    /**
     * Trusted access + auto-record, and the teacher as co-host. Each step is
     * tried on its own; the result says what worked.
     *
     * @param  array<string, mixed>  $event
     * @return list<string>
     */
    private function applyMeetSettings(array $event, ?string $coHostEmail): array
    {
        $code = $event['conferenceData']['conferenceId'] ?? null;
        if (! $code && isset($event['hangoutLink'])) {
            $code = basename((string) parse_url((string) $event['hangoutLink'], PHP_URL_PATH));
        }
        if (! $code) {
            return ['Meet: the event has no Meet room yet'];
        }

        try {
            $spaceName = (string) ($this->google->meetSpace((string) $code)['name'] ?? '');
        } catch (Throwable $e) {
            return ['Meet: could not open the room: '.$e->getMessage()];
        }
        if ($spaceName === '') {
            return ['Meet: Google returned no room name'];
        }

        $report = [];
        try {
            $this->google->patchMeetSpace($spaceName, [
                'accessType' => 'TRUSTED',
                'artifactConfig' => ['recordingConfig' => ['autoRecordingGeneration' => 'ON']],
            ], ['config.accessType', 'config.artifactConfig.recordingConfig.autoRecordingGeneration']);
            $report[] = 'Meet: Trusted access + auto-record set';
        } catch (Throwable $e) {
            $report[] = 'Meet: settings failed: '.$e->getMessage();
        }

        if ($coHostEmail) {
            try {
                $this->google->addMeetCoHost($spaceName, $coHostEmail);
                $report[] = "Meet: {$coHostEmail} is co-host";
            } catch (GoogleApiException $e) {
                $report[] = $e->httpStatus === 409
                    ? "Meet: {$coHostEmail} was already co-host"
                    : 'Meet: co-host failed: '.$e->getMessage();
            } catch (Throwable $e) {
                $report[] = 'Meet: co-host failed: '.$e->getMessage();
            }
        }

        return $report;
    }
}
