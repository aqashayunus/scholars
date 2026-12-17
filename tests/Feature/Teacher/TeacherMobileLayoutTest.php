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
