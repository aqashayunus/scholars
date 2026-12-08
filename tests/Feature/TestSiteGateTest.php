<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The test site's password gate (8 Dec 2026). On only when SITE_GATE_USER
 * and SITE_GATE_PASSWORD are set, so prod (which leaves them unset) is open.
 */
class TestSiteGateTest extends TestCase
{
    use RefreshDatabase;

    private function gateOn(): void
    {
        config(['app.site_gate.user' => 'olympia', 'app.site_gate.password' => 's3cret-Pass']);
    }

    private function basic(string $user, string $password): array
    {
        return ['Authorization' => 'Basic '.base64_encode("{$user}:{$password}")];
    }

    public function test_without_settings_the_site_is_open_like_prod(): void
    {
        $this->get('/')->assertOk();
        $this->get(route('login'))->assertOk();
    }

    public function test_with_settings_every_page_asks_for_the_password(): void
    {
        $this->gateOn();

        foreach (['/', route('login'), route('register')] as $url) {
            $this->get($url)
                ->assertStatus(401)
                ->assertHeader('WWW-Authenticate', 'Basic realm="Olympian Scholars test site", charset="UTF-8"')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->post(route('login'), ['email' => 'a@b.c', 'password' => 'x'])->assertStatus(401);
    }

    public function test_a_wrong_password_is_refused_and_the_right_one_opens_the_site(): void
    {
        $this->gateOn();

        $this->get('/', $this->basic('olympia', 'wrong'))->assertStatus(401);
        $this->get('/', $this->basic('someone', 's3cret-Pass'))->assertStatus(401);
        $this->get('/', $this->basic('olympia', 's3cret-Pass'))->assertOk();
    }

    public function test_the_health_check_and_payment_callbacks_stay_reachable(): void
    {
        $this->gateOn();

        $this->get('/up')->assertOk();
        // Not 401: the callbacks verify their own signatures.
        $this->assertNotSame(401, $this->post('/billing/billplz/webhook')->getStatusCode());
        $this->assertNotSame(401, $this->post('/webhooks/payment-gateway')->getStatusCode());
        $this->assertNotSame(401, $this->get('/billing/billplz/return')->getStatusCode());
    }
}
