<?php

namespace Tests\Feature\Admin;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherClassClaim;
use App\Models\User;
use App\Services\Admin\DashboardMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin dashboard's Teacher Payout card counts the teachers' class claims
 * from the moment they are submitted, and each teacher has an OS-Txxx code.
 */
class TeacherPayoutCardTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacher = Teacher::factory()->create();
    }

    /** @param array<string, mixed> $overrides */
    private function claim(float $amount, string $status, array $overrides = []): TeacherClassClaim
    {
        return TeacherClassClaim::create(array_merge([
            'claim_number' => TeacherClassClaim::generateClaimNumber(),
            'teacher_id' => $this->teacher->id,
            'subject_name' => 'Mathematics',
            'class_title' => 'Algebra',
            'class_date' => now()->subDay(),
            'duration_minutes' => 60,
            'rate_per_class' => $amount,
            'amount' => $amount,
            'status' => $status,
        ], $overrides));
    }

    /** @return array<string, mixed> */
    private function payout(): array
    {
        return app(DashboardMetricsService::class)->build(null)['teacherPayout'];
    }

    public function test_a_submitted_claim_shows_on_the_card_straight_away(): void
    {
        $this->claim(50, 'pending');

        $payout = $this->payout();
        $this->assertSame(50.0, $payout['owed']);
        $this->assertSame(1, $payout['pending_count']);
    }

    public function test_owed_is_pending_plus_approved_and_paid_counts_separately(): void
    {
        $this->claim(50, 'pending');
        $this->claim(70, 'approved');
        $this->claim(80, 'paid', ['paid_at' => now()]);
        $this->claim(90, 'paid', ['paid_at' => now()->subMonths(2)]);
        $this->claim(999, 'rejected');

        $payout = $this->payout();
        $this->assertSame(120.0, $payout['owed']);
        $this->assertSame(1, $payout['pending_count']);
        $this->assertSame(1, $payout['approved_count']);
        $this->assertSame(80.0, $payout['paid_this_month']);
    }

    public function test_the_card_and_the_teacher_code_render_on_the_dashboard(): void
    {
        $this->claim(50, 'pending');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Teacher Payout')
            ->assertSee('RM 50.00')
            ->assertSee('1 to review')
            ->assertSee($this->teacher->code);
    }

    public function test_the_teacher_code_is_padded_from_the_ref_number(): void
    {
        $this->assertSame(sprintf('OS-T%03d', $this->teacher->ref_no), $this->teacher->code);
        $this->assertMatchesRegularExpression('/^OS-T\d{3,}$/', $this->teacher->code);
        $this->assertSame('OS-T007', Teacher::codeFor(7));
        $this->assertSame('OS-T1234', Teacher::codeFor(1234));
    }

    public function test_students_and_parents_have_codes_on_their_dashboards(): void
    {
        $this->assertSame('OS-S042', Student::codeFor(42));
        $this->assertSame('OS-P215', User::parentCodeFor(215));

        $student = Student::factory()->create();
        $this->actingAs(User::findOrFail($student->user_id))->get(route('student.dashboard'))->assertOk()
            ->assertSee($student->code);

        $parent = User::factory()->create(['role' => 'parent']);
        $this->actingAs($parent)->get(route('parent.dashboard'))->assertOk()
            ->assertSee($parent->parent_code);
    }
}
