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
 * With meet_settings on, we create the Meet room ourselves through the Meet
 * API (Google allows a co-host only in rooms our app created) and put its
 * link in the event's location and description. The room is set to Trusted
 * access with auto-record, and the teacher is made co-host. Without
 * meet_settings, Calendar makes the room. A Meet failure never stops the
 * calendar push: it is reported in the result, and if we cannot create the
 * room, Calendar makes one instead.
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

        $meetSettings = (bool) config('services.google_workspace.meet_settings');
        $event = null;
        $created = false;
        $meet = [];

        // Say so when the allowlist leaves the teacher out: otherwise the log
        // just lacks the co-host line and the teacher silently gets no invite.
        $skipped = $this->guestSkippedByAllowlist($teacher);
        if ($skipped !== null) {
            $meet[] = "Guest: {$skipped} skipped, not in GOOGLE_PUSH_GUEST_ALLOWLIST (no invite, no co-host)";
        }

        if ($liveClass->google_event_id) {
            try {
                $event = $this->google->patchEvent($liveClass->google_event_id, $this->eventBody($liveClass, $course, $teacher), $sendUpdates);
            } catch (GoogleApiException $e) {
                if (! $e->isGone()) {
                    throw $e;
                }
                // Deleted in Google by hand: make it again below.
            }
        }

        if ($event === null) {
            // With meet_settings, we make the room ourselves: Google lets us add
            // a co-host only to rooms our app created, not to Calendar's rooms.
            $space = null;
            if ($meetSettings) {
                try {
                    $space = $this->google->createMeetSpace(['accessType' => 'TRUSTED']);
                    $liveClass->meeting_url = (string) $space['meetingUri'];
                } catch (Throwable $e) {
                    $space = null;
                    $meet[] = 'Meet: could not create our own room, Calendar made one instead: '.$e->getMessage();
                }
            }

            $body = $this->eventBody($liveClass, $course, $teacher);
            if ($space === null) {
                $body['conferenceData'] = ['createRequest' => [
                    'requestId' => (string) Str::uuid(),
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                ]];
            }
            $event = $this->google->insertEvent($body, $sendUpdates);
            $created = true;
        }

        $liveClass->forceFill([
            'google_event_id' => (string) ($event['id'] ?? $liveClass->google_event_id),
            'meeting_url' => $event['hangoutLink'] ?? $liveClass->meeting_url,
            'google_synced_at' => now(),
        ])->saveQuietly();

        if (($created || $applyMeetSettings) && $meetSettings) {
            $meet = [...$meet, ...$this->applyMeetSettings($this->meetCode($event, $liveClass), $this->guestEmail($teacher))];
        }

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
        $link = (string) $liveClass->meeting_url;

        return [
            'summary' => '['.$course->sync_code.'] '.$liveClass->title,
            'location' => $link,
            'description' => trim(implode("\n", array_filter([
                $course->title,
                $teacher?->user?->name ? 'Teacher: '.$teacher->user->name : null,
                $link !== '' ? 'Class link (teacher): '.$link : null,
                '',
                'Students and parents join through Olympia Scholars: '.url('/'),
            ], fn ($line) => $line !== null))),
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

    /** The teacher's email when they have one but the allowlist leaves it out, else null. */
    private function guestSkippedByAllowlist(?Teacher $teacher): ?string
    {
        $email = strtolower((string) $teacher?->user?->email);

        return $email !== '' && $this->guestEmail($teacher) === null ? $email : null;
    }

    /**
     * The Meet code ("abc-mnop-xyz") of the class's room: Calendar's own room
     * if the event has one, else our room from meeting_url.
     *
     * @param  array<string, mixed>  $event
     */
    private function meetCode(array $event, LiveClass $liveClass): ?string
    {
        $code = $event['conferenceData']['conferenceId'] ?? null;
        if ($code) {
            return (string) $code;
        }
        foreach ([$event['hangoutLink'] ?? null, $liveClass->meeting_url] as $url) {
            if ($url && parse_url((string) $url, PHP_URL_HOST) === 'meet.google.com') {
                $code = trim((string) parse_url((string) $url, PHP_URL_PATH), '/');
                if ($code !== '') {
                    return $code;
                }
            }
        }

        return null;
    }

    /**
     * Trusted access + auto-record, and the teacher as co-host. Each step is
     * tried on its own; the result says what worked. Co-host works only on
     * rooms our app created (Google refuses it on Calendar's rooms).
     *
     * @return list<string>
     */
    private function applyMeetSettings(?string $code, ?string $coHostEmail): array
    {
        if (! $code) {
            return ['Meet: the class has no Google Meet room'];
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
            // Host management (moderation) must be ON: without it Google ignores
            // the co-host role, so an external-Gmail teacher can't record and
            // auto-record waits for admin@. Students keep chat, reactions and
            // screen sharing. Meet wants each restriction named in the mask.
            $this->google->patchMeetSpace($spaceName, [
                'accessType' => 'TRUSTED',
                'moderation' => 'ON',
                'moderationRestrictions' => [
                    'chatRestriction' => 'NO_RESTRICTION',
                    'reactionRestriction' => 'NO_RESTRICTION',
                    'presentRestriction' => 'NO_RESTRICTION',
                    'defaultJoinAsViewerType' => 'OFF',
                ],
                'artifactConfig' => ['recordingConfig' => ['autoRecordingGeneration' => 'ON']],
            ], [
                'config.accessType',
                'config.moderation',
                'config.moderationRestrictions.chatRestriction',
                'config.moderationRestrictions.reactionRestriction',
                'config.moderationRestrictions.presentRestriction',
                'config.moderationRestrictions.defaultJoinAsViewerType',
                'config.artifactConfig.recordingConfig.autoRecordingGeneration',
            ]);
            $report[] = 'Meet: Trusted access + host management + auto-record set';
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
