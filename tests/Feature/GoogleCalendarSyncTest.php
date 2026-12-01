<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesGoogleServiceAccount;
use Tests\TestCase;

/**
 * google:sync-calendar turns admin@'s Google Calendar events with an
 * "[OS-<course id>]" code into Scholars class sessions. Google is faked.
 */
class GoogleCalendarSyncTest extends TestCase
{
    use FakesGoogleServiceAccount;
    use RefreshDatabase;

    private Course $course;

    private Teacher $courseTeacher;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGoogleServiceAccount();

        $this->courseTeacher = Teacher::factory()->create();
        $this->course = Course::factory()->create(['teacher_id' => $this->courseTeacher->id, 'title' => 'Mathematics Form 1']);
        $this->student = Student::factory()->create();
        Enrollment::create(['student_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active']);
    }

    protected function tearDown(): void
    {
        $this->forgetGoogleServiceAccount();
        parent::tearDown();
    }

    private function start(): Carbon
    {
        return now()->addDays(2)->setTime(14, 0);
    }

    /** @param array<string, mixed> $overrides */
    private function event(array $overrides = []): array
    {
        $start = $this->start();

        return array_merge([
            'id' => 'evt_20261203T060000Z',
            'status' => 'confirmed',
            'summary' => sprintf('[OS-%03d] Maths trial', $this->course->id),
            'start' => ['dateTime' => $start->toRfc3339String()],
            'end' => ['dateTime' => $start->copy()->addHour()->toRfc3339String()],
            'hangoutLink' => 'https://meet.google.com/abc-defg-hij',
            'attendees' => [['email' => 'admin@olympianscholars.com', 'self' => true]],
        ], $overrides);
    }

    /** @var list<array<string, mixed>> what the fake calendar returns now */
    private array $calendarItems = [];

    private bool $calendarFaked = false;

    /** @param list<array<string, mixed>> $events */
    private function fakeCalendar(array $events): void
    {
        $this->calendarItems = $events;
        if ($this->calendarFaked) {
            return;
        }
        $this->calendarFaked = true;

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => fn () => Http::response(['items' => $this->calendarItems]),
        ]);
    }

    public function test_a_coded_event_becomes_a_class_on_the_timetable(): void
    {
        $outsider = Student::factory()->create();
        $this->fakeCalendar([$this->event()]);

        $this->artisan('google:sync-calendar')->expectsOutputToContain('New classes: 1')->assertSuccessful();

        $class = LiveClass::where('google_event_id', 'evt_20261203T060000Z')->firstOrFail();
        $this->assertSame($this->course->id, $class->course_id);
        $this->assertSame($this->courseTeacher->id, $class->teacher_id);
        $this->assertSame('Maths trial', $class->title);
        $this->assertSame(60, $class->duration_minutes);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $class->meeting_url);
        $this->assertTrue($class->scheduled_at->equalTo($this->start()));

        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->student->user_id, 'title' => 'New Class Scheduled: Maths trial']);
        // Never auto-enrols anyone
        $this->assertDatabaseMissing('enrollments', ['student_id' => $outsider->id]);
    }

    public function test_the_teacher_is_matched_by_the_co_host_guest_email(): void
    {
        $coHost = Teacher::factory()->create();
        $email = User::find($coHost->user_id)->email;
        $this->fakeCalendar([$this->event(['attendees' => [['email' => 'admin@olympianscholars.com', 'self' => true], ['email' => strtoupper($email)]]])]);

        $this->artisan('google:sync-calendar')->assertSuccessful();

        $this->assertSame($coHost->id, LiveClass::firstOrFail()->teacher_id);
    }

    public function test_running_twice_creates_nothing_new(): void
    {
        $this->fakeCalendar([$this->event()]);

        $this->artisan('google:sync-calendar')->assertSuccessful();
        $this->artisan('google:sync-calendar')->expectsOutputToContain('Everything is already in sync.')->assertSuccessful();

        $this->assertSame(1, LiveClass::count());
    }

    public function test_moving_the_event_reschedules_the_class(): void
    {
        $this->fakeCalendar([$this->event()]);
        $this->artisan('google:sync-calendar')->assertSuccessful();

        $moved = $this->start()->addHours(2);
        $this->fakeCalendar([$this->event([
            'start' => ['dateTime' => $moved->toRfc3339String()],
            'end' => ['dateTime' => $moved->copy()->addHour()->toRfc3339String()],
        ])]);
        $this->artisan('google:sync-calendar')->expectsOutputToContain('Moved: 1')->assertSuccessful();

        $class = LiveClass::firstOrFail();
        $this->assertTrue($class->scheduled_at->equalTo($moved));
        $this->assertTrue($class->is_rescheduled);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->student->user_id, 'title' => 'Class Rescheduled: Maths trial']);
    }

    public function test_a_cancelled_occurrence_cancels_the_class(): void
    {
        $this->fakeCalendar([$this->event()]);
        $this->artisan('google:sync-calendar')->assertSuccessful();

        $this->fakeCalendar([$this->event(['status' => 'cancelled'])]);
        $this->artisan('google:sync-calendar')->expectsOutputToContain('Cancelled: 1')->assertSuccessful();

        $this->assertSame('cancelled', LiveClass::firstOrFail()->getRawOriginal('status'));
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->student->user_id, 'title' => 'Class Cancelled: Maths trial']);
    }

    public function test_an_event_deleted_from_google_cancels_the_class(): void
    {
        $this->fakeCalendar([$this->event()]);
        $this->artisan('google:sync-calendar')->assertSuccessful();

        $this->fakeCalendar([]);
        $this->artisan('google:sync-calendar')->expectsOutputToContain('removed from Google Calendar')->assertSuccessful();

        $this->assertSame('cancelled', LiveClass::firstOrFail()->getRawOriginal('status'));
    }

    public function test_events_without_a_valid_code_are_listed_not_created(): void
    {
        $this->fakeCalendar([
            $this->event(['id' => 'a', 'summary' => 'Staff meeting']),
            $this->event(['id' => 'b', 'summary' => '[OS-999] No such course']),
        ]);

        $this->artisan('google:sync-calendar')->expectsOutputToContain('Not linked')->assertSuccessful();

        $this->assertSame(0, LiveClass::count());
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->fakeCalendar([$this->event()]);

        $this->artisan('google:sync-calendar', ['--dry-run' => true])
            ->expectsOutputToContain('DRY RUN')
            ->expectsOutputToContain('1 change(s) would be made.')
            ->assertSuccessful();

        $this->assertSame(0, LiveClass::count());
    }

    public function test_classes_made_in_scholars_are_never_touched(): void
    {
        $manual = LiveClass::create([
            'course_id' => $this->course->id, 'teacher_id' => $this->courseTeacher->id, 'title' => 'Made in Scholars',
            'scheduled_at' => $this->start()->addDay(), 'duration_minutes' => 60, 'status' => 'upcoming',
        ]);
        $this->fakeCalendar([]);

        $this->artisan('google:sync-calendar')->assertSuccessful();

        $this->assertNotSame('cancelled', $manual->fresh()->getRawOriginal('status'));
    }

    public function test_the_course_catalog_shows_the_calendar_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee(sprintf('[OS-%03d]', $this->course->id));
    }
}
