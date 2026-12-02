<?php

namespace Tests\Feature\Admin;

use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Admin > Subjects List: a new subject's code is filled in with the next
 * KPM-xxx but the admin can type their own; existing codes are kept.
 */
class SubjectCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    /** @return array<string, mixed> */
    private function row(string $name, ?string $code = null): array
    {
        return array_filter([
            'name' => $name, 'code' => $code, 'education_type' => 'secondary', 'stage' => 'Upper Secondary',
            'form_year' => 'Form 4', 'category' => 'Core', 'level' => 'SPM', 'color' => '#3b82f6',
        ], fn ($v) => $v !== null);
    }

    private function storeMany(array $rows)
    {
        return $this->actingAs($this->admin)->post(route('admin.subjects.store'), ['subjects' => $rows]);
    }

    private function codeOf(string $name): ?string
    {
        return Subject::where('name', $name)->value('code');
    }

    public function test_blank_codes_count_up_and_skip_a_code_already_taken(): void
    {
        Subject::factory()->create(['code' => 'KPM-P4-ENG']);
        // An older row that already holds KPM-002 without the counter knowing (e.g. prod data).
        DB::table('subjects')->where('id', Subject::factory()->create()->id)->update(['code' => 'KPM-002']);
        DB::table('ref_counters')->where('name', 'subjects')->update(['last' => 0]);

        $this->storeMany([$this->row('SC Alpha'), $this->row('SC Beta'), $this->row('SC Gamma')])->assertSessionHasNoErrors();

        $this->assertSame('KPM-001', $this->codeOf('SC Alpha'));
        $this->assertSame('KPM-003', $this->codeOf('SC Beta'));
        $this->assertSame('KPM-004', $this->codeOf('SC Gamma'));
        $this->assertTrue(Subject::where('code', 'KPM-P4-ENG')->exists());
    }

    public function test_a_typed_code_is_kept_and_a_typed_number_moves_the_counter_past_it(): void
    {
        $this->storeMany([$this->row('SC Physics', 'KPM-SC-PHY'), $this->row('SC Typed', 'KPM-010')])->assertSessionHasNoErrors();
        $this->storeMany([$this->row('SC Next')])->assertSessionHasNoErrors();

        $this->assertSame('KPM-SC-PHY', $this->codeOf('SC Physics'));
        $this->assertSame('KPM-011', $this->codeOf('SC Next'));
    }

    public function test_a_taken_or_repeated_code_is_refused_and_nothing_is_saved(): void
    {
        Subject::factory()->create(['code' => 'KPM-SPM-BIO']);

        $this->storeMany([$this->row('SC Bio 2', 'KPM-SPM-BIO')])
            ->assertSessionHasErrors(['code' => 'Subject code KPM-SPM-BIO is already used by another subject.']);
        $this->storeMany([$this->row('SC X', 'KPM-777'), $this->row('SC Y', 'kpm-777')])->assertSessionHasErrors('code');

        $this->assertNull($this->codeOf('SC Bio 2'));
        $this->assertNull($this->codeOf('SC X'));
    }

    public function test_the_add_subject_form_is_pre_filled_with_the_next_code(): void
    {
        Subject::factory()->create(['code' => 'KPM-001']);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('value="KPM-002"', false);
    }

    public function test_editing_changes_the_code_keeps_it_when_blank_and_refuses_a_taken_one(): void
    {
        $subject = Subject::factory()->create(['code' => 'KPM-P4-MAT']);
        Subject::factory()->create(['code' => 'KPM-P4-SCI']);
        $update = fn (?string $code) => $this->actingAs($this->admin)->put(route('admin.subjects.update', $subject->id), [
            'name' => $subject->name, 'slug' => $subject->slug, 'code' => $code, 'education_type' => 'primary',
            'stage' => 'Primary', 'form_year' => 'Year 4', 'category' => 'Core', 'level' => 'KSSR',
            'color' => '#3b82f6', 'monthly_fee' => 100,
        ]);

        $update('KPM-P4-MAT')->assertSessionHasNoErrors();
        $update('')->assertSessionHasNoErrors();
        $this->assertSame('KPM-P4-MAT', $subject->fresh()->code);

        $update('KPM-P4-SCI')->assertSessionHasErrors('code');
        $this->assertSame('KPM-P4-MAT', $subject->fresh()->code);

        $update('KPM-050')->assertSessionHasNoErrors();
        $this->assertSame('KPM-050', $subject->fresh()->code);
    }
}
