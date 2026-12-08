<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningMaterial;
use App\Models\RecordedClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Who may open a teacher's learning material, and what the student Learning
 * page sends (8 Dec 2026). Before: any student could download any material
 * marked "all" by its id, any parent any material, ended classes still showed,
 * and every class's recordings were sent to every student.
 */
class LearningMaterialAccessTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;

    private Course $form5;

    private Course $year4;

    private LearningMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->teacher = Teacher::factory()->create(['application_status' => 'active']);
        $this->form5 = $this->course('LA BM', 'Form 5');
        $this->year4 = $this->course('LA BM', 'Year 4');
        $this->material = $this->material($this->form5, 'Published');
    }

    private function course(string $name, string $level): Course
    {
        $slug = str()->slug("{$name} {$level}");
        $subject = Subject::create(['name' => $name, 'slug' => $slug, 'code' => strtoupper(substr(md5($slug), 0, 6)),
            'education_type' => 'secondary', 'form_year' => $level, 'category' => 'Core', 'monthly_fee' => 69, 'is_active' => true]);

        return Course::create(['title' => "{$name} {$level}", 'teacher_id' => $this->teacher->id, 'subject_id' => $subject->id,
            'level' => $level, 'price' => 0, 'status' => 'published']);
    }

    private function material(Course $course, string $status): LearningMaterial
    {
        $path = UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')->store('materials', 'public');

        return LearningMaterial::create([
            'course_id' => $course->id, 'teacher_id' => $this->teacher->id, 'title' => "Notes {$course->title} {$status}",
            'type' => 'Notes', 'file_path' => $path, 'file_name' => 'notes.pdf', 'file_size' => 10240, 'file_type' => 'pdf',
            'visibility' => 'all', 'status' => $status,
        ]);
    }

    private function student(?Course $in = null, string $status = 'active'): Student
    {
        $student = Student::create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'level' => 'Form 5', 'status' => 'active']);
        if ($in) {
            Enrollment::create(['student_id' => $student->id, 'course_id' => $in->id])->forceFill(['status' => $status])->save();
        }

        return $student;
    }

    private function download(User $user, ?LearningMaterial $material = null): TestResponse
    {
        return $this->actingAs($user)->get(route('materials.download', ($material ?? $this->material)->id));
    }

    public function test_a_student_in_the_class_can_download(): void
    {
        $this->download(User::findOrFail($this->student($this->form5)->user_id))->assertOk();
    }

    public function test_a_student_of_another_class_cannot_download_even_when_visible_to_all(): void
    {
        $this->download(User::findOrFail($this->student($this->year4)->user_id))->assertForbidden();
        $this->download(User::findOrFail($this->student()->user_id))->assertForbidden();
    }

    public function test_an_unpublished_material_is_not_given_to_students(): void
    {
        $draft = $this->material($this->form5, 'Draft');
        $this->download(User::findOrFail($this->student($this->form5)->user_id), $draft)->assertForbidden();
    }

    public function test_an_ended_or_paused_class_no_longer_gives_its_materials(): void
    {
        $this->download(User::findOrFail($this->student($this->form5, EnrollmentStatus::Completed->value)->user_id))->assertForbidden();
        $this->download(User::findOrFail($this->student($this->form5, EnrollmentStatus::Dropped->value)->user_id))->assertForbidden();
    }

    public function test_only_a_parent_of_a_child_in_the_class_can_download(): void
    {
        $child = $this->student($this->form5);
        $parent = User::factory()->create(['role' => 'parent']);
        $child->parents()->attach($parent->id, ['relationship' => 'Mother', 'is_primary' => true, 'status' => 'active']);
        $this->download($parent)->assertOk();

        $otherParent = User::factory()->create(['role' => 'parent']);
        $this->download($otherParent)->assertForbidden();
    }

    public function test_the_teacher_and_admin_can_download(): void
    {
        $this->download(User::findOrFail($this->teacher->user_id))->assertOk();
        $this->download(User::factory()->create(['role' => 'admin']))->assertOk();
    }

    public function test_the_learning_page_shows_only_current_classes_materials_and_recordings(): void
    {
        $student = $this->student($this->form5);
        $ended = $this->material($this->year4, 'Published');
        Enrollment::create(['student_id' => $student->id, 'course_id' => $this->year4->id])
            ->forceFill(['status' => EnrollmentStatus::Completed->value])->save();

        $own = RecordedClass::create(['course_id' => $this->form5->id, 'subject_id' => $this->form5->subject_id, 'title' => 'Own recording', 'topic_name' => 'T', 'video_url' => 'https://videos.example.com/own', 'duration_minutes' => 30]);
        $other = RecordedClass::create(['course_id' => $this->year4->id, 'subject_id' => $this->year4->subject_id, 'title' => 'Other recording', 'topic_name' => 'T', 'video_url' => 'https://videos.example.com/other', 'duration_minutes' => 30]);

        $page = $this->actingAs(User::findOrFail($student->user_id))->get(route('student.learning'))->assertOk();

        $materialIds = collect($page->viewData('allMaterials'))->pluck('id')->all();
        $this->assertContains($this->material->id, $materialIds);
        $this->assertNotContains($ended->id, $materialIds);

        $recordingIds = collect($page->viewData('recordings'))->pluck('id')->all();
        $this->assertSame([$own->id], $recordingIds);
        $this->assertNotContains($other->id, $recordingIds);
        $page->assertDontSee('https://videos.example.com/other', false);
    }
}
