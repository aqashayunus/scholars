<?php

namespace Tests\Feature\Timetable;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The raw Google Meet link goes only to admins and the class's own teacher.
 * Students get the portal join route (15-minute window + attendance);
 * parents get no join link at all. Before this, the timetable popup's
 * "Join Class" opened Meet at any time, the parent timetable showed Join,
 * parent "Watch" buttons opened the Meet room, and any signed-in user could
 * read any class's Meet link from the .ics export.
 */
class MeetLinkExposureTest extends TestCase
{
    use RefreshDatabase;

    private const MEET = 'https://meet.google.com/abc-defg-hij';

    private Teacher $teacher;

    private User $studentUser;

    private User $parentUser;

    private LiveClass $liveClass;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-16 09:50:00')); // inside the join window

        $this->teacher = Teacher::factory()->create(['application_status' => 'active'])->fresh();
        $subject = Subject::create(['name' => 'Physics', 'slug' => 'physics-mle', 'level' => 'SPM']);
        $course = Course::create(['title' => 'SPM Physics', 'subject_id' => $subject->id, 'teacher_id' => $this->teacher->id, 'level' => 'SPM', 'status' => 'published', 'price' => 50]);

        $this->parentUser = User::factory()->create(['role' => 'parent']);
        $this->studentUser = User::factory()->create(['role' => 'student']);
        $student = Student::factory()->create(['user_id' => $this->studentUser->id, 'parent_user_id' => $this->parentUser->id, 'status' => 'active', 'level' => 'SPM']);
        Enrollment::create(['student_id' => $student->id, 'course_id' => $course->id, 'status' => 'active', 'progress_pct' => 0]);

        $this->liveClass = LiveClass::create([
            'course_id' => $course->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Mechanics Session',
            'scheduled_at' => Carbon::parse('2026-10-16 10:00:00'),
            'duration_minutes' => 60,
            'meeting_url' => self::MEET,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function classEvent(User $user, string $role): array
    {
        $events = $this->actingAs($user)
            ->getJson(route('timetable.events', ['role' => $role, 'year' => 2026]))
            ->assertOk()
            ->json('events');

        $event = collect($events)->firstWhere('class_id', $this->liveClass->id);
        $this->assertNotNull($event);

        return $event;
    }

    public function test_student_timetable_event_links_to_the_join_route_not_meet(): void
    {
        $event = $this->classEvent($this->studentUser, 'student');

        $this->assertSame(route('student.classes.join', $this->liveClass->id), $event['meeting_url']);
    }

    public function test_a_student_asking_for_the_admin_feed_still_gets_only_the_join_route(): void
    {
        // The role used to come from ?role=, so role=admin handed a student
        // every class's raw Meet link.
        $events = $this->actingAs($this->studentUser)
            ->getJson(route('timetable.events', ['role' => 'admin', 'year' => 2026]))
            ->assertOk()
            ->json('events');

        $this->assertStringNotContainsString(self::MEET, json_encode($events));
        $event = collect($events)->firstWhere('class_id', $this->liveClass->id);
        $this->assertSame(route('student.classes.join', $this->liveClass->id), $event['meeting_url']);

        $parentEvents = $this->actingAs($this->parentUser)
            ->getJson(route('timetable.events', ['role' => 'admin', 'year' => 2026]))
            ->assertOk()
            ->json('events');
        $this->assertStringNotContainsString(self::MEET, json_encode($parentEvents));
    }

    public function test_parent_timetable_event_has_no_join_link(): void
    {
        $event = $this->classEvent($this->parentUser, 'parent');

        $this->assertNull($event['meeting_url']);
    }

    public function test_teacher_timetable_event_keeps_the_meet_link(): void
    {
        $event = $this->classEvent($this->teacher->user, 'teacher');

        $this->assertSame(self::MEET, $event['meeting_url']);
    }

    public function test_ics_gives_meet_link_only_to_admin_and_own_teacher(): void
    {
        $url = route('timetable.export-ics', $this->liveClass->id);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get($url)->assertOk()->assertSee(self::MEET, false);
        $this->actingAs($this->teacher->user)->get($url)->assertOk()->assertSee(self::MEET, false);

        $otherTeacher = Teacher::factory()->create(['application_status' => 'active'])->fresh();
        $this->actingAs($otherTeacher->user)->get($url)->assertOk()->assertDontSee(self::MEET, false);

        $this->actingAs($this->studentUser)->get($url)->assertOk()
            ->assertDontSee(self::MEET, false)
            ->assertSee(route('student.classes.join', $this->liveClass->id), false);

        $this->actingAs($this->parentUser)->get($url)->assertOk()->assertDontSee(self::MEET, false);
    }

    public function test_parent_pages_never_show_the_meet_link(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-20 09:00:00')); // class is now in the past

        foreach (['parent.classes', 'parent.attendance'] as $name) {
            if (! Route::has($name)) {
                continue;
            }
            $this->actingAs($this->parentUser)->get(route($name))->assertDontSee(self::MEET, false);
        }
    }
}
