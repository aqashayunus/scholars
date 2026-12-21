<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Overall progress averages only the subjects that have quizzes; the others are not measured yet. */
class OverallProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parent = User::factory()->create(['role' => 'parent']);
        $this->student = Student::factory()->create(['parent_user_id' => $this->parent->id]);
    }

    private function subject(int $progress, bool $withQuiz): void
    {
        $course = Course::factory()->create();
        if ($withQuiz) {
            Question::factory()->create(['quiz_id' => Quiz::factory()->create(['course_id' => $course->id])->id]);
        }
        Enrollment::factory()->create(['student_id' => $this->student->id, 'course_id' => $course->id, 'status' => 'active', 'progress_pct' => $progress]);
    }

    private function assertOverall(?int $expected): void
    {
        foreach (['student.dashboard', 'student.progress'] as $route) {
            $this->assertSame($expected, $this->actingAs($this->student->user)->get(route($route))->assertOk()->viewData('overallProgress'), $route);
        }
        foreach (['parent.dashboard', 'parent.progress'] as $route) {
            $this->assertSame($expected, $this->actingAs($this->parent)->get(route($route))->assertOk()->viewData('overallProgress'), $route);
        }
        $children = $this->actingAs($this->parent)->get(route('parent.attendance'))->assertOk()->viewData('childrenStats');
        $this->assertSame($expected, $children->first()['progressPct'], 'parent.attendance');
    }

    public function test_subjects_without_quizzes_are_left_out(): void
    {
        $this->subject(80, true);
        $this->subject(0, false);
        $this->subject(40, false); // an old figure from before progress came from quizzes

        $this->assertOverall(80);

        // A quiz that is not done yet does count, as 0%.
        $this->subject(0, true);
        $this->assertOverall(40);
    }

    public function test_there_is_no_figure_until_a_subject_has_a_quiz(): void
    {
        $this->subject(0, false);

        $this->assertOverall(null);

        foreach (['student.dashboard' => $this->student->user, 'student.progress' => $this->student->user, 'parent.dashboard' => $this->parent, 'parent.progress' => $this->parent] as $route => $user) {
            $this->actingAs($user)->get(route($route))->assertSee('No quizzes yet')->assertDontSee('>%<', false);
        }
    }
}
