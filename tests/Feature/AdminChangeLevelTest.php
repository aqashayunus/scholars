<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Admin\CourseRosterService;
use App\Services\Student\ClassScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin > Student Relationship & Linkages > Academic Level > Change:
 * a Form 3 student asks to move to Form 4 mid-year.
 */
class AdminChangeLevelTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private User $admin;

    /** @var array<string, array<string, Subject>> */
    private array $subjects = [];

    protected function setUp(): void
    {
        parent::setUp();

        $teacher = Teacher::factory()->create(['application_status' => 'active']);
        foreach (['Form 3', 'Form 4'] as $level) {
            foreach (['CL Maths', 'CL Science', 'CL Art'] as $name) {
                $slug = str()->slug("{$name} {$level}");
                $s = Subject::create(['name' => $name, 'slug' => $slug, 'code' => strtoupper(substr(md5($slug), 0, 6)),
                    'education_type' => 'secondary', 'form_year' => $level, 'category' => 'Core', 'monthly_fee' => 69, 'is_active' => true]);
                Course::create(['title' => "{$name} {$level}", 'teacher_id' => $teacher->id, 'subject_id' => $s->id, 'level' => $level, 'price' => 0, 'status' => 'published']);
                $this->subjects[$level][$name] = $s;
            }
        }

        $this->student = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
            'level' => 'Form 3', 'status' => 'active',
        ]);
        foreach (['CL Maths', 'CL Science'] as $name) {
            Enrollment::create(['student_id' => $this->student->id, 'course_id' => $this->course('Form 3', $name)->id])
                ->forceFill(['status' => 'active'])->save();
        }
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function course(string $level, string $name): Course
    {
        return $this->subjects[$level][$name]->courses()->firstOrFail();
    }

    private function enrolment(string $level, string $name): ?string
    {
        $e = Enrollment::where('student_id', $this->student->id)->where('course_id', $this->course($level, $name)->id)->first();

        return $e?->status instanceof EnrollmentStatus ? $e->status->value : $e?->status;
    }

    public function test_options_list_levels_subjects_and_current_subjects(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('admin.students.level', $this->student->id))
            ->assertOk()
            ->assertJsonPath('level', 'Form 3')
            ->assertJsonPath('current_subjects', ['CL Maths', 'CL Science'])
            ->assertJsonCount(3, 'subjects.Form 4');
    }

    public function test_admin_moves_student_from_form_3_to_form_4_without_an_invoice(): void
    {
        $ids = [$this->subjects['Form 4']['CL Maths']->id, $this->subjects['Form 4']['CL Science']->id];

        $this->actingAs($this->admin)
            ->postJson(route('admin.students.level.update', $this->student->id), ['level' => 'Form 4', 'subject_ids' => $ids])
            ->assertOk()
            ->assertJsonPath('level', 'Form 4');

        $this->assertSame('Form 4', $this->student->fresh()->level);
        $this->assertSame('active', $this->enrolment('Form 4', 'CL Maths'));
        $this->assertSame('active', $this->enrolment('Form 4', 'CL Science'));
        $this->assertNull($this->enrolment('Form 4', 'CL Art'));
        $this->assertSame('completed', $this->enrolment('Form 3', 'CL Maths'));
        $this->assertSame('completed', $this->enrolment('Form 3', 'CL Science'));
        $this->assertSame(0, Invoice::where('student_id', $this->student->id)->count());
    }

    private function moveToForm4(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.students.level.update', $this->student->id), [
                'level' => 'Form 4',
                'subject_ids' => [$this->subjects['Form 4']['CL Maths']->id, $this->subjects['Form 4']['CL Science']->id],
            ])
            ->assertOk();
    }

    private function liveClass(string $level, string $name): LiveClass
    {
        return LiveClass::create([
            'course_id' => $this->course($level, $name)->id, 'teacher_id' => $this->course($level, $name)->teacher_id,
            'title' => "{$name} {$level}", 'scheduled_at' => Carbon::parse('2026-12-09 09:00:00'), 'duration_minutes' => 60,
            'meeting_url' => 'https://meet.google.com/aaa-bbbb-ccc',
        ]);
    }

    /** 8 Dec 2026: an ended (Completed) class still gave the student its live classes. */
    public function test_after_the_move_the_old_level_classes_are_no_longer_given(): void
    {
        $old = $this->liveClass('Form 3', 'CL Maths');
        $new = $this->liveClass('Form 4', 'CL Maths');

        $this->moveToForm4();

        $ids = ClassScheduleService::getStudentLiveClassesQuery($this->student->fresh())->pluck('live_classes.id')->all();
        $this->assertContains($new->id, $ids);
        $this->assertNotContains($old->id, $ids);
    }

    public function test_a_paused_family_does_not_get_its_classes(): void
    {
        $class = $this->liveClass('Form 3', 'CL Maths');
        Enrollment::where('student_id', $this->student->id)->update(['status' => EnrollmentStatus::Dropped->value]);

        $this->assertNotContains($class->id, ClassScheduleService::getStudentLiveClassesQuery($this->student)->pluck('live_classes.id')->all());
    }

    public function test_the_old_class_roster_no_longer_lists_the_student_and_re_adding_reactivates(): void
    {
        $this->moveToForm4();
        $roster = app(CourseRosterService::class);
        $form3Maths = $this->course('Form 3', 'CL Maths');

        $listed = $roster->roster($form3Maths);
        $this->assertNotContains($this->student->id, array_column($listed['enrolled'], 'id'));
        $this->assertContains($this->student->id, array_column($listed['available'], 'id'));

        $roster->enrol($form3Maths, $this->student->id);
        $this->assertSame('active', $this->enrolment('Form 3', 'CL Maths'));
        $this->assertSame(1, Enrollment::where('student_id', $this->student->id)->where('course_id', $form3Maths->id)->count());
    }

    public function test_a_subject_from_another_level_is_refused_and_nothing_changes(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.students.level.update', $this->student->id), [
                'level' => 'Form 4',
                'subject_ids' => [$this->subjects['Form 3']['CL Maths']->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('subject_ids');

        $this->assertSame('Form 3', $this->student->fresh()->level);
        $this->assertSame('active', $this->enrolment('Form 3', 'CL Maths'));
    }

    public function test_an_unknown_level_is_refused(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.students.level.update', $this->student->id), [
                'level' => 'Form 9',
                'subject_ids' => [$this->subjects['Form 4']['CL Maths']->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('level');
    }

    public function test_only_admins_can_change_a_level(): void
    {
        $studentUser = User::findOrFail($this->student->user_id);
        $this->actingAs($studentUser)
            ->postJson(route('admin.students.level.update', $this->student->id), [
                'level' => 'Form 4',
                'subject_ids' => [$this->subjects['Form 4']['CL Maths']->id],
            ])
            ->assertForbidden();

        $this->assertSame('Form 3', $this->student->fresh()->level);
    }
}
