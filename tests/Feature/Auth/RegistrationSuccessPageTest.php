<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** After registering, the success pages show next steps only: no invoice, price or pay button. */
class RegistrationSuccessPageTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function parentSuccessData(): array
    {
        return [
            'parent_name' => 'Puan Aminah', 'parent_email' => 'aminah@example.com',
            'child_name' => 'Adam', 'child_level' => 'Form 1', 'child_school' => 'SMK Test',
            'is_new_child' => true, 'link_pending' => false,
            'child_email' => null, 'child_password' => null,
            'masked_ic' => '******-**-1234', 'relationship' => 'Mother',
            'invoice_id' => 9, 'invoice_number' => 'INV-2026-00009', 'invoice_amount' => 350,
        ];
    }

    public function test_the_parent_success_page_has_no_invoice_price_or_pay_button(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($parent)->withSession(['reg_success' => $this->parentSuccessData()])
            ->get(route('register.parent.success'))->assertOk()
            ->assertSee('What happens next')
            ->assertSee('Nothing needs to be paid on this page.')
            ->assertSee(config('company.email'))
            ->assertDontSee('INV-2026-00009')
            ->assertDontSee('RM 350.00')
            ->assertDontSee('Pay Child Tuition');
    }

    public function test_during_the_free_trial_the_next_steps_mention_the_trial(): void
    {
        Setting::set(InvoiceService::FREE_TRIAL_UNTIL, now()->addDays(20)->toDateString());
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($parent)->withSession(['reg_success' => $this->parentSuccessData()])
            ->get(route('register.parent.success'))->assertOk()
            ->assertSee('Enjoy the free trial')
            ->assertSee('Classes are free until '.now()->addDays(20)->format('j F Y'))
            ->assertDontSee('Fees, when they are due');
    }
}
