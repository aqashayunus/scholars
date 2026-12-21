<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\EmailAutomation;
use App\Models\EmailLog;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\LiveClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentRenewal;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\MonthlyBillingService;
use App\Services\RenewalService;
use App\Services\SchoolYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Phase 3 step 2: "Continue in 2027?" from the family's side. Mid-December,
 * during the free trial (5-27 Dec 2026), a Form 4 student moves up to Form 5.
 */
class RenewalFlowTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private User $parent;

    /** @var array<string, array<string, Subject>> */
    private array $subjects = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00');

        Setting::set(SchoolYear::KEYS['label'], '2027');
        Setting::set(SchoolYear::KEYS['start'], '2027-01-04');
        Setting::set(SchoolYear::KEYS['end'], '2027-11-30');
        Setting::set(SchoolYear::KEYS['first_billing'], '2027-01-01');
        Setting::set(SchoolYear::KEYS['reply_by'], '2026-12-27');
        Setting::set(InvoiceService::FREE_TRIAL_UNTIL, '2026-12-27');
        Setting::set('billing.invoice_due_days', '7');

        $teacher = Teacher::factory()->create(['application_status' => 'active']);
        foreach (['Form 4', 'Form 5'] as $level) {
            foreach (['RF Maths' => 'Core', 'RF Science' => 'Core', 'RF Art' => 'Elective'] as $name => $cat) {
                $slug = str()->slug("{$name} {$level}");
                $s = Subject::create(['name' => $name, 'slug' => $slug, 'code' => strtoupper(substr(md5($slug), 0, 6)),
                    'education_type' => 'secondary', 'form_year' => $level, 'category' => $cat, 'monthly_fee' => 69, 'is_active' => true]);
                Course::create(['title' => $name, 'teacher_id' => $teacher->id, 'subject_id' => $s->id, 'level' => $level, 'price' => 0, 'status' => 'published']);
                $this->subjects[$level][$name] = $s;
            }
        }

        $this->student = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student', 'email' => 'aina@example.test'])->id,
            'level' => 'Form 4', 'status' => 'active',
        ]);
        foreach (['RF Maths', 'RF Science'] as $name) {
            $course = $this->subjects['Form 4'][$name]->courses()->first();
            Enrollment::create(['student_id' => $this->student->id, 'course_id' => $course->id])->forceFill(['status' => 'active'])->save();
        }
        $this->parent = User::factory()->create(['role' => 'parent', 'email' => 'mum@example.test']);
        $this->student->parents()->attach($this->parent->id, ['relationship' => 'Mother', 'is_primary' => true, 'status' => 'active']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function invite(): StudentRenewal
    {
        app(RenewalService::class)->inviteAll(SchoolYear::current());

        return StudentRenewal::where('student_id', $this->student->id)->sole();
    }

    public function test_invitation_goes_to_student_and_parent(): void
    {
        $renewal = $this->invite();

        $this->assertSame(StudentRenewal::INVITED, $renewal->status);
        $logs = EmailLog::where('related_student_id', $this->student->id)->pluck('recipient_email')->all();
        $this->assertEqualsCanonicalizing(['aina@example.test', 'mum@example.test'], $logs);
        $log = EmailLog::first();
        $this->assertSame('Continue with Olympia Scholars in 2027?', $log->subject);
        $this->assertSame('renewal', $log->category);
        $this->assertNotNull($log->email_automation_id); // sent through the Email Settings automation

        // Inviting again does not duplicate.
        $this->assertSame(['sent' => 0, 'failed' => [], 'left' => 0], app(RenewalService::class)->inviteAll(SchoolYear::current()));
    }

    public function test_invitation_is_not_sent_when_switched_off_in_email_settings(): void
    {
        EmailAutomation::where('key', RenewalService::AUTOMATION_INVITE)->update(['is_enabled' => false]);

        $result = app(RenewalService::class)->inviteAll(SchoolYear::current());

        $this->assertSame([0, 1], [$result['sent'], count($result['failed'])]);
        $this->assertSame(0, EmailLog::count());

        // Nothing went out, so the student can still be invited, exactly once, when it is switched on.
        EmailAutomation::where('key', RenewalService::AUTOMATION_INVITE)->update(['is_enabled' => true]);
        $this->invite();
        $this->assertSame(2, EmailLog::count());
    }

    public function test_sending_stops_at_the_time_limit_and_continues_on_the_next_click(): void
    {
        $service = app(RenewalService::class);
        $year = SchoolYear::current();

        $this->assertSame(['sent' => 0, 'failed' => [], 'left' => 1], $service->inviteAll($year, 0));
        $this->assertSame(0, StudentRenewal::count());
        $this->assertSame(1, $service->inviteAll($year)['sent']);

        // Cut off after the email went out but before it was recorded: recorded, not emailed again.
        StudentRenewal::query()->update(['invited_at' => null]);
        $this->assertSame(1, $service->inviteAll($year)['sent']);
        $this->assertSame(2, EmailLog::count());

        // At most one reminder a day.
        $this->assertSame(1, $service->remindUnanswered($year)['sent']);
        $this->assertSame(0, $service->remindUnanswered($year)['sent']);
        $this->assertSame(4, EmailLog::count());
    }

    public function test_only_students_with_a_working_login_and_unfinished_classes_are_invited(): void
    {
        $service = app(RenewalService::class);
        $invited = fn () => $service->invitable(SchoolYear::current())->pluck('id')->all();
        $this->assertSame([$this->student->id], $invited());

        $this->student->enrollments()->update(['status' => EnrollmentStatus::Dropped->value]); // paused: may come back
        $this->assertSame([$this->student->id], $invited());
        $this->student->enrollments()->update(['status' => EnrollmentStatus::Completed->value]);
        $this->assertSame([], $invited());

        $this->student->enrollments()->update(['status' => EnrollmentStatus::Active->value]);
        $this->student->user->forceFill(['is_active' => false])->save();
        $this->assertSame([], $invited());

        $this->student->user->forceFill(['is_active' => true])->save();
        $this->student->forceFill(['status' => 'inactive'])->save();
        $this->assertSame([], $invited());
    }

    public function test_the_suggested_level_uses_the_childs_age(): void
    {
        $suggest = function (string $level, ?string $born): ?string {
            $this->student->forceFill(['level' => $level, 'date_of_birth' => $born])->save();

            return app(RenewalService::class)->suggestedLevel($this->student->fresh(), SchoolYear::current());
        };

        $this->assertSame('Form 5', $suggest('Form 4', null));         // no date of birth: one level up
        $this->assertSame('Form 5', $suggest('Form 4', '2010-05-01')); // 17 in 2027
        $this->assertSame('Form 4', $suggest('Form 4', '2011-05-01')); // 16 in 2027: registered with the 2027 level
        $this->assertSame('Year 4', $suggest('Year 4', '2017-05-01'));
        $this->assertSame('Form 5', $suggest('Form 4', '1990-01-01')); // impossible date: ignored
        $this->assertNull($suggest('Form 5', '2009-05-01'));           // finished school
    }

    public function test_admin_is_warned_while_current_classes_are_still_to_come(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $course = $this->subjects['Form 4']['RF Maths']->courses()->first();
        $class = LiveClass::create(['course_id' => $course->id, 'teacher_id' => $course->teacher_id, 'title' => 'Trial', 'scheduled_at' => '2026-12-26 09:00:00', 'duration_minutes' => 60]);
        $left = fn () => app(RenewalService::class)->classesBeforeStart(SchoolYear::current())['count'];

        $this->assertSame(1, $left());
        $this->assertStringContainsString('Send the invitations after the last class.', (string) $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent());

        $class->update(['status' => 'cancelled']);
        $this->assertSame(0, $left());

        $class->update(['status' => 'scheduled']);
        Carbon::setTestNow('2026-12-26 12:00:00');
        $this->assertSame(0, $left());
    }

    public function test_email_link_opens_manage_subscription_for_whoever_logs_in(): void
    {
        $go = route('subscription.go', $this->student->id);

        $this->get($go)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'parent']))->get($go)->assertForbidden();
        $this->actingAs($this->parent)->get($go)
            ->assertRedirect(route('parent.profile', ['tab' => 'subscription', 'child' => $this->student->id]));
        $this->actingAs($this->student->user)->get($go)
            ->assertRedirect(route('student.profile', ['tab' => 'subscription']));

        // The pages themselves show the form.
        $this->actingAs($this->parent)->get(route('parent.profile', ['tab' => 'subscription', 'child' => $this->student->id]))
            ->assertOk()->assertSee('Form 5 (suggested)')->assertSee('Continue in 2027');
        $this->actingAs($this->student->user)->get(route('student.profile', ['tab' => 'subscription']))
            ->assertOk()->assertSee('Manage', false)->assertSee('Continue in 2027');
    }

    public function test_old_renew_links_send_families_to_their_profile_and_admin_to_the_admin_page(): void
    {
        $renewal = $this->invite();

        $this->actingAs($this->parent)->get(route('renew.show', $renewal->token))
            ->assertRedirect(route('subscription.go', $this->student->id));
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('renew.show', $renewal->token))
            ->assertOk()->assertSee('Acting for the family');
    }

    public function test_a_family_can_renew_without_an_invitation(): void
    {
        $this->actingAs($this->student->user)->post(route('subscription.continue', $this->student->id), [
            'level' => 'Form 5',
            'subject_ids' => [$this->subjects['Form 5']['RF Maths']->id],
        ])->assertRedirect(route('student.profile', ['tab' => 'subscription']));

        $this->assertSame(StudentRenewal::CONFIRMED, $this->student->renewals()->sole()->status);
        $this->assertSame(1, Invoice::where('student_id', $this->student->id)->count());
    }

    public function test_stop_can_be_undone_until_the_month_ends(): void
    {
        $this->actingAs($this->parent)->post(route('subscription.continue', $this->student->id), [
            'level' => 'Form 5', 'subject_ids' => [$this->subjects['Form 5']['RF Maths']->id],
        ]);
        $this->actingAs($this->parent)->post(route('subscription.stop', $this->student->id));
        $this->assertSame(StudentRenewal::STOPPED, $this->student->renewals()->sole()->status);

        $this->actingAs($this->parent)->post(route('subscription.resume', $this->student->id))->assertSessionHas('subscription_success');

        $renewal = $this->student->renewals()->sole();
        $this->assertSame(StudentRenewal::CONFIRMED, $renewal->status);
        $this->assertNull($renewal->stops_after);
    }

    public function test_confirming_moves_up_a_level_and_issues_the_january_invoice(): void
    {
        $renewal = $this->invite();
        $f5 = $this->subjects['Form 5'];

        $this->actingAs($this->parent)->post(route('subscription.continue', $this->student->id), [
            'level' => 'Form 5',
            'subject_ids' => [$f5['RF Maths']->id, $f5['RF Science']->id],
        ])->assertRedirect(route('parent.profile', ['tab' => 'subscription', 'child' => $this->student->id]))->assertSessionHas('subscription_success');

        $this->student->refresh();
        $this->assertSame('Form 5', $this->student->level);

        $active = $this->student->activeEnrollments()->with('course.subject')->get();
        $this->assertSame(['Form 5'], $active->map(fn ($e) => $e->course->subject->form_year)->unique()->values()->all());
        $this->assertSame(2, $active->count());
        $this->assertSame(2, $this->student->enrollments()->where('status', EnrollmentStatus::Completed->value)->count());

        $renewal->refresh();
        $this->assertSame(StudentRenewal::CONFIRMED, $renewal->status);
        $this->assertSame('2027-01-01', $renewal->billing_starts->toDateString());
        $this->assertSame($this->parent->id, $renewal->responded_by_user_id);

        // The free trial pauses automatic invoices, but a confirmed renewal is billed.
        $invoice = Invoice::findOrFail($renewal->first_invoice_id);
        $this->assertSame('January 2027', $invoice->billing_period);
        $this->assertSame('2027-01-08', $invoice->due_date->toDateString());
        $this->assertEquals(138.00, (float) $invoice->total_amount);

        // 1 January: the monthly run does not bill January twice.
        Carbon::setTestNow('2027-01-01 07:00:00');
        Setting::set(InvoiceService::FREE_TRIAL_UNTIL, '');
        $run = app(MonthlyBillingService::class)->run(now());
        $this->assertCount(1, $run['already']);
        $this->assertSame(1, Invoice::where('student_id', $this->student->id)->count());

        // 1 February: next month is billed automatically.
        Carbon::setTestNow('2027-02-01 07:00:00');
        app(MonthlyBillingService::class)->run(now());
        $this->assertSame(1, Invoice::where('student_id', $this->student->id)->where('billing_period', 'February 2027')->count());
    }

    public function test_subjects_from_another_level_are_refused(): void
    {
        $renewal = $this->invite();

        $this->actingAs($this->parent)->post(route('subscription.continue', $this->student->id), [
            'level' => 'Form 5',
            'subject_ids' => [$this->subjects['Form 4']['RF Maths']->id],
        ])->assertSessionHasErrors('subject_ids');

        $this->assertSame(StudentRenewal::INVITED, $renewal->fresh()->status);
        $this->assertSame(0, Invoice::count());
    }

    public function test_not_continuing_means_no_invoice_and_classes_pause_after_the_reply_by_date(): void
    {
        $renewal = $this->invite();

        $this->actingAs($this->parent)->post(route('subscription.decline', $this->student->id))->assertSessionHas('subscription_success');
        $this->assertSame(StudentRenewal::DECLINED, $renewal->fresh()->status);
        $this->assertSame(2, $this->student->activeEnrollments()->count()); // trial continues

        $paused = app(MonthlyBillingService::class)->closeUnanswered(Carbon::parse('2026-12-28 07:00'));
        $this->assertCount(1, $paused);
        $this->assertSame(0, $this->student->activeEnrollments()->count());
        $this->assertSame(StudentRenewal::DECLINED, $renewal->fresh()->status);
        $this->assertSame(0, Invoice::count());
        $this->assertTrue($this->student->user->fresh()->isAccountActive());
    }

    public function test_a_paused_family_can_still_come_back(): void
    {
        $renewal = $this->invite();
        app(MonthlyBillingService::class)->closeUnanswered(Carbon::parse('2026-12-28 07:00'));
        $this->assertSame(StudentRenewal::LAPSED, $renewal->fresh()->status);

        Carbon::setTestNow('2027-01-15 09:00:00');
        Setting::set(InvoiceService::FREE_TRIAL_UNTIL, '');
        $this->actingAs($this->student->user)->post(route('subscription.continue', $this->student->id), [
            'level' => 'Form 5',
            'subject_ids' => [$this->subjects['Form 5']['RF Maths']->id],
        ])->assertSessionHas('subscription_success');

        $this->assertSame(1, $this->student->activeEnrollments()->count());
        $invoice = Invoice::where('student_id', $this->student->id)->sole();
        $this->assertSame('January 2027', $invoice->billing_period); // joins mid-January: billed for January
        $this->assertSame('2027-01-22', $invoice->due_date->toDateString());
    }

    public function test_stop_after_this_month(): void
    {
        $renewal = $this->invite();
        $this->actingAs($this->parent)->post(route('subscription.continue', $this->student->id), [
            'level' => 'Form 5', 'subject_ids' => [$this->subjects['Form 5']['RF Maths']->id],
        ]);

        // Stopping in December: January (already invoiced) is the last month.
        $this->actingAs($this->parent)->post(route('subscription.stop', $this->student->id))->assertSessionHas('subscription_success');
        $renewal->refresh();
        $this->assertSame(StudentRenewal::STOPPED, $renewal->status);
        $this->assertSame('2027-01-01', $renewal->stops_after->toDateString());

        Carbon::setTestNow('2027-02-01 07:00:00');
        Setting::set(InvoiceService::FREE_TRIAL_UNTIL, '');
        $billing = app(MonthlyBillingService::class);
        $this->assertCount(0, $billing->run(now())['issued']);
        $this->assertCount(1, $billing->closeStopped());
        $this->assertSame(0, $this->student->activeEnrollments()->count());
    }
}
