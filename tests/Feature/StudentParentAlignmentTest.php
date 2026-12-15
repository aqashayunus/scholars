<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Parent\AcademicProgressService;
use App\Services\Student\ClassScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A child's student pages and their parent's pages must tell the same story.
 * Before 15 Dec 2026 the student side had its own attendance formula (it
 * counted cancelled and not-yet-marked classes as missed, and its Classes
 * card was always "No Classes Held Yet"), and the Classes pages and the
 * student dashboard showed the course's teacher instead of the class's
 * assigned (relief) teacher.
 */
class StudentParentAlignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $studentUser;

    private User $parentUser;

    private Student $student;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-20 12:00:00'));

        $courseTeacher = Teacher::factory()->create(['application_status' => 'active'])->fresh();
        $courseTeacher->user->update(['name' => 'Cikgu Course']);
        $subject = Subject::create(['name' => 'Physics', 'slug' => 'physics-align', 'level' => 'SPM']);
        $this->course = Course::create(['title' => 'SPM Physics', 'subject_id' => $subject->id, 'teacher_id' => $courseTeacher->id, 'level' => 'SPM', 'status' => 'published', 'price' => 50]);

        $this->parentUser = User::factory()->create(['role' => 'parent']);
        $this->studentUser = User::factory()->create(['role' => 'student']);
        $this->student = Student::factory()->create(['user_id' => $this->studentUser->id, 'parent_user_id' => $this->parentUser->id, 'status' => 'active', 'level' => 'SPM']);
        Enrollment::create(['student_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active', 'progress_pct' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeClass(string $at, array $extra = []): LiveClass
    {
        return LiveClass::create(array_merge([
            'course_id' => $this->course->id,
            'title' => 'Session '.$at,
            'scheduled_at' => Carbon::parse($at),
            'duration_minutes' => 60,
        ], $extra));
    }

    private function mark(LiveClass $class, string $status): void
    {
        StudentAttendance::create(['student_id' => $this->student->id, 'live_class_id' => $class->id, 'status' => $status]);
    }

    /**
     * October so far: attended, late, absent, one not marked yet, one
     * cancelled; one more class later in the month. Standard formula:
     * present 2 of 3 finalised = 67%. The old student formula said 2 of 5 = 40%.
     */
    private function seedOctober(): void
    {
        $this->mark($this->makeClass('2026-10-01 10:00'), 'attended');
        $this->mark($this->makeClass('2026-10-05 10:00'), 'late');
        $this->mark($this->makeClass('2026-10-08 10:00'), 'absent');
        $this->makeClass('2026-10-12 10:00');
        $this->makeClass('2026-10-14 10:00', ['status' => 'cancelled']);
        $this->makeClass('2026-10-27 10:00');
    }

    public function test_student_and_parent_get_the_same_attendance_numbers(): void
    {
        $this->seedOctober();

        $studentStats = app(ClassScheduleService::class)->attendanceStats($this->student);
        $parentStats = app(AcademicProgressService::class)->getAttendanceStats($this->student);

        $this->assertSame($parentStats, $studentStats);
        $this->assertSame(67, $studentStats['pct']);
        $this->assertSame(1, $studentStats['pending']);
    }

    public function test_the_student_classes_card_shows_the_month_instead_of_no_classes_held(): void
    {
        $this->seedOctober();

        $this->actingAs($this->studentUser)->get(route('student.classes'))
            ->assertOk()
            ->assertDontSee('No Classes Held Yet')
            ->assertSee('67% Attendance')
            ->assertSee('(1 late)')
            ->assertSee('Waiting for teacher to mark');

        $this->actingAs($this->parentUser)->get(route('parent.classes'))
            ->assertOk()
            ->assertSee('67%');
    }

    public function test_a_relief_teacher_is_shown_on_student_and_parent_class_pages(): void
    {
        $relief = Teacher::factory()->create(['application_status' => 'active'])->fresh();
        $relief->user->update(['name' => 'Cikgu Relief']);
        $this->makeClass('2026-10-21 10:00', ['teacher_id' => $relief->id]);

        $this->actingAs($this->studentUser)->get(route('student.classes'))->assertOk()->assertSee('CIKGU RELIEF');
        $this->actingAs($this->studentUser)->get(route('student.dashboard'))->assertOk()->assertSee('CIKGU RELIEF');
        $this->actingAs($this->parentUser)->get(route('parent.classes'))->assertOk()->assertSee('CIKGU RELIEF');
    }

    public function test_a_class_without_its_own_teacher_shows_the_course_teacher(): void
    {
        $class = $this->makeClass('2026-10-21 10:00')->load('teacher.user', 'course.teacher.user');

        $this->assertSame('CIKGU COURSE', $class->teacherName());

        $this->actingAs($this->parentUser)->get(route('parent.classes'))->assertOk()->assertSee('CIKGU COURSE');
    }
}
