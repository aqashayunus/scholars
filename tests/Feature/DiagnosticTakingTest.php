<?php

namespace Tests\Feature;

use App\Enums\StudentAssignmentStatus;
use App\Models\Assignment;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\User;
use App\Services\Admin\DashboardMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Diagnostic audit, 8 Dec 2026: who may take a test, saving answers while
 * taking it, handing in once, and admins seeing tests that need marking.
 */
class DiagnosticTakingTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private User $user;

    private Assignment $test;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'student', 'is_active' => true]);
        $this->student = Student::create(['user_id' => $this->user->id, 'level' => 'Form 4', 'status' => 'active']);
        $this->test = $this->diagnostic('Form 4');
    }

    private function diagnostic(string $level): Assignment
    {
        return Assignment::create([
            'title' => "Diagnostic {$level}", 'type' => 'Diagnostic Test', 'time_limit_minutes' => 20,
            'total_questions' => 2, 'is_global' => true, 'target_level' => $level,
            'answer_key' => ['1' => 'A', '2' => 'B'],
        ]);
    }

    private function row(): ?StudentAssignment
    {
        return StudentAssignment::where('student_id', $this->student->id)->where('assignment_id', $this->test->id)->first();
    }

    public function test_the_students_own_level_test_opens(): void
    {
        $this->actingAs($this->user)->get(route('student.diagnostic.take', $this->test->id))->assertOk();
        $this->assertNotNull($this->row());
    }

    public function test_another_levels_test_cannot_be_opened_downloaded_saved_or_submitted(): void
    {
        $other = $this->diagnostic('Year 4');

        $this->actingAs($this->user)->get(route('student.diagnostic.take', $other->id))->assertRedirect(route('student.tasks'));
        $this->actingAs($this->user)->get(route('student.diagnostic.pdf', $other->id))->assertNotFound();
        $this->actingAs($this->user)->postJson(route('student.diagnostic.save-draft', $other->id), ['answers' => ['1' => 'A']])->assertNotFound();
        $this->actingAs($this->user)->postJson(route('student.diagnostic.submit', $other->id), ['answers' => ['1' => 'A']])->assertNotFound();

        $this->assertSame(0, StudentAssignment::where('student_id', $this->student->id)->where('assignment_id', $other->id)->count());
    }

    public function test_saved_answers_and_time_come_back_after_a_reload(): void
    {
        $this->actingAs($this->user)
            ->postJson(route('student.diagnostic.save-draft', $this->test->id), ['answers' => ['1' => 'A', '2' => 'C'], 'time_taken_seconds' => 300])
            ->assertOk();

        $row = $this->row();
        $this->assertSame(['1' => 'A', '2' => 'C'], $row->answers_json);
        $this->assertSame(300, $row->time_taken_seconds);

        $page = $this->actingAs($this->user)->get(route('student.diagnostic.take', $this->test->id))->assertOk();
        $this->assertSame(300, $page->viewData('elapsedSeconds'));
        $this->assertSame(['1' => 'A', '2' => 'C'], $page->viewData('draftAnswers'));
    }

    public function test_the_clock_never_goes_backwards_and_stops_at_the_limit(): void
    {
        $url = route('student.diagnostic.save-draft', $this->test->id);
        $this->actingAs($this->user)->postJson($url, ['answers' => [], 'time_taken_seconds' => 600])->assertOk();
        $this->actingAs($this->user)->postJson($url, ['answers' => [], 'time_taken_seconds' => 10])->assertOk();
        $this->assertSame(600, $this->row()->time_taken_seconds);

        $this->actingAs($this->user)->postJson($url, ['answers' => [], 'time_taken_seconds' => 99999])->assertOk();
        $this->assertSame(1200, $this->row()->time_taken_seconds); // 20 minutes
    }

    public function test_a_test_is_handed_in_once_and_a_second_submit_changes_nothing(): void
    {
        $url = route('student.diagnostic.submit', $this->test->id);
        $this->actingAs($this->user)->postJson($url, ['answers' => ['1' => 'A', '2' => 'B']])->assertOk()->assertJsonPath('score', 100);

        $this->actingAs($this->user)->postJson($url, ['answers' => ['1' => 'C', '2' => 'C']])
            ->assertStatus(409)
            ->assertJsonPath('already_submitted', true);
        $this->assertSame(100, $this->row()->score);

        $this->actingAs($this->user)->postJson(route('student.diagnostic.save-draft', $this->test->id), ['answers' => ['1' => 'C']])
            ->assertStatus(409);
    }

    public function test_a_teachers_marks_are_not_overwritten_by_a_late_submit(): void
    {
        StudentAssignment::create(['student_id' => $this->student->id, 'assignment_id' => $this->test->id,
            'status' => StudentAssignmentStatus::Graded, 'score' => 90, 'submitted_at' => now()]);

        $this->actingAs($this->user)->postJson(route('student.diagnostic.submit', $this->test->id), ['answers' => ['1' => 'C']])
            ->assertStatus(409);
        $this->assertSame(90, $this->row()->score);
    }

    public function test_a_test_waiting_for_marking_shows_to_admin_with_its_answers_button(): void
    {
        StudentAssignment::create(['student_id' => $this->student->id, 'assignment_id' => $this->test->id,
            'status' => StudentAssignmentStatus::PendingReview, 'score' => 40, 'submitted_at' => now()]);

        $rows = collect(app(DashboardMetricsService::class)->build($this->test->id)['allDiagnosticStudents']);
        $row = $rows->firstWhere('student_id', $this->student->id);

        $this->assertTrue($row->is_completed);
        $this->assertTrue($row->needs_marking);
        $this->assertSame('Needs marking', $row->status);
        $this->assertSame(40, $row->score);
    }

    public function test_the_tasks_page_shows_a_finished_test_as_completed(): void
    {
        StudentAssignment::create(['student_id' => $this->student->id, 'assignment_id' => $this->test->id,
            'status' => StudentAssignmentStatus::Graded, 'score' => 85, 'submitted_at' => now()]);

        $this->actingAs($this->user)->get(route('student.tasks'))
            ->assertOk()
            ->assertSee('Score: 85%')
            ->assertDontSee('Take Test');
    }
}
