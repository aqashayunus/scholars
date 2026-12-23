<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\StudentRegistrationController;
use App\Models\Course;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Admin\CurriculumService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A new class gets its own subject's active teacher or none, never a teacher
 * of another subject; the admin home lists the classes that need a teacher.
 */
class EnrolmentTeacherTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->student = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student', 'name' => 'Aina'])->id, 'level' => 'Form 4',
        ]);
        $this->teacher(); // the first teacher in the database, who teaches none of these subjects
    }

    private function teacher(string $status = 'active', bool $userActive = true): Teacher
    {
        $user = User::factory()->create(['role' => 'teacher']);
        $user->forceFill(['is_active' => $userActive])->save();
        $teacher = Teacher::factory()->create(['user_id' => $user->id]);
        $teacher->forceFill(['application_status' => $status])->save();

        return $teacher;
    }

    private function subject(string $name): Subject
    {
        return Subject::create([
            'name' => $name, 'slug' => str()->slug("et {$name}"), 'code' => strtoupper(substr(md5($name), 0, 6)),
            'education_type' => 'secondary', 'form_year' => 'Form 4', 'stage' => 'Upper Secondary',
            'category' => 'Core', 'monthly_fee' => 59, 'is_active' => true,
        ]);
    }

    /** @param array<int, string> $names */
    private function enrol(array $names): void
    {
        StudentRegistrationController::enrollInSubjects($this->student, $names, 'Form 4');
    }

    public function test_a_new_class_without_a_subject_teacher_stays_unassigned_and_is_listed_for_admin(): void
    {
        $astronomy = $this->subject('Astronomy');

        $this->enrol(['Astronomy']);

        $course = Course::where('subject_id', $astronomy->id)->sole();
        $this->assertNull($course->teacher_id);
        $this->assertSame(1, $this->student->enrollments()->count());
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('1 class with students but no teacher')
            ->assertSee('Classes without a teacher')
            ->assertSee('No teacher yet');

        // Choosing a teacher clears it.
        $course->update(['teacher_id' => $this->teacher()->id]);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('with students but no teacher')
            ->assertDontSee('Classes without a teacher');
    }

    public function test_a_new_class_gets_the_subjects_active_teacher(): void
    {
        $astronomy = $this->subject('Astronomy');
        $left = $this->teacher('inactive');
        $blocked = $this->teacher('active', false);
        $active = $this->teacher();
        $astronomy->teachers()->attach([$left->id, $blocked->id, $active->id]);

        $this->enrol(['Astronomy']);

        $this->assertSame($active->id, Course::where('subject_id', $astronomy->id)->sole()->teacher_id);
        $this->assertSame(0, Course::needsTeacher()->count());
    }

    public function test_only_classes_with_current_students_need_a_teacher(): void
    {
        $course = Course::create(['title' => 'Astronomy F4', 'teacher_id' => null, 'subject_id' => $this->subject('Astronomy')->id,
            'level' => 'Form 4', 'price' => 0, 'status' => 'published']);
        $this->assertSame(0, Course::needsTeacher()->count());

        $this->enrol(['Astronomy']);
        $this->assertSame([$course->id], Course::needsTeacher()->pluck('id')->all());

        $this->student->enrollments()->update(['status' => 'dropped']);
        $this->assertSame(0, Course::needsTeacher()->count());
    }

    public function test_course_catalog_auto_teacher_is_the_subjects_or_nobody(): void
    {
        $data = ['title' => 'Astronomy F4', 'level' => 'Form 4', 'price' => 0, 'status' => 'published'];
        $astronomy = $this->subject('Astronomy');
        $this->assertNull(app(CurriculumService::class)->createCourse($data + ['subject_id' => $astronomy->id])->teacher_id);

        $teacher = $this->teacher();
        $astronomy->teachers()->attach($teacher->id);
        $this->assertSame($teacher->id, app(CurriculumService::class)->createCourse($data + ['subject_id' => $astronomy->id])->teacher_id);
    }
}
