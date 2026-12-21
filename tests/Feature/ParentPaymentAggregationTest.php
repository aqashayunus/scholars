<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Regression coverage for a silent bug found while sweeping Phase 3's
 * StudentAssignmentStatus/TeacherApplicationStatus conversion: several
 * Payment aggregates in ParentDashboardController (dashboard() and
 * payments()) used Illuminate\Support\Collection::where()/whereIn()/
 * in_array() with raw string statuses AFTER Payment.status became a
 * backed-enum cast. Collection-level comparisons are PHP loose (==), which
 * never matches an enum instance against a raw string — so these silently
 * returned zero/null instead of throwing, and were invisible to a render
 * smoke test (the page still returned 200, just with wrong numbers).
 */
class ParentPaymentAggregationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_payments_pages_surface_pending_and_successful_payments_correctly(): void
    {
        $parent = User::factory()->create(['name' => 'Parent', 'email' => 'parent@agg.test', 'role' => 'parent', 'password' => Hash::make('password')]);
        $studentUser = User::factory()->create(['name' => 'Student', 'email' => 'student@agg.test', 'role' => 'student', 'password' => Hash::make('password')]);
        $student = Student::factory()->create(['user_id' => $studentUser->id, 'parent_user_id' => $parent->id, 'level' => 'SPM']);

        Payment::create([
            'user_id' => $parent->id,
            'student_id' => $student->id,
            'payer_id' => $parent->id,
            'payer_type' => 'parent',
            'description' => 'Pending fee',
            'amount' => 150,
            'payment_method' => 'bank_transfer',
            'reference_no' => 'REF-PEND-1',
            'status' => PaymentStatus::Pending,
        ]);

        Payment::create([
            'user_id' => $parent->id,
            'student_id' => $student->id,
            'payer_id' => $parent->id,
            'payer_type' => 'parent',
            'description' => 'Paid fee',
            'amount' => 300,
            'payment_method' => 'bank_transfer',
            'reference_no' => 'REF-PAID-1',
            'status' => PaymentStatus::Successful,
            'paid_at' => now(),
        ]);

        $dashboard = $this->actingAs($parent)->get(route('parent.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertViewHas('outstanding', 150.0);
        $dashboard->assertViewHas('pendingCount', 1);
        $dashboard->assertViewHas('latestPayment', fn ($p) => $p && $p->status === PaymentStatus::Successful);

        $payments = $this->actingAs($parent)->get(route('parent.payments'));
        $payments->assertOk();
        $payments->assertViewHas('totalPaid', 300.0);
        $payments->assertViewHas('totalOutstanding', 150.0);
        $payments->assertViewHas('pendingCount', 1);
        $payments->assertViewHas('paidCount', 1);
        $payments->assertViewHas('latestPayment', fn ($p) => $p && $p->status === PaymentStatus::Successful);
        $payments->assertViewHas('pendingPayments', fn ($c) => $c->count() === 1);
    }

    public function test_payment_history_tabs_count_and_list_the_same_payments(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $student = Student::factory()->create(['parent_user_id' => $parent->id]);
        Invoice::factory()->create(['student_id' => $student->id, 'status' => 'issued', 'total_amount' => 200, 'amount_paid' => 0]);
        $payment = Payment::create([
            'user_id' => $parent->id, 'student_id' => $student->id, 'payer_id' => $parent->id, 'payer_type' => 'parent',
            'description' => 'Paid fee', 'amount' => 300, 'payment_method' => 'bank_transfer', 'reference_no' => 'REF-PAID-2',
            'status' => PaymentStatus::Successful, 'paid_at' => now(),
        ]);
        $page = fn () => $this->actingAs($parent)->get(route('parent.payments'))->assertOk();
        $text = fn ($response) => preg_replace('/\s+/', ' ', strip_tags($response->getContent()));

        // The unpaid invoice is not a payment: it is not counted in the tab, but the page still points to it.
        $response = $page()->assertViewHas('pendingCount', 1)->assertViewHas('totalOutstanding', 200.0);
        $this->assertStringContainsString('Pending (0)', $text($response));
        $this->assertStringContainsString('No pending payments. You have 1 unpaid invoice.', $text($response));

        // The Paid tab filters on the status that payments really have.
        $response->assertSee("activeTab = 'successful'", false)->assertDontSee("activeTab = 'paid'", false);

        $payment->update(['status' => PaymentStatus::Pending, 'paid_at' => null]);
        $response = $page();
        $this->assertStringContainsString('Pending (1)', $text($response));
        $this->assertStringNotContainsString('No pending payments.', $text($response));
        $this->assertStringContainsString('No paid payments yet.', $text($response));

        // No payments at all: still points to the invoice.
        $payment->delete();
        $this->assertStringContainsString('No payments yet.', $text($page()));
        $this->assertStringContainsString('You have 1 unpaid invoice.', $text($page()));
    }
}
