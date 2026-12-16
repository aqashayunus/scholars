<?php

namespace Tests\Feature;

use App\Enums\StudentAssignmentStatus;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\StudentAssignmentSubmission;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InteractiveAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $teacherUser;

    private Teacher $teacher;

    private User $studentUserA;

    private Student $studentA;

    private User $studentUserB;

    private Student $studentB;

    private Subject $subject;

    private Course $course;

    private Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // 1. Admin
        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@olympia.test',
            'role' => 'admin',
            'password' => Hash::make('password'),
        ]);

        // 2. Teacher
        $this->teacherUser = User::factory()->create([
            'name' => 'Cikgu Rahman',
            'email' => 'rahman@teacher.test',
            'role' => 'teacher',
            'password' => Hash::make('password'),
        ]);
        $this->teacher = Teacher::factory()->create([
            'user_id' => $this->teacherUser->id,
            'application_status' => 'active',
            'qualification' => 'Master of Mathematics',
        ]);

        // 3. Student A
        $this->studentUserA = User::factory()->create([
            'name' => 'Student A',
            'email' => 'studenta@olympia.test',
            'role' => 'student',
            'password' => Hash::make('password'),
        ]);
        $this->studentA = Student::factory()->create([
            'user_id' => $this->studentUserA->id,
            'level' => 'Form 4',
            'status' => 'active',
        ]);

        // 4. Student B
        $this->studentUserB = User::factory()->create([
            'name' => 'Student B',
            'email' => 'studentb@olympia.test',
            'role' => 'student',
            'password' => Hash::make('password'),
        ]);
        $this->studentB = Student::factory()->create([
            'user_id' => $this->studentUserB->id,
            'level' => 'Form 4',
            'status' => 'active',
        ]);

        // 5. Subject & Course
        $this->subject = Subject::create([
            'name' => 'Additional Mathematics',
            'slug' => 'add-math',
            'code' => 'ADM',
        ]);
        $this->course = Course::create([
            'title' => 'Add Math Form 4 Intensive',
            'teacher_id' => $this->teacher->id,
            'subject_id' => $this->subject->id,
            'level' => 'Form 4',
            'price' => 120,
        ]);

        // Enroll Student A in Course
        Enrollment::create([
            'student_id' => $this->studentA->id,
            'course_id' => $this->course->id,
            'status' => 'active',
        ]);

        // 6. Assignment with PDF file
        $pdfContent = "%PDF-1.4\n1 0 obj\n<<\n/Type /Catalog\n/Pages 2 0 R\n>>\nendobj\ntrailer\n<<\n/Root 1 0 R\n>>\n%%EOF";
        $pdfPath = 'assignments/test_assignment.pdf';
        Storage::disk('public')->put($pdfPath, $pdfContent);

        $this->assignment = Assignment::create([
            'course_id' => $this->course->id,
            'title' => 'Quadratic Equations Exercise 01',
            'type' => 'Assignment',
            'total_marks' => 100,
            'due_date' => now()->addDays(7)->toDateString(),
            'file_path' => $pdfPath,
            'file_name' => 'test_assignment.pdf',
            'file_size' => strlen($pdfContent),
            'is_interactive_pdf' => true,
        ]);
    }

    public function test_student_can_open_interactive_viewer_for_enrolled_assignment(): void
    {
        $response = $this->actingAs($this->studentUserA)
            ->get(route('student.assignments.interactive', $this->assignment->id));

        $response->assertStatus(200);
        $response->assertSee('Quadratic Equations Exercise 01');

        $this->assertDatabaseHas('student_assignments', [
            'student_id' => $this->studentA->id,
            'assignment_id' => $this->assignment->id,
        ]);

        $this->assertDatabaseHas('student_assignment_submissions', [
            'assignment_id' => $this->assignment->id,
            'student_id' => $this->studentA->id,
            'status' => 'draft',
        ]);
    }

    public function test_student_cannot_access_another_students_submission(): void
    {
        // Student A opens submission
        $this->actingAs($this->studentUserA)
            ->get(route('student.assignments.interactive', $this->assignment->id));

        $submissionA = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();

        // Student B tries to inspect Student A's submission state directly
        $response = $this->actingAs($this->studentUserB)
            ->get(route('student.submissions.init', $submissionA->id));

        $response->assertStatus(403);
    }

    public function test_unauthenticated_user_redirected_to_login(): void
    {
        $response = $this->get(route('student.assignments.interactive', $this->assignment->id));
        $response->assertRedirect('/login');
    }

    public function test_teacher_can_review_interactive_submission(): void
    {
        // Student A creates draft
        $sa = StudentAssignment::create([
            'student_id' => $this->studentA->id,
            'assignment_id' => $this->assignment->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $sub = StudentAssignmentSubmission::create([
            'student_assignment_id' => $sa->id,
            'assignment_id' => $this->assignment->id,
            'student_id' => $this->studentA->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->teacherUser)
            ->get(route('teacher.submissions.review', $sub->id));

        $response->assertStatus(200);
        $response->assertSee('Quadratic Equations Exercise 01');
    }

    public function test_teacher_cannot_review_submission_from_unrelated_course(): void
    {
        // Unrelated teacher
        $otherTeacherUser = User::factory()->create([
            'name' => 'Cikgu Siti',
            'email' => 'siti@teacher.test',
            'role' => 'teacher',
            'password' => Hash::make('password'),
        ]);
        $otherTeacher = Teacher::factory()->create([
            'user_id' => $otherTeacherUser->id,
            'application_status' => 'active',
            'qualification' => 'Bachelor of Education',
        ]);

        $sa = StudentAssignment::create([
            'student_id' => $this->studentA->id,
            'assignment_id' => $this->assignment->id,
            'status' => 'submitted',
        ]);
        $sub = StudentAssignmentSubmission::create([
            'student_assignment_id' => $sa->id,
            'assignment_id' => $this->assignment->id,
            'student_id' => $this->studentA->id,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($otherTeacherUser)
            ->get(route('teacher.submissions.review', $sub->id));

        $response->assertStatus(403);
    }

    public function test_admin_can_review_any_interactive_submission(): void
    {
        $sa = StudentAssignment::create([
            'student_id' => $this->studentA->id,
            'assignment_id' => $this->assignment->id,
            'status' => 'submitted',
        ]);
        $sub = StudentAssignmentSubmission::create([
            'student_assignment_id' => $sa->id,
            'assignment_id' => $this->assignment->id,
            'student_id' => $this->studentA->id,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('admin.submissions.review', $sub->id));

        $response->assertStatus(200);
        $response->assertSee('Quadratic Equations Exercise 01');
    }

    public function test_student_can_save_page_annotation_draft(): void
    {
        $this->actingAs($this->studentUserA)
            ->get(route('student.assignments.interactive', $this->assignment->id));

        $sub = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();

        $payload = [
            'annotation_json' => json_encode([
                'version' => 1,
                'strokes' => [
                    [
                        'id' => 'stroke-1',
                        'tool' => 'pen',
                        'color' => '#111827',
                        'width' => 3,
                        'points' => [[0.1, 0.2, 0.5], [0.15, 0.25, 0.5]],
                    ],
                ],
            ]),
            'stroke_count' => 1,
            'current_zoom' => 1.25,
            'total_pages' => 5,
        ];

        $response = $this->actingAs($this->studentUserA)
            ->putJson(route('student.submissions.pages.save', ['submission' => $sub->id, 'pageNumber' => 1]), $payload);

        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'page_number' => 1]);

        $this->assertDatabaseHas('submission_pages', [
            'submission_id' => $sub->id,
            'page_number' => 1,
            'stroke_count' => 1,
        ]);
    }

    public function test_malformed_annotation_payload_is_rejected(): void
    {
        $this->actingAs($this->studentUserA)
            ->get(route('student.assignments.interactive', $this->assignment->id));

        $sub = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();

        $response = $this->actingAs($this->studentUserA)
            ->putJson(route('student.submissions.pages.save', ['submission' => $sub->id, 'pageNumber' => 1]), [
                'annotation_json' => 'not-valid-json',
            ]);

        $response->assertStatus(422);
    }

    public function test_student_can_submit_assignment_and_it_locks(): void
    {
        $this->actingAs($this->studentUserA)
            ->get(route('student.assignments.interactive', $this->assignment->id));

        $sub = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();

        $fakePdf = UploadedFile::fake()->create('submission_final.pdf', 500, 'application/pdf');

        $response = $this->actingAs($this->studentUserA)
            ->postJson(route('student.submissions.submit', $sub->id), [
                'final_pdf' => $fakePdf,
            ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $sub->refresh();
        $this->assertEquals('submitted', $sub->status);
        $this->assertNotNull($sub->submitted_at);
        $this->assertTrue($sub->isLocked());

        // Verify parent StudentAssignment is also marked submitted
        $sa = StudentAssignment::where('student_id', $this->studentA->id)
            ->where('assignment_id', $this->assignment->id)
            ->firstOrFail();

        $this->assertEquals(StudentAssignmentStatus::Submitted, $sa->status);
    }

    public function test_submitted_assignment_rejects_further_page_saves(): void
    {
        $this->actingAs($this->studentUserA)
            ->get(route('student.assignments.interactive', $this->assignment->id));

        $sub = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();

        // Submit to lock it
        $this->actingAs($this->studentUserA)
            ->postJson(route('student.submissions.submit', $sub->id));

        // Attempt to save new strokes
        $response = $this->actingAs($this->studentUserA)
            ->putJson(route('student.submissions.pages.save', ['submission' => $sub->id, 'pageNumber' => 1]), [
                'annotation_json' => json_encode(['strokes' => []]),
            ]);

        $response->assertStatus(403);
    }

    public function test_teacher_can_upload_graded_task_and_authorized_users_can_download(): void
    {
        // 1. Create a StudentAssignment for Student A
        $sa = StudentAssignment::firstOrCreate(
            ['assignment_id' => $this->assignment->id, 'student_id' => $this->studentA->id],
            ['status' => 'submitted', 'submitted_at' => now()]
        );

        $fakeGradedPdf = UploadedFile::fake()->create('corrected_exam_a.pdf', 300, 'application/pdf');

        // 2. Teacher grades the assignment and uploads graded file
        $response = $this->actingAs($this->teacherUser)
            ->post(route('teacher.tasks.grade', ['assignmentId' => $this->assignment->id, 'studentId' => $this->studentA->id]), [
                'score' => 92,
                'status' => 'graded',
                'teacher_feedback' => 'Excellent reasoning in step 3!',
                'graded_file' => $fakeGradedPdf,
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        // 3. Verify StudentAssignment updated in database
        $sa->refresh();
        $this->assertEquals(92, $sa->score);
        $this->assertEquals(StudentAssignmentStatus::Graded, $sa->status);
        $this->assertEquals('Excellent reasoning in step 3!', $sa->teacher_feedback);
        $this->assertNotNull($sa->graded_file_path);
        $this->assertEquals('corrected_exam_a.pdf', $sa->graded_file_name);
        Storage::disk('public')->assertExists($sa->graded_file_path);

        // 4. Student A (owner) can download their graded file
        $downloadResponse = $this->actingAs($this->studentUserA)
            ->get(route('student-assignments.download-graded', $sa->id));

        $downloadResponse->assertStatus(200);

        // 5. Student B (unauthorized) cannot download Student A's graded file
        $forbiddenResponse = $this->actingAs($this->studentUserB)
            ->get(route('student-assignments.download-graded', $sa->id));

        $forbiddenResponse->assertStatus(403);

        // 6. Teacher can download the graded file
        $teacherDownload = $this->actingAs($this->teacherUser)
            ->get(route('student-assignments.download-graded', $sa->id));

        $teacherDownload->assertStatus(200);

        // 7. Admin can download the graded file
        $adminDownload = $this->actingAs($this->adminUser)
            ->get(route('student-assignments.download-graded', $sa->id));

        $adminDownload->assertStatus(200);
    }

    public function test_admin_can_upload_graded_task_and_receive_json_response(): void
    {
        $sa = StudentAssignment::firstOrCreate(
            ['assignment_id' => $this->assignment->id, 'student_id' => $this->studentA->id],
            ['status' => 'submitted', 'submitted_at' => now()]
        );

        $fakeGradedPdf = UploadedFile::fake()->create('admin_graded_notes.pdf', 400, 'application/pdf');

        $response = $this->actingAs($this->adminUser)
            ->post(route('admin.tasks.grade', ['assignmentId' => $this->assignment->id, 'studentId' => $this->studentA->id]), [
                'score' => 98,
                'teacher_feedback' => 'Flawless work across all sections.',
                'graded_file' => $fakeGradedPdf,
            ], ['X-Requested-With' => 'XMLHttpRequest']);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'graded_file_name' => 'admin_graded_notes.pdf',
        ]);

        $sa->refresh();
        $this->assertEquals(98, $sa->score);
        $this->assertEquals(StudentAssignmentStatus::Graded, $sa->status);
        $this->assertEquals('admin_graded_notes.pdf', $sa->graded_file_name);
        Storage::disk('public')->assertExists($sa->graded_file_path);
    }

    public function test_student_cannot_open_an_assignment_that_is_not_theirs(): void
    {
        $otherLevel = Assignment::create([
            'title' => 'Diagnostic Year 4', 'type' => 'Diagnostic Test', 'is_global' => true, 'target_level' => 'Year 4',
            'file_path' => $this->assignment->file_path, 'file_name' => 'test_assignment.pdf',
        ]);

        // Student B is not enrolled in the course; Year 4 is not their level.
        foreach ([$this->assignment, $otherLevel] as $assignment) {
            $this->actingAs($this->studentUserB)->get(route('student.assignments.interactive', $assignment->id))
                ->assertRedirect(route('student.tasks'));
            $this->actingAs($this->studentUserB)->get(route('student.assignments.pdf-stream', $assignment->id))->assertNotFound();
            $this->assertDatabaseMissing('student_assignments', ['student_id' => $this->studentB->id, 'assignment_id' => $assignment->id]);
        }
        $this->assertDatabaseMissing('student_assignment_submissions', ['student_id' => $this->studentB->id]);

        // The enrolled student gets the PDF, even before opening the Tasks page.
        $this->actingAs($this->studentUserA)->get(route('student.assignments.pdf-stream', $this->assignment->id))->assertOk();
    }

    public function test_a_task_for_selected_students_stays_with_those_students(): void
    {
        Enrollment::create(['student_id' => $this->studentB->id, 'course_id' => $this->course->id, 'status' => 'active']);
        $this->assignment->update(['assign_target' => 'selected']);
        StudentAssignment::create(['student_id' => $this->studentA->id, 'assignment_id' => $this->assignment->id, 'status' => 'pending']);

        $this->actingAs($this->studentUserB)->get(route('student.tasks'))->assertOk();
        $this->actingAs($this->studentUserB)->get(route('student.assignments.pdf-stream', $this->assignment->id))->assertNotFound();
        $this->assertDatabaseMissing('student_assignments', ['student_id' => $this->studentB->id, 'assignment_id' => $this->assignment->id]);

        $this->actingAs($this->studentUserA)->get(route('student.assignments.pdf-stream', $this->assignment->id))->assertOk();
    }

    public function test_the_review_page_paper_opens_for_the_own_teacher_and_admin_only(): void
    {
        $this->actingAs($this->studentUserA)->get(route('student.assignments.interactive', $this->assignment->id))->assertOk();
        $submission = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();
        $otherTeacherUser = User::factory()->create(['role' => 'teacher']);
        Teacher::factory()->create(['user_id' => $otherTeacherUser->id, 'application_status' => 'active']);
        $teacherPdf = route('teacher.submissions.source-pdf', $submission->id);
        $adminPdf = route('admin.submissions.source-pdf', $submission->id);

        $this->actingAs($this->teacherUser)->get(route('teacher.submissions.review', $submission->id))->assertOk()->assertSee($teacherPdf, false);
        $this->get($teacherPdf)->assertOk();
        $this->actingAs($this->adminUser)->get(route('admin.submissions.review', $submission->id))->assertOk()->assertSee($adminPdf, false);
        $this->get($adminPdf)->assertOk();

        $this->actingAs($otherTeacherUser)->get($teacherPdf)->assertForbidden();
        $this->actingAs($this->studentUserA)->get($teacherPdf)->assertForbidden();
        // The student link never worked for staff, so the review page must not use it.
        $this->actingAs($this->teacherUser)->get(route('student.assignments.pdf-stream', $this->assignment->id))->assertForbidden();
    }

    public function test_the_teacher_switch_is_saved_for_pdfs_and_can_be_changed(): void
    {
        $create = fn (string $title, string $file, array $extra) => $this->actingAs($this->teacherUser)->post(route('teacher.tasks.store'), [
            'course_id' => $this->course->id, 'type' => 'Assignment', 'title' => $title,
            'due_date' => now()->addDays(3)->toDateString(), 'file' => UploadedFile::fake()->createWithContent($file, '%PDF-1.4 test'),
        ] + $extra)->assertSessionHasNoErrors();

        $create('Switch on', 'paper.pdf', ['is_interactive_pdf' => '1']);
        $create('Switch off', 'paper.pdf', []);
        $create('Not a PDF', 'photo.png', ['is_interactive_pdf' => '1']);

        $on = Assignment::where('title', 'Switch on')->firstOrFail();
        $this->assertTrue($on->is_interactive_pdf);
        $this->assertFalse(Assignment::where('title', 'Switch off')->firstOrFail()->is_interactive_pdf);
        $this->assertFalse(Assignment::where('title', 'Not a PDF')->firstOrFail()->is_interactive_pdf);

        $edit = fn (array $extra) => $this->put(route('teacher.tasks.update', $on->id), [
            'course_id' => $this->course->id, 'title' => 'Switch on', 'due_date' => now()->addDays(3)->toDateString(),
        ] + $extra)->assertSessionHasNoErrors();
        $edit([]);
        $this->assertTrue($on->refresh()->is_interactive_pdf);
        $edit(['is_interactive_pdf' => '0']);
        $this->assertFalse($on->refresh()->is_interactive_pdf);
    }

    public function test_the_tasks_page_links_to_the_writing_page_only_while_it_can_be_used(): void
    {
        $seesLink = function (): bool {
            $html = $this->actingAs($this->studentUserA)->get(route('student.tasks'))->assertOk()->getContent();

            return str_contains($html, trim((string) json_encode(route('student.assignments.interactive', $this->assignment->id)), '"'));
        };

        $this->assertTrue($seesLink());
        $this->assignment->update(['is_interactive_pdf' => false]);
        $this->assertFalse($seesLink());
        $this->assignment->update(['is_interactive_pdf' => true]);
        StudentAssignment::where('student_id', $this->studentA->id)->update(['status' => 'submitted']);
        $this->assertFalse($seesLink());
    }

    public function test_the_teacher_gets_the_review_link_for_submitted_work_not_drafts(): void
    {
        $this->actingAs($this->studentUserA)->get(route('student.assignments.interactive', $this->assignment->id))->assertOk();
        $submission = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();
        $row = StudentAssignment::findOrFail($submission->student_assignment_id);
        $link = fn () => $this->actingAs($this->teacherUser)->get(route('teacher.tasks'))->assertOk()
            ->viewData('mappedTasks')[0]['roster'][0]['interactiveReviewUrl'] ?? null;

        // The student uploaded a file instead and left the on-screen answers as a draft.
        $row->update(['status' => 'submitted']);
        $this->assertNull($link());

        $submission->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->assertSame(route('teacher.submissions.review', $submission->id), $link());
    }

    public function test_an_old_draft_cannot_reset_a_grade(): void
    {
        $this->actingAs($this->studentUserA)->get(route('student.assignments.interactive', $this->assignment->id))->assertOk();
        $submission = StudentAssignmentSubmission::where('student_id', $this->studentA->id)->firstOrFail();
        $row = StudentAssignment::findOrFail($submission->student_assignment_id);

        foreach (['graded', 'late'] as $status) {
            $row->update(['status' => $status, 'score' => 80]);
            $this->postJson(route('student.submissions.submit', $submission->id))->assertStatus(422);
            $this->assertSame($status, $row->refresh()->status->value);
        }
    }
}
