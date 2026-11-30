<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** During the free trial the registration forms show no price summary (2026-11-30). */
class RegistrationFreeTrialSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_trial_replaces_the_price_summary_with_a_no_payment_note(): void
    {
        Setting::set(InvoiceService::FREE_TRIAL_UNTIL, now()->addDays(20)->toDateString());

        foreach (['register.student', 'register.parent'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('Free trial: nothing to pay now')
                ->assertSee(now()->addDays(20)->format('j F Y'))
                ->assertDontSee('Total Monthly Tuition');
        }
    }

    public function test_without_a_free_trial_the_price_summary_is_shown(): void
    {
        foreach (['register.student', 'register.parent'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('Total Monthly Tuition')
                ->assertDontSee('Free trial: nothing to pay now');
        }
    }
}
