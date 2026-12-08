<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Admin > Curriculum & Classes > Learning Materials (8 Dec 2026). The pill
 * replaced "Quiz Management", whose section now sits in Tasks & Diagnostic Tests.
 */
class LearningMaterialsAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LearningMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->admin = User::factory()->create(['role' => 'admin']);
        $teacherUser = User::factory()->create(['role' => 'teacher', 'name' => 'Cikgu Sharmila', 'email' => 'sharmila@example.test']);
        $teacher = Teacher::factory()->create(['user_id' => $teacherUser->id, 'application_status' => 'active']);
        $subject = Subject::create(['name' => 'LM Bahasa Melayu', 'slug' => 'lm-bm-f5', 'code' => 'LMBM05',
            'education_type' => 'secondary', 'form_year' => 'Form 5', 'category' => 'Core', 'monthly_fee' => 69, 'is_active' => true]);
        $course = Course::create(['title' => 'BM SPM Intensive', 'teacher_id' => $teacher->id, 'subject_id' => $subject->id,
            'level' => 'SPM', 'price' => 0, 'status' => 'published']);

        $path = UploadedFile::fake()->create('karangan-notes.pdf', 300, 'application/pdf')->store('materials', 'public');
        $this->material = LearningMaterial::create([
            'course_id' => $course->id, 'teacher_id' => $teacher->id, 'title' => 'Karangan Format Notes',
            'type' => 'Notes', 'topic' => 'Karangan', 'description' => 'Format and examples',
            'file_path' => $path, 'file_name' => 'karangan-notes.pdf', 'file_size' => 300 * 1024, 'file_type' => 'pdf',
            'visibility' => 'all', 'status' => 'Published',
        ]);
    }

    public function test_the_learning_materials_pill_replaces_quiz_management(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('id="subnav-courses-materials"', $html);
        $this->assertStringContainsString('id="panel-courses-materials"', $html);
        $this->assertStringNotContainsString('id="subnav-courses-quizzes"', $html);
        $this->assertStringNotContainsString('id="panel-courses-quizzes"', $html);

        // The quiz section now lives inside Tasks & Diagnostic Tests.
        $tasksPanel = strpos($html, 'id="panel-courses-tasks"');
        $quizSection = strpos($html, 'id="quiz-management-section"');
        $materialsPanel = strpos($html, 'id="panel-courses-materials"');
        $this->assertNotFalse($quizSection);
        $this->assertTrue($tasksPanel < $quizSection && $quizSection < $materialsPanel);
    }

    public function test_admin_sees_each_upload_with_its_details(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Karangan Format Notes')
            ->assertSee('CIKGU SHARMILA') // names are stored in capitals
            ->assertSee('sharmila@example.test')
            ->assertSee('BM SPM Intensive')
            ->assertSee('LM Bahasa Melayu')
            ->assertSee('karangan-notes.pdf')
            ->assertSee('PDF · 300 KB', false)
            ->assertSee(route('materials.download', $this->material->id), false)
            ->assertDontSee('File missing on server')
            ->assertDontSee('Teachers Uploading'); // the 4 summary cards were removed (8 Dec 2026)
    }

    public function test_a_material_whose_file_is_gone_is_flagged(): void
    {
        Storage::disk('public')->delete($this->material->file_path);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('File missing on server');
    }

    public function test_admin_can_download_the_file(): void
    {
        $this->actingAs($this->admin)->get(route('materials.download', $this->material->id))
            ->assertOk()
            ->assertDownload('karangan-notes.pdf');
    }
}
