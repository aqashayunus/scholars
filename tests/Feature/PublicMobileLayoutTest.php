<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The phone layout of the public website (resources/css/mobile-site.css).
 */
class PublicMobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public static function publicPages(): array
    {
        return [['home'], ['about'], ['programmes'], ['subjects'], ['teachers'], ['pricing'], ['success-stories'], ['blog'], ['faq']];
    }

    #[DataProvider('publicPages')]
    public function test_visitors_get_the_phone_register_bar(string $route): void
    {
        $html = $this->get(route($route))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<body class="m-site\s+has-cta/', $html);
        $this->assertMatchesRegularExpression('/class="m-only m-cta">\s*<a href="'.preg_quote(route('register'), '/').'">Register for 2027 intake<\/a>/', $html);
    }

    public function test_signed_in_users_do_not_get_the_register_bar(): void
    {
        $user = User::factory()->create(['role' => 'parent']);

        $this->actingAs($user)->get(route('pricing'))
            ->assertOk()
            ->assertDontSee('m-cta')
            ->assertDontSee('has-cta');
    }

    public function test_home_shows_each_level_with_the_pricing_page_prices(): void
    {
        $response = $this->get(route('home'))->assertOk()->assertSee('Choose a level');

        foreach (config('pricing.packages') as $package) {
            $response->assertSee($package['name'])
                ->assertSee(config('pricing.currency').$package['early_bird'])
                ->assertSee('Then '.config('pricing.currency').$package['standard'].' a month');
        }
    }

    public function test_sign_in_and_register_pages_use_the_phone_form_rules(): void
    {
        foreach (['login', 'register', 'register.student', 'register.parent', 'register.teacher', 'password.request'] as $route) {
            $this->assertMatchesRegularExpression('/<body class="m-form /', $this->get(route($route))->assertOk()->getContent(), $route);
        }
    }
}
