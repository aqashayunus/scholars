<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pricing_page_shows_packages_pay_per_subject_and_promotions(): void
    {
        $this->get(route('pricing'))->assertOk()
            ->assertSeeInOrder(['Primary', 'RM149', 'Early Bird RM129', 'Science', 'Get Started'], false)
            ->assertSeeInOrder(['Lower Secondary', 'RM219', 'Early Bird RM199', 'History'], false)
            ->assertSeeInOrder(['Upper Secondary', 'RM249', 'Early Bird RM229'], false)
            ->assertSeeInOrder(['Pay Per Subject', 'RM49', 'RM69', 'RM79'], false)
            ->assertSeeInOrder(['Free Trial Class', 'Early Bird', 'Free Registration', 'From the Second Month'], false)
            ->assertDontSee('Premium Membership');
    }

    public function test_faq_quotes_the_same_prices(): void
    {
        $this->get(route('faq'))->assertOk()
            ->assertSee('Primary RM149, Lower Secondary RM219, Upper Secondary RM249', false)
            ->assertSee('RM49 / RM69 / RM79', false);
    }
}
