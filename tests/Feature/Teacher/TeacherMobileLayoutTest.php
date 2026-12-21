<?php

namespace Tests\Feature\Teacher;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\UserNotification;
use App\Services\Teacher\OverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The phone layout of the teacher portal: the bottom tab bar, its "More"
 * panel and the top bar are on every page, next to the desktop layout.
 */
class TeacherMobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'home' => ['teacher.dashboard', 'Home'],
            'classes' => ['teacher.classes', 'Classes'],
            'tasks' => ['teacher.tasks', 'Tasks'],
            'students' => ['teacher.students', 'Students'],
            'timetable' => ['teacher.timetable', null],
            'materials' => ['teacher.materials', null],
            'recordings' => ['teacher.recordings', null],
            'monitoring' => ['teacher.monitoring', null],
            'claims' => ['teacher.claims', null],
            'profile' => ['teacher.profile', null],
        ];
    }

    #[DataProvider('pages')]
    public function test_every_page_has_the_phone_navigation(string $route, ?string $activeTab): void
    {
        $teacher = Teacher::factory()->create();

        $html = $this->actingAs($teacher->user)->get(route($route))->assertOk()->getContent();

        $this->assertStringContainsString('m-tabbar', $html);
        foreach (['teacher.timetable', 'teacher.materials', 'teacher.recordings', 'teacher.monitoring', 'teacher.claims', 'teacher.profile', 'logout'] as $link) {
            $this->assertStringContainsString(route($link), $html);
        }

        preg_match_all('/<a href="[^"]*" class="m-tab is-active"\s+aria-current="page"\s*>.*?<span>(\w+)<\/span>/s', $html, $active);
        $this->assertSame($activeTab ? [$activeTab] : [], $active[1]);
    }

    #[DataProvider('pages')]
    public function test_every_page_has_the_shared_phone_look(string $route): void
    {
        $teacher = Teacher::factory()->create();

        $html = $this->actingAs($teacher->user)->get(route($route))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<body class="[^"]*\bm-app m-teacher\b/', $html);
        foreach (['m-large', 'm-chat-top', 'Parents</button>'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
    }

    public function test_home_counts_a_student_of_two_classes_once_and_shows_the_next_class(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $teacher = Teacher::factory()->create();
        $student = Student::factory()->create();
        foreach (['Algebra', 'Geometry'] as $title) {
            $course = Course::factory()->create(['teacher_id' => $teacher->id, 'title' => $title]);
            Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $course->id]);
        }

        $this->actingAs($teacher->user)->get(route('teacher.dashboard'))->assertOk()
            ->assertViewHas('totalStudents', 1)
            ->assertSee('<b>1</b><span>Student</span>', false)
            ->assertSee('No more classes today');

        $class = LiveClass::create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'title' => 'Angles', 'scheduled_at' => now()->addDay(), 'duration_minutes' => 60, 'status' => 'upcoming']);
        $this->get(route('teacher.dashboard'))->assertOk()
            ->assertSeeInOrder(['Next class tomorrow', 'Angles', 'See scheduled classes']);

        $class->update(['scheduled_at' => now()->addHours(2)]);
        $this->get(route('teacher.dashboard'))->assertOk()
            ->assertSee('m-hero-title font-heading">Angles', false)
            ->assertDontSee('See scheduled classes');
    }

    public function test_classes_are_rows_and_a_session_carries_its_actions(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);
        $base = ['course_id' => $course->id, 'teacher_id' => $teacher->id, 'duration_minutes' => 45];
        LiveClass::create($base + ['title' => "Pupil's choice", 'scheduled_at' => now()->addDays(2), 'status' => 'upcoming']);
        LiveClass::create($base + ['title' => 'Called off', 'scheduled_at' => now()->addDays(3), 'status' => 'cancelled']);
        $past = LiveClass::create($base + ['title' => 'Done already', 'scheduled_at' => now()->subDays(2), 'status' => 'completed']);

        $html = $this->actingAs($teacher->user)->get(route('teacher.classes'))->assertOk()->getContent();

        $this->assertStringContainsString('<a href="'.route('teacher.classes.show', $course->id).'" class="m-row">', $html);
        $this->assertSame(3, preg_match_all('/class="m-row" @click="session = JSON\.parse/', $html));
        $this->assertStringContainsString('session_id='.$past->id, $html);
        $this->assertSame(1, substr_count($html, 'm-pill--bad">Cancelled<'));
    }

    public function test_the_class_page_opens_with_its_next_session(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);

        $this->actingAs($teacher->user)->get(route('teacher.classes.show', $course->id))->assertOk()->assertSee('No class scheduled');

        LiveClass::create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'title' => 'Angles', 'scheduled_at' => now()->addDay(), 'duration_minutes' => 60, 'status' => 'upcoming']);
        $this->get(route('teacher.classes.show', $course->id))->assertOk()->assertSeeInOrder(['Next class tomorrow', 'm-hero-sub">Angles'], false);
    }

    public function test_the_bell_shows_unread_notifications_in_both_layouts(): void
    {
        $teacher = Teacher::factory()->create();
        UserNotification::create(['user_id' => $teacher->user_id, 'type' => 'submission', 'title' => 'New homework handed in', 'message' => 'Please mark it']);

        $html = $this->actingAs($teacher->user)->get(route('teacher.dashboard'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'New homework handed in'));
    }

    public function test_monitoring_gets_the_real_records_behind_the_percentages(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);
        $student = Student::factory()->create();
        $student->user->update(['name' => 'Nur Aina Sofea']);
        Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $course->id]);

        foreach (['attended', 'late', 'absent'] as $i => $status) {
            $class = LiveClass::create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'title' => 'C'.$i, 'scheduled_at' => now()->startOfMonth()->addDays($i + 1), 'duration_minutes' => 60]);
            StudentAttendance::create(['student_id' => $student->id, 'live_class_id' => $class->id, 'status' => $status]);
        }
        foreach (['pending', 'submitted', 'graded'] as $status) {
            StudentAssignment::create(['student_id' => $student->id, 'assignment_id' => Assignment::factory()->create(['course_id' => $course->id])->id, 'status' => $status]);
        }

        $row = app(OverviewService::class)->buildStudentData($teacher->fresh())[0];

        $this->assertSame('NA', $row['initials']);
        $this->assertSame([3, 2, 1], [$row['total_classes'], $row['attended_count'], $row['absent_count']]);
        $this->assertSame([3, 2, 1], [$row['total_tasks'], $row['completed_tasks'], $row['pending_tasks']]);
        $this->assertSame('1 Pending', $row['pendingTasks']);
    }
}
