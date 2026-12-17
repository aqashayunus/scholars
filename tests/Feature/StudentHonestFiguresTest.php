<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\StudentAttendance;
use App\Services\AttendanceService;
use App\Services\Student\AssignmentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The student pages show what is really known, not sample text or guesses. */
class StudentHonestFiguresTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 12:00:00'); // a Wednesday

        $this->student = Student::factory()->create();
        $this->course = Course::factory()->create();
        Enrollment::factory()->create(['student_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active', 'enrolled_at' => '2026-11-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function open(string $route): string
    {
        return $this->actingAs($this->student->user)->get(route($route))->assertOk()->getContent();
    }

    private function task(string $title, string $due): StudentAssignment
    {
        $assignment = Assignment::factory()->create(['course_id' => $this->course->id, 'title' => $title, 'due_date' => $due]);

        return StudentAssignment::create(['student_id' => $this->student->id, 'assignment_id' => $assignment->id, 'status' => 'pending']);
    }

    public function test_learning_has_no_sample_quote_or_sample_notes(): void
    {
        $html = $this->open('student.learning');

        $this->assertStringNotContainsString('Teacher Recommendation', $html);
        $this->assertStringNotContainsString('Comprehensive Study Guide', $html);
        $this->assertStringContainsString('No notes for this subject yet.', $html);
    }

    public function test_home_does_not_guess_a_chapter(): void
    {
        $this->assertStringNotContainsString('Topic: Chapter', $this->open('student.dashboard'));
    }

    public function test_attendance_has_no_percentage_until_a_class_is_marked(): void
    {
        $rate = fn () => app(AttendanceService::class)->getStudentAttendanceStats($this->student)['pct'];

        $this->assertNull($rate());
        $this->assertStringContainsString('No attendance yet', $this->open('student.dashboard'));

        $class = LiveClass::create(['course_id' => $this->course->id, 'teacher_id' => $this->course->teacher_id, 'title' => 'C', 'scheduled_at' => now()->subDay(), 'duration_minutes' => 60]);
        $this->assertNull($rate());
        $this->assertStringContainsString('Not Marked Yet', $this->open('student.classes'));

        StudentAttendance::create(['student_id' => $this->student->id, 'live_class_id' => $class->id, 'status' => 'absent']);
        $this->assertSame(0, $rate());
        $this->assertStringNotContainsString('No attendance yet', $this->open('student.dashboard'));
    }

    public function test_progress_shows_the_feedback_teachers_wrote(): void
    {
        $this->assertStringContainsString('No teacher feedback received yet.', $this->open('student.progress'));

        $this->task('Essay 1', '2026-12-10')->update(['status' => 'graded', 'score' => 80, 'teacher_feedback' => 'Clear opening paragraph.']);
        StudentAssignment::create(['student_id' => Student::factory()->create()->id, 'assignment_id' => Assignment::first()->id, 'status' => 'graded', 'teacher_feedback' => 'For somebody else.']);

        $html = $this->open('student.progress');
        $this->assertStringContainsString('Clear opening paragraph.', $html);
        $this->assertStringNotContainsString('For somebody else.', $html);
        $this->assertStringNotContainsString('No teacher feedback received yet.', $html);
    }

    public function test_due_this_week_counts_only_this_week(): void
    {
        $count = fn () => app(AssignmentService::class)->tasksData($this->student)['dueThisWeekCount'];

        $this->task('Next month', '2027-01-15');
        $this->assertSame(0, $count());

        $this->task('Friday', '2026-12-18');
        $this->assertSame(1, $count());
    }
}
