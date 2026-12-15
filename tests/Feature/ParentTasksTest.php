<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Parents get a read-only Tasks page per child (15 Dec 2026): to do,
 * handed in, and graded with score, feedback and the graded file. Before,
 * the sidebar "Tasks" pointed to an anchor that didn't exist. Also: only
 * APPROVED parent links give access (a pending link request used to be
 * enough to download graded work), and the chosen child is remembered
 * across parent pages.
 */
class ParentTasksTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private Student $child;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-20 12:00:00'));
        Storage::fake('public');

        $teacher = Teacher::factory()->create(['application_status' => 'active'])->fresh();
        $subject = Subject::create(['name' => 'Physics', 'slug' => 'physics-tasks', 'level' => 'SPM']);
        $this->course = Course::create(['title' => 'SPM Physics', 'subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'level' => 'SPM', 'status' => 'published', 'price' => 50]);

        $this->parent = User::factory()->create(['role' => 'parent']);
        $this->child = $this->makeChild($this->parent, 'active');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeChild(User $parent, string $linkStatus): Student
    {
        $student = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
            'status' => 'active',
            'level' => 'SPM',
        ]);
        DB::table('parent_student')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'relationship' => 'Mother',
            'is_primary' => true, 'status' => $linkStatus, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Enrollment::create(['student_id' => $student->id, 'course_id' => $this->course->id, 'status' => 'active', 'progress_pct' => 0, 'enrolled_at' => now()->subMonth()]);

        return $student;
    }

    private function task(Student $student, string $title, string $status, array $extra = [], ?string $due = '2026-10-25'): StudentAssignment
    {
        $assignment = Assignment::create([
            'title' => $title, 'type' => 'Homework', 'course_id' => $this->course->id,
            'is_global' => false, 'due_date' => $due,
        ]);

        return StudentAssignment::create(array_merge([
            'student_id' => $student->id, 'assignment_id' => $assignment->id, 'status' => $status,
        ], $extra));
    }

    private function gradedTaskWithFile(Student $student): StudentAssignment
    {
        Storage::disk('public')->put('graded/marked.pdf', '%PDF-1.4 marked');

        return $this->task($student, 'Forces Worksheet', 'graded', [
            'score' => 85, 'teacher_feedback' => 'Great work on free-body diagrams.',
            'graded_file_path' => 'graded/marked.pdf', 'graded_file_name' => 'marked.pdf',
            'submitted_at' => now()->subDays(3),
        ]);
    }

    public function test_the_tasks_page_groups_the_childs_tasks_with_feedback_and_graded_file(): void
    {
        $this->task($this->child, 'Overdue Essay', 'pending', [], '2026-10-10');
        $this->task($this->child, 'Next Week Quiz Prep', 'pending');
        $this->task($this->child, 'Handed In Lab Report', 'submitted', ['submitted_at' => now()->subDay()]);
        $graded = $this->gradedTaskWithFile($this->child);

        $this->actingAs($this->parent)->get(route('parent.tasks'))
            ->assertOk()
            ->assertSeeInOrder(['To Do', 'Overdue Essay', 'Overdue', 'Handed In', 'Handed In Lab Report', 'Graded', 'Forces Worksheet'])
            ->assertSee('Next Week Quiz Prep')
            ->assertSee('85%')
            ->assertSee('Great work on free-body diagrams.')
            ->assertSee(route('student-assignments.download-graded', $graded->id), false);
    }

    public function test_a_parent_can_download_their_childs_graded_file(): void
    {
        $graded = $this->gradedTaskWithFile($this->child);

        $this->actingAs($this->parent)->get(route('student-assignments.download-graded', $graded->id))
            ->assertOk()
            ->assertDownload('marked.pdf');
    }

    public function test_a_pending_link_request_gives_no_access_to_the_child(): void
    {
        $stranger = User::factory()->create(['role' => 'parent']);
        $requested = $this->makeChild($stranger, 'pending');
        $graded = $this->gradedTaskWithFile($requested);

        $this->assertFalse($stranger->studentChildren()->where('students.id', $requested->id)->exists());
        $this->actingAs($stranger)->get(route('student-assignments.download-graded', $graded->id))->assertForbidden();
        $this->actingAs($stranger)->get(route('parent.tasks', ['child_id' => $requested->id]))->assertForbidden();
    }

    public function test_the_old_assignments_link_and_the_sidebar_lead_to_the_tasks_page(): void
    {
        $this->actingAs($this->parent)->get(route('parent.children.assignments', $this->child->id))
            ->assertRedirect(route('parent.tasks', ['child_id' => $this->child->id]));

        $this->actingAs($this->parent)->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee(route('parent.tasks'), false)
            ->assertDontSee('#tasks-section', false);
    }

    public function test_the_chosen_child_is_remembered_across_parent_pages(): void
    {
        $second = $this->makeChild($this->parent, 'active');
        $second->user->update(['name' => 'Second Kid']);
        $this->child->user->update(['name' => 'First Kid']);

        // Without a choice yet, the first child is shown.
        $this->actingAs($this->parent)->get(route('parent.tasks'))->assertOk()->assertSee("FIRST KID's");

        // Pick the second child on another page, then open Tasks with no child_id.
        $this->actingAs($this->parent)->get(route('parent.progress', ['child_id' => $second->id]))->assertOk();

        $this->actingAs($this->parent)->get(route('parent.tasks'))
            ->assertOk()
            ->assertSee("SECOND KID's")
            ->assertDontSee("FIRST KID's");
    }
}
