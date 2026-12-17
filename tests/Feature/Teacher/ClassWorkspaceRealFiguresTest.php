<?php

namespace Tests\Feature\Teacher;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The class page used to show 100% attendance, "On Track" and "Active" for
 * every student, and the class average as every topic's score.
 */
class ClassWorkspaceRealFiguresTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacher = Teacher::factory()->create();
        $this->course = Course::factory()->create(['teacher_id' => $this->teacher->id]);
    }

    private function student(string $status = 'active'): Student
    {
        $student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $this->course->id, 'status' => $status]);

        return $student;
    }

    private function page()
    {
        return $this->actingAs($this->teacher->user)->get(route('teacher.classes.show', $this->course->id))->assertOk();
    }

    public function test_each_student_gets_their_own_attendance_tasks_and_status(): void
    {
        $here = $this->student();
        $dropped = $this->student('dropped');

        foreach (['attended', 'late', 'absent', 'pending_verification'] as $i => $status) {
            $class = LiveClass::create(['course_id' => $this->course->id, 'teacher_id' => $this->teacher->id, 'title' => 'C'.$i, 'scheduled_at' => now()->subDays($i + 1), 'duration_minutes' => 60]);
            StudentAttendance::create(['student_id' => $here->id, 'live_class_id' => $class->id, 'status' => $status]);
        }
        $done = Assignment::factory()->create(['course_id' => $this->course->id]);
        Assignment::factory()->create(['course_id' => $this->course->id]);
        StudentAssignment::create(['student_id' => $here->id, 'assignment_id' => $done->id, 'status' => 'submitted', 'submitted_at' => now()]);

        $page = $this->page();

        // Not verified yet is left out: 2 present of 3 marked.
        $this->assertSame(['attendance' => 67, 'tasks_total' => 2, 'tasks_done' => 1], $page->viewData('rosterStats')[$here->id]);
        $this->assertSame(['attendance' => null, 'tasks_total' => 2, 'tasks_done' => 0], $page->viewData('rosterStats')[$dropped->id]);
        $page->assertSee('67%')->assertSee('1 / 2 done')->assertSee('Dropped')->assertDontSee('100%</td>', false);
    }

    public function test_topic_averages_come_from_marked_tasks(): void
    {
        $student = $this->student();
        foreach ([['Algebra', 50, 20], ['Algebra', 50, 30], ['Geometry', 20, 18], ['Trigonometry', 10, null]] as [$topic, $total, $score]) {
            $task = Assignment::factory()->create(['course_id' => $this->course->id, 'topic' => $topic, 'total_marks' => $total]);
            StudentAssignment::create(['student_id' => $student->id, 'assignment_id' => $task->id, 'status' => $score === null ? 'submitted' : 'graded', 'score' => $score]);
        }

        $this->assertSame([
            ['topic' => 'Algebra', 'pct' => 50, 'marked' => 2],
            ['topic' => 'Geometry', 'pct' => 90, 'marked' => 1],
        ], $this->page()->viewData('topicMarks')->all());
    }

    public function test_nothing_is_invented_for_a_new_class(): void
    {
        $this->student();

        $page = $this->page();

        $this->assertNull($page->viewData('avgAttendancePct'));
        $page->assertSee('No progress to show yet')->assertSee('Topic averages appear here once you have marked some tasks.')->assertDontSee('All on track');
        $this->get(route('teacher.monitoring'))->assertOk()->assertSee('no attendance yet');
    }

    public function test_a_student_on_zero_percent_needs_attention_once_there_is_a_quiz(): void
    {
        $student = $this->student();
        $quiz = Quiz::factory()->create(['course_id' => $this->course->id]);
        Question::factory()->create(['quiz_id' => $quiz->id]);

        $page = $this->page()->assertDontSee('All on track');

        $this->assertSame([$student->id], $page->viewData('attentionList')->pluck('student_id')->all());
    }
}
