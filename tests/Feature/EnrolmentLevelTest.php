<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\StudentRegistrationController;
use App\Models\Course;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Enrolment only ever uses subjects of the student's own Form / Year
 * (kept from the retired Level Clean-up tool, 2026-11-30).
 */
class EnrolmentLevelTest extends TestCase
{
    use RefreshDatabase;

    private function subject(string $name, string $formYear): Subject
    {
        $slug = str()->slug("el {$name} {$formYear}");

        return Subject::create([
            'name' => $name, 'slug' => $slug, 'code' => strtoupper(substr(md5($slug), 0, 6)),
            'education_type' => 'secondary', 'form_year' => $formYear, 'stage' => 'Lower Secondary',
            'category' => 'Core', 'monthly_fee' => 59, 'is_active' => true,
        ]);
    }

    public function test_subject_fits_level(): void
    {
        $this->assertTrue($this->subject('A', 'Form 3')->fitsLevel('Form 3'));
        $this->assertFalse($this->subject('B', 'Form 1')->fitsLevel('Form 3'));
        $this->assertTrue($this->subject('C', 'Form 4–5')->fitsLevel('Form 5'));
        $this->assertFalse($this->subject('D', 'Form 4-5')->fitsLevel('Form 3'));
        $this->assertFalse($this->subject('E', 'Form 4-5')->fitsLevel('Year 4'));
        $this->assertTrue($this->subject('F', '')->fitsLevel('Year 2'));
    }

    public function test_enrolment_never_falls_back_to_another_form(): void
    {
        $teacher = Teacher::factory()->create(['application_status' => 'active']);
        foreach ([['Geography', 'Form 1'], ['English', 'Form 1'], ['English', 'Form 3']] as [$name, $year]) {
            Course::create(['title' => $name, 'teacher_id' => $teacher->id, 'subject_id' => $this->subject($name, $year)->id,
                'level' => 'SPM', 'price' => 0, 'status' => 'published']);
        }
        $student = Student::factory()->create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'level' => 'Form 3']);

        // Only Form 1 has Geography: a Form 3 student asking for it must not get Form 1.
        StudentRegistrationController::enrollInSubjects($student, ['Geography', 'English'], 'Form 3');

        $years = $student->enrollments()->with('course.subject')->get()
            ->map(fn ($e) => $e->course->subject->name.'|'.$e->course->subject->form_year)->all();
        $this->assertSame(['English|Form 3'], $years);
    }
}
