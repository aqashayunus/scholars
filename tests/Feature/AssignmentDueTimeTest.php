<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Student\AssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignmentDueTimeTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;

    private Course $course;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 15:00:00');
        $this->teacher = Teacher::factory()->create()->fresh();
        $this->course = Course::factory()->create(['teacher_id' => $this->teacher->id]);
        $this->student = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student'])->id, 'status' => 'active',
        ]);
        Enrollment::create([
            'student_id' => $this->student->id, 'course_id' => $this->course->id,
            'status' => 'active', 'enrolled_at' => now()->subMonth(),
        ]);
    }

    private function createTask(array $data = [])
    {
        return $this->actingAs($this->teacher->user)->post(route('teacher.tasks.store'), $data + [
            'course_id' => $this->course->id, 'title' => 'Essay', 'due_date' => '2026-12-16', 'due_time' => '17:30',
        ]);
    }

    private function overdueCount(): int
    {
        return app(AssignmentService::class)->tasksData($this->student)['overdueCount'];
    }

    public function test_the_due_time_is_saved_and_told_to_the_student(): void
    {
        $this->createTask()->assertSessionHasNoErrors();

        $this->assertSame('2026-12-16 17:30', Assignment::firstOrFail()->dueAt()->format('Y-m-d H:i'));
        $this->assertTrue(UserNotification::where('user_id', $this->student->user_id)
            ->where('message', 'like', '%16 Dec 2026, 5:30 PM%')->exists());
        $this->actingAs($this->student->user)->get(route('student.tasks'))->assertOk()->assertSee('5:30 PM');
        $this->actingAs($this->teacher->user)->get(route('teacher.tasks'))->assertOk()->assertSee('5:30 PM');
    }

    public function test_the_class_page_form_saves_the_due_time(): void
    {
        $this->actingAs($this->teacher->user)->post(route('teacher.classes.tasks.store', $this->course->id), [
            'title' => 'Homework', 'due_date' => '2026-12-18', 'due_time' => '08:15',
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-18 08:15', Assignment::firstOrFail()->dueAt()->format('Y-m-d H:i'));
    }

    public function test_a_task_turns_overdue_at_its_due_time(): void
    {
        $this->createTask();

        $this->assertSame(0, $this->overdueCount());
        $this->travelTo('2026-12-16 17:31:00');
        $this->assertSame(1, $this->overdueCount());
    }

    public function test_a_task_without_a_due_time_is_not_overdue_until_the_day_is_over(): void
    {
        $this->createTask(['due_time' => null])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->overdueCount());
        $this->travelTo('2026-12-17 00:00:01');
        $this->assertSame(1, $this->overdueCount());
    }

    public function test_a_due_time_that_has_passed_is_refused(): void
    {
        $this->createTask(['due_time' => '14:00'])->assertSessionHasErrors('due_time');

        $this->assertSame(0, Assignment::count());
        $this->assertSame(0, StudentAssignment::count());
    }

    public function test_editing_changes_the_due_time_and_keeps_it_when_not_sent(): void
    {
        $this->createTask();
        $task = Assignment::firstOrFail();
        $data = ['course_id' => $this->course->id, 'title' => 'Essay', 'due_date' => '2026-12-20'];

        $this->put(route('teacher.tasks.update', $task->id), $data)->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20 17:30', $task->fresh()->dueAt()->format('Y-m-d H:i'));

        $this->put(route('teacher.tasks.update', $task->id), $data + ['due_time' => '09:00'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20 09:00', $task->fresh()->dueAt()->format('Y-m-d H:i'));
    }
}
