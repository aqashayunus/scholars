<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Student\ClassScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 6 Dec 2026, on prod: Year 4 "Bahasa Melayu" students got the link to the
 * Form 5 "Bahasa Melayu" class (OS-033) because classes were shared across
 * every course whose subject had the same name. A student now gets only the
 * classes of courses they are enrolled in.
 */
class StudentClassAccessByLevelTest extends TestCase
{
    use RefreshDatabase;

    private User $year4User;

    private Student $year4;

    private LiveClass $year4Class;

    private LiveClass $form5Class;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-06 11:20:00'));

        $teacher = Teacher::factory()->create(['application_status' => 'active'])->fresh();

        $bmPrimary = Subject::create(['name' => 'Bahasa Melayu', 'slug' => 'bm-year-4', 'level' => 'Year 4']);
        $bmSpm = Subject::create(['name' => 'Bahasa Melayu', 'slug' => 'bm-form-5', 'level' => 'Form 5']);

        $year4Course = Course::create(['title' => 'BM Year 4', 'subject_id' => $bmPrimary->id, 'teacher_id' => $teacher->id, 'level' => 'Year 4', 'status' => 'published', 'price' => 50]);
        $form5Course = Course::create(['title' => 'BM Form 5', 'subject_id' => $bmSpm->id, 'teacher_id' => $teacher->id, 'level' => 'Form 5', 'status' => 'published', 'price' => 50]);

        $this->year4User = User::factory()->create(['role' => 'student']);
        $this->year4 = Student::factory()->create(['user_id' => $this->year4User->id, 'status' => 'active', 'level' => 'Year 4']);
        Enrollment::create(['student_id' => $this->year4->id, 'course_id' => $year4Course->id, 'status' => 'active', 'progress_pct' => 0]);

        $this->year4Class = LiveClass::create([
            'course_id' => $year4Course->id, 'teacher_id' => $teacher->id, 'title' => 'BM Year 4',
            'scheduled_at' => Carbon::parse('2026-12-06 09:00:00'), 'duration_minutes' => 60,
            'meeting_url' => 'https://meet.google.com/aaa-bbbb-ccc',
        ]);
        $this->form5Class = LiveClass::create([
            'course_id' => $form5Course->id, 'teacher_id' => $teacher->id, 'title' => 'BM Form 5',
            'scheduled_at' => Carbon::parse('2026-12-06 11:30:00'), 'duration_minutes' => 60,
            'meeting_url' => 'https://meet.google.com/xxx-yyyy-zzz',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_student_gets_only_classes_of_their_own_courses(): void
    {
        $ids = ClassScheduleService::getStudentLiveClassesQuery($this->year4)->pluck('live_classes.id');

        $this->assertContains($this->year4Class->id, $ids);
        $this->assertNotContains($this->form5Class->id, $ids);
    }

    public function test_student_cannot_join_another_levels_class_with_the_same_subject_name(): void
    {
        $this->actingAs($this->year4User)
            ->get(route('student.classes.join', $this->form5Class->id))
            ->assertRedirect(route('student.classes'));

        $this->assertDatabaseMissing('student_attendances', [
            'student_id' => $this->year4->id,
            'live_class_id' => $this->form5Class->id,
        ]);
    }

    public function test_other_levels_class_is_not_on_the_students_timetable(): void
    {
        $events = $this->actingAs($this->year4User)
            ->getJson(route('timetable.events', ['role' => 'student', 'year' => 2026]))
            ->assertOk()
            ->json('events');

        $classIds = collect($events)->where('type', 'live_class')->pluck('class_id');
        $this->assertContains($this->year4Class->id, $classIds);
        $this->assertNotContains($this->form5Class->id, $classIds);
    }
}
