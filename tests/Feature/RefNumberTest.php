<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reference codes run from 1 for each kind of record, separately, and never
 * change or get reused (App\Support\RefNumber).
 */
class RefNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_kind_starts_at_one_whatever_the_database_ids(): void
    {
        // Admin and teacher accounts use up user ids, so the first parent's id is not 1.
        User::factory()->count(3)->create(['role' => 'admin']);
        $parent = User::factory()->create(['role' => 'parent']);
        $teacher = Teacher::factory()->create();
        $student = Student::factory()->create();
        $course = Course::factory()->create();

        $this->assertNotSame(1, $parent->id);
        $this->assertSame('OS-P001', $parent->parent_code);
        $this->assertSame('OS-T001', $teacher->code);
        $this->assertSame('OS-S001', $student->code);
        $this->assertSame('OS-001', $course->sync_code);
    }

    public function test_numbers_run_on_and_a_deleted_record_does_not_change_or_free_codes(): void
    {
        $first = Student::factory()->create();
        $second = Student::factory()->create();
        $third = Student::factory()->create();

        $second->delete();
        $third->delete(); // the newest one: its number must not be given out again
        $fourth = Student::factory()->create();

        $this->assertSame('OS-S001', $first->fresh()->code);
        $this->assertSame('OS-S004', $fourth->code);
    }

    public function test_only_parents_get_a_parent_number_and_a_user_turned_parent_gets_the_next_one(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $parent = User::factory()->create(['role' => 'parent']);
        $this->assertNull($admin->parent_ref_no);

        $later = User::factory()->create(['role' => 'student']);
        $later->role = 'parent';
        $later->save();

        $this->assertSame('OS-P001', $parent->parent_code);
        $this->assertSame('OS-P002', $later->fresh()->parent_code);

        $parent->update(['name' => 'Renamed']);
        $this->assertSame('OS-P001', $parent->fresh()->parent_code);
    }

    public function test_the_calendar_code_finds_the_course_by_its_ref_number_not_its_id(): void
    {
        Course::factory()->create()->delete();
        $course = Course::factory()->create();

        $this->assertSame('OS-002', $course->sync_code);
        $this->assertTrue(Course::findByRefNo(2)->is($course));
        $this->assertNull(Course::findByRefNo(1));
    }
}
