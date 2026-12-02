<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin > Course Catalog: the Calendar code (OS-xxx) is filled in with the
 * next number but the admin can type their own; a typed code must be unused.
 */
class CourseCalendarCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->subject = Subject::factory()->create();
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Maths Form 1',
            'subject_id' => $this->subject->id,
            'level' => 'Lower Secondary',
            'status' => 'published',
        ], $overrides);
    }

    private function store(array $overrides = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.courses.store'), $this->form($overrides));
    }

    public function test_the_add_course_form_is_pre_filled_with_the_next_code(): void
    {
        Course::factory()->count(2)->create();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('value="OS-003"', false);
    }

    public function test_blank_gives_the_next_number_and_a_typed_code_is_used_in_any_format(): void
    {
        $this->store(['ref_no' => ''])->assertSessionHasNoErrors();
        $this->store(['title' => 'Typed', 'ref_no' => 'os-020'])->assertSessionHasNoErrors();
        $this->store(['title' => 'After'])->assertSessionHasNoErrors();

        $this->assertSame('OS-001', Course::where('title', 'Maths Form 1')->first()->sync_code);
        $this->assertSame('OS-020', Course::where('title', 'Typed')->first()->sync_code);
        // The counter moved past the typed number, so the next automatic one can't clash.
        $this->assertSame('OS-021', Course::where('title', 'After')->first()->sync_code);
    }

    public function test_a_code_already_used_is_refused(): void
    {
        $this->store(['ref_no' => '5'])->assertSessionHasNoErrors();

        $this->store(['title' => 'Clash', 'ref_no' => 'OS-005'])
            ->assertSessionHasErrors(['ref_no' => 'Calendar code OS-005 is already used by another course.']);
        $this->store(['title' => 'Junk', 'ref_no' => 'abc'])->assertSessionHasErrors('ref_no');
        $this->assertDatabaseMissing('courses', ['title' => 'Clash']);
    }

    public function test_editing_changes_the_code_keeps_it_when_blank_or_unchanged_and_refuses_a_taken_one(): void
    {
        $course = Course::factory()->create();
        $other = Course::factory()->create();
        $update = fn (array $o) => $this->actingAs($this->admin)->put(route('admin.courses.update', $course->id), $this->form($o));

        $update(['ref_no' => sprintf('OS-%03d', $course->ref_no)])->assertSessionHasNoErrors();
        $update(['ref_no' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, $course->fresh()->ref_no);

        $update(['ref_no' => (string) $other->ref_no])->assertSessionHasErrors('ref_no');

        $update(['ref_no' => 'OS-030'])->assertSessionHasNoErrors();
        $this->assertSame('OS-030', $course->fresh()->sync_code);
        $this->assertSame('OS-031', Course::factory()->create()->sync_code);
    }
}
