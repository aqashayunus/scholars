<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Attendance rules fixed on 8 Dec 2026:
 * - a Join click after the class has ended no longer records "late" (present);
 * - nothing is recorded when the class has no Meet link;
 * - the teacher's session switcher works, and after a class the Attendance tab
 *   opens on the class that just ended instead of the next one;
 * - the attendance list leaves out students whose class ended or is paused,
 *   unless they already have a record for that session;
 * - a teacher can only mark students of that class.
 */
class AttendanceJoinRulesTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;

    private Course $course;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 12:00:00'));

        $this->teacher = Teacher::factory()->create(['application_status' => 'active'])->fresh();
        $subject = Subject::create(['name' => 'BM', 'slug' => 'bm-ajr', 'level' => 'SPM']);
        $this->course = Course::create(['title' => 'BM Form 5', 'subject_id' => $subject->id, 'teacher_id' => $this->teacher->id,
            'level' => 'Form 5', 'status' => 'published', 'price' => 0]);
        $this->student = $this->student();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function student(string $status = 'active'): Student
    {
        $student = Student::factory()->create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'status' => 'active', 'level' => 'Form 5']);
        Enrollment::create(['student_id' => $student->id, 'course_id' => $this->course->id, 'progress_pct' => 0])
            ->forceFill(['status' => $status])->save(); // create() would reset the status

        return $student;
    }

    private function liveClass(string $at, ?string $url = 'https://meet.google.com/abc-defg-hij', string $title = 'Session'): LiveClass
    {
        return LiveClass::create(['course_id' => $this->course->id, 'teacher_id' => $this->teacher->id, 'title' => $title,
            'scheduled_at' => Carbon::parse($at), 'duration_minutes' => 60, 'meeting_url' => $url]);
    }

    private function join(LiveClass $lc): TestResponse
    {
        return $this->actingAs(User::findOrFail($this->student->user_id))->post(route('student.classes.join', $lc->id));
    }

    public function test_joining_after_the_class_has_ended_records_nothing(): void
    {
        $lc = $this->liveClass('2026-12-08 10:00:00'); // ended 11:00

        $this->join($lc)->assertRedirect(route('student.classes'))->assertSessionHas('error');
        $this->assertDatabaseMissing('student_attendances', ['live_class_id' => $lc->id]);
    }

    public function test_joining_during_the_class_still_counts(): void
    {
        $lc = $this->liveClass('2026-12-08 11:30:00'); // running, 30 min in

        $this->join($lc)->assertRedirect('https://meet.google.com/abc-defg-hij');
        $this->assertDatabaseHas('student_attendances', ['live_class_id' => $lc->id, 'student_id' => $this->student->id, 'status' => StudentAttendance::STATUS_LATE]);
    }

    public function test_no_meet_link_means_nothing_is_recorded(): void
    {
        $lc = $this->liveClass('2026-12-08 12:05:00', null);

        $this->join($lc)->assertSessionHas('error');
        $this->assertDatabaseMissing('student_attendances', ['live_class_id' => $lc->id]);
    }

    public function test_the_session_switcher_opens_the_chosen_past_class(): void
    {
        $past = $this->liveClass('2026-12-01 10:00:00', title: 'Last week');
        $this->liveClass('2026-12-10 10:00:00', title: 'Next');

        $page = $this->actingAs($this->teacher->user)
            ->get(route('teacher.classes.show', ['id' => $this->course->id, 'session_id' => $past->id]))
            ->assertOk();

        $this->assertSame($past->id, $page->viewData('activeSession')->id);
    }

    public function test_after_a_class_the_attendance_tab_opens_on_the_class_that_just_ended(): void
    {
        $justEnded = $this->liveClass('2026-12-08 09:00:00', title: 'This morning');
        $this->liveClass('2026-12-10 10:00:00', title: 'Next');

        $page = $this->actingAs($this->teacher->user)->get(route('teacher.classes.show', $this->course->id))->assertOk();

        $this->assertSame($justEnded->id, $page->viewData('activeSession')->id);
    }

    public function test_the_attendance_list_leaves_out_ended_students_unless_already_recorded(): void
    {
        $lc = $this->liveClass('2026-12-08 09:00:00');
        $moved = $this->student('completed');
        $paused = $this->student('dropped');
        StudentAttendance::create(['student_id' => $moved->id, 'live_class_id' => $lc->id, 'status' => StudentAttendance::STATUS_ATTENDED, 'joined_at' => now()]);

        $page = $this->actingAs($this->teacher->user)->get(route('teacher.classes.show', $this->course->id))->assertOk();
        $ids = $page->viewData('attendanceEnrollments')->pluck('student_id')->all();

        $this->assertContains($this->student->id, $ids);
        $this->assertContains($moved->id, $ids);   // has a record for this session
        $this->assertNotContains($paused->id, $ids);
    }

    public function test_a_teacher_cannot_mark_a_student_from_another_class(): void
    {
        $lc = $this->liveClass('2026-12-08 09:00:00');
        $outsider = Student::factory()->create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'status' => 'active']);

        $this->actingAs($this->teacher->user)->postJson(route('teacher.classes.attendance.save', $lc->id), ['records' => [
            ['student_id' => $this->student->id, 'status' => 'attended'],
            ['student_id' => $outsider->id, 'status' => 'absent'],
        ]])->assertOk()->assertJson(['count' => 1]);

        $this->assertDatabaseHas('student_attendances', ['live_class_id' => $lc->id, 'student_id' => $this->student->id, 'status' => 'attended']);
        $this->assertDatabaseMissing('student_attendances', ['live_class_id' => $lc->id, 'student_id' => $outsider->id]);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $outsider->user_id, 'type' => 'attendance_absent']);
    }

    public function test_a_session_teacher_who_is_not_the_catalog_teacher_can_mark_attendance(): void
    {
        // e.g. OS-002 on prod: no Course Catalog teacher, the session taught by another teacher.
        $this->course->forceFill(['teacher_id' => null])->save();
        $relief = Teacher::factory()->create(['application_status' => 'active'])->fresh();
        $theirs = LiveClass::create(['course_id' => $this->course->id, 'teacher_id' => $relief->id, 'title' => 'Relief session',
            'scheduled_at' => Carbon::parse('2026-12-06 09:00:00'), 'duration_minutes' => 60, 'meeting_url' => 'https://meet.google.com/abc-defg-hij']);
        $notTheirs = $this->liveClass('2026-12-07 09:00:00', title: 'Someone else');

        $page = $this->actingAs($relief->user)
            ->get(route('teacher.classes.show', ['id' => $this->course->id, 'session_id' => $theirs->id]))
            ->assertOk();

        $this->assertSame($theirs->id, $page->viewData('activeSession')->id);
        $this->assertSame([$theirs->id], $page->viewData('course')->liveClasses->pluck('id')->all()); // only their own sessions
        $this->assertNotContains($notTheirs->id, $page->viewData('course')->liveClasses->pluck('id')->all());

        $this->actingAs($relief->user)->postJson(route('teacher.classes.attendance.save', $theirs->id), ['records' => [
            ['student_id' => $this->student->id, 'status' => 'attended'],
        ]])->assertOk()->assertJson(['count' => 1]);
        $this->assertDatabaseHas('student_attendances', ['live_class_id' => $theirs->id, 'student_id' => $this->student->id, 'status' => 'attended']);
    }

    public function test_a_teacher_with_no_link_to_the_class_still_cannot_open_it(): void
    {
        $this->liveClass('2026-12-08 09:00:00');
        $stranger = Teacher::factory()->create(['application_status' => 'active'])->fresh();

        $this->actingAs($stranger->user)->get(route('teacher.classes.show', $this->course->id))->assertNotFound();
    }

    public function test_past_sessions_have_an_attendance_button_that_opens_the_attendance_tab(): void
    {
        $past = $this->liveClass('2026-12-08 09:00:00');
        $url = route('teacher.classes.show', ['id' => $this->course->id, 'session_id' => $past->id]);

        $this->actingAs($this->teacher->user)->get(route('teacher.classes'))->assertOk()->assertSee($url, false);
        $this->actingAs($this->teacher->user)->get($url)->assertOk()->assertSee("tab: 'attendance'", false);
    }
}
