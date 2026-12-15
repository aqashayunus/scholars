<?php

namespace Tests\Feature\Google;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Google\GoogleCalendarPush;
use App\Services\Google\GoogleCalendarSync;
use App\Services\TimetableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesGoogleServiceAccount;
use Tests\TestCase;

/** Scholars → Google Calendar push (GoogleCalendarPush + LiveClassGoogleObserver). */
class GoogleCalendarPushTest extends TestCase
{
    use FakesGoogleServiceAccount;
    use RefreshDatabase;

    private Teacher $teacher;

    private Course $course;

    /** @var array<string, mixed> what the fake Calendar returns for a new event */
    private array $createdEvent = [
        'id' => 'evt_new',
        'hangoutLink' => 'https://meet.google.com/abc-defg-hij',
        'conferenceData' => ['conferenceId' => 'abc-defg-hij'],
    ];

    private int $meetStatus = 200;

    /** @var list<array<string, mixed>> events the fake Calendar lists (for the pull sync) */
    private array $listed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGoogleServiceAccount();
        config([
            'services.google_workspace.calendar_push' => true,
            'services.google_workspace.meet_settings' => true,
            'services.google_workspace.guest_allowlist' => [],
        ]);

        $this->teacher = Teacher::factory()->create();
        $this->teacher->user->update(['email' => 'cikgu@gmail.com', 'name' => 'Cikgu Ana']);
        $this->course = Course::factory()->create(['teacher_id' => $this->teacher->id]);

        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'tok', 'expires_in' => 3600]);
            }
            if (str_contains($url, 'meet.googleapis.com')) {
                if ($this->meetStatus !== 200) {
                    return Http::response(['error' => ['message' => 'Permission denied on resource MeetingSpace'], 'status' => 'PERMISSION_DENIED'], $this->meetStatus);
                }
                if ($request->method() === 'POST' && str_ends_with($url, '/v2/spaces')) {
                    return Http::response(['name' => 'spaces/OWN1', 'meetingUri' => 'https://meet.google.com/own-room-xyz', 'meetingCode' => 'own-room-xyz']);
                }

                return Http::response($request->method() === 'GET' ? ['name' => 'spaces/SPACE1'] : []);
            }
            if ($request->method() === 'GET') {
                return Http::response(['items' => $this->listed]);
            }
            if ($request->method() === 'POST') {
                // Like Google: Calendar makes a Meet room only when asked to.
                return Http::response(isset($request['conferenceData']) ? $this->createdEvent : ['id' => 'evt_new']);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([], 204);
            }

            return Http::response(['id' => 'evt_1', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij']);
        });
    }

    protected function tearDown(): void
    {
        $this->forgetGoogleServiceAccount();
        parent::tearDown();
    }

    private function createClass(): LiveClass
    {
        return app(TimetableService::class)->createSession(
            $this->course, $this->teacher->id, 'Algebra', now()->addDays(2)->setTime(15, 0), 60, null
        );
    }

    /** @return list<Request> */
    private function calendarWrites(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/calendar/v3/') && $r->method() !== 'GET')
            ->map(fn ($pair) => $pair[0])->values()->all();
    }

    public function test_a_new_class_gets_a_google_event_with_our_own_meet_room_and_only_the_teacher_as_guest(): void
    {
        $student = Student::factory()->create();
        Enrollment::create(['student_id' => $student->id, 'course_id' => $this->course->id, 'status' => 'active']);

        $liveClass = $this->createClass();

        $this->assertSame('evt_new', $liveClass->fresh()->google_event_id);
        $this->assertSame('https://meet.google.com/own-room-xyz', $liveClass->fresh()->meeting_url);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), 'meet.googleapis.com/v2/spaces')
            && $r['config']['accessType'] === 'TRUSTED');
        Http::assertSent(function (Request $r) use ($liveClass) {
            return $r->method() === 'POST' && str_contains($r->url(), '/calendars/primary/events')
                && str_contains($r->url(), 'conferenceDataVersion=1')
                && $r['summary'] === "[{$this->course->sync_code}] Algebra"
                && $r['attendees'] === [['email' => 'cikgu@gmail.com']]
                && ! isset($r['conferenceData'])
                && $r['location'] === 'https://meet.google.com/own-room-xyz'
                && str_contains($r['description'], 'https://meet.google.com/own-room-xyz')
                && $r['extendedProperties']['private']['scholarsLiveClassId'] === (string) $liveClass->id;
        });
        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && str_ends_with($r->url(), 'meet.googleapis.com/v2/spaces/own-room-xyz'));
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH'
            && str_contains($r->url(), 'meet.googleapis.com/v2/spaces/SPACE1?updateMask=config.accessType,config.moderation,'
                .'config.moderationRestrictions.chatRestriction,config.moderationRestrictions.reactionRestriction,'
                .'config.moderationRestrictions.presentRestriction,config.moderationRestrictions.defaultJoinAsViewerType,'
                .'config.artifactConfig.recordingConfig.autoRecordingGeneration')
            && $r['config']['accessType'] === 'TRUSTED'
            && $r['config']['moderation'] === 'ON'
            && $r['config']['moderationRestrictions']['chatRestriction'] === 'NO_RESTRICTION'
            && $r['config']['moderationRestrictions']['presentRestriction'] === 'NO_RESTRICTION'
            && $r['config']['artifactConfig']['recordingConfig']['autoRecordingGeneration'] === 'ON');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), 'meet.googleapis.com/v2/spaces/SPACE1/members')
            && $r['email'] === 'cikgu@gmail.com' && $r['role'] === 'COHOST');
    }

    public function test_moving_a_class_updates_its_google_event(): void
    {
        $liveClass = $this->createClass();

        app(TimetableService::class)->rescheduleByAdmin($liveClass->id, [
            'scheduled_date' => now()->addDays(3)->format('Y-m-d'),
            'scheduled_time' => '16:00',
            'duration_minutes' => 90,
            'reason' => 'Teacher asked',
        ], null);

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH'
            && str_contains($r->url(), '/calendars/primary/events/evt_new')
            && str_contains($r['start']['dateTime'], 'T16:00:00'));
    }

    public function test_cancelling_a_class_deletes_its_google_event(): void
    {
        $liveClass = $this->createClass();

        app(TimetableService::class)->cancelByAdmin($liveClass->id, 'Holiday');

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && str_contains($r->url(), '/calendars/primary/events/evt_new'));
    }

    public function test_nothing_is_pushed_when_the_push_is_off(): void
    {
        config(['services.google_workspace.calendar_push' => false]);

        $liveClass = $this->createClass();

        $this->assertNull($liveClass->fresh()->google_event_id);
        Http::assertNothingSent();
    }

    public function test_the_allowlist_keeps_real_teachers_out_of_test_invites(): void
    {
        config(['services.google_workspace.guest_allowlist' => ['tester@gmail.com']]);

        $this->createClass();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/calendar/v3/') && $r['attendees'] === []);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/members'));
    }

    public function test_the_result_says_when_the_allowlist_skips_the_teacher(): void
    {
        config(['services.google_workspace.guest_allowlist' => ['tester@gmail.com']]);

        $result = app(GoogleCalendarPush::class)->push($this->classWithoutPush(), true);

        $this->assertContains(
            'Guest: cikgu@gmail.com skipped, not in GOOGLE_PUSH_GUEST_ALLOWLIST (no invite, no co-host)',
            $result['meet']
        );
        $this->assertStringNotContainsString('co-host', implode("\n", array_filter(
            $result['meet'], fn ($line) => ! str_starts_with($line, 'Guest:')
        )));
    }

    public function test_an_allowlisted_teacher_gets_no_skip_line_and_is_made_co_host(): void
    {
        config(['services.google_workspace.guest_allowlist' => ['cikgu@gmail.com']]);

        $result = app(GoogleCalendarPush::class)->push($this->classWithoutPush(), true);

        $lines = implode("\n", $result['meet']);
        $this->assertStringNotContainsString('skipped', $lines);
        $this->assertStringContainsString('Meet: cikgu@gmail.com is co-host', $lines);
    }

    public function test_without_meet_settings_calendar_makes_the_room_and_the_meet_api_is_not_used(): void
    {
        config(['services.google_workspace.meet_settings' => false]);

        $liveClass = $this->createClass();

        $this->assertSame('https://meet.google.com/abc-defg-hij', $liveClass->fresh()->meeting_url);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/calendar/v3/')
            && $r['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'meet.googleapis.com'));
    }

    public function test_a_meet_failure_does_not_stop_the_push_and_calendar_makes_the_room_instead(): void
    {
        $this->meetStatus = 403;

        $result = app(GoogleCalendarPush::class)->push($this->classWithoutPush(), true);

        $this->assertSame('created', $result['action']);
        $this->assertStringContainsString('Calendar made one instead', $result['meet'][0]);
        $this->assertStringContainsString('could not open the room', implode("\n", $result['meet']));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/calendar/v3/')
            && $r['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet');
    }

    private function classWithoutPush(): LiveClass
    {
        return GoogleCalendarPush::muted(fn () => $this->createClass());
    }

    public function test_the_push_command_pushes_upcoming_classes_and_shows_the_meet_result(): void
    {
        config(['services.google_workspace.calendar_push' => false]);
        $liveClass = $this->createClass();

        $this->artisan('google:push-classes')
            ->expectsOutputToContain('created')
            ->assertSuccessful();

        $this->assertSame('evt_new', $liveClass->fresh()->google_event_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/members'));
    }

    public function test_the_pull_sync_links_a_pushed_event_and_pushes_nothing_back(): void
    {
        config(['services.google_workspace.calendar_push' => false]);
        $liveClass = $this->createClass(); // made while the push was off: no event id yet
        config(['services.google_workspace.calendar_push' => true]);

        $start = $liveClass->scheduled_at->copy()->addHour();
        $this->listed = [[
            'id' => 'evt_pushed', 'status' => 'confirmed',
            'summary' => "[{$this->course->sync_code}] Algebra",
            'start' => ['dateTime' => $start->toRfc3339String()],
            'end' => ['dateTime' => $start->copy()->addHour()->toRfc3339String()],
            'extendedProperties' => ['private' => ['scholarsLiveClassId' => (string) $liveClass->id]],
        ]];

        app(GoogleCalendarSync::class)->run();

        $this->assertSame(1, LiveClass::count()); // no second class
        $fresh = $liveClass->fresh();
        $this->assertSame('evt_pushed', $fresh->google_event_id);
        $this->assertSame($start->getTimestamp(), $fresh->scheduled_at->getTimestamp()); // moved from Google
        $this->assertSame($this->teacher->id, $fresh->teacher_id);
        $this->assertSame([], $this->calendarWrites()); // nothing pushed back
    }
}
