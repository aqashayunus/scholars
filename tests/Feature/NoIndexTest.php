<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The internal test site sets APP_NOINDEX=true so search engines never list
 * it; prod leaves it unset and stays indexable.
 */
class NoIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_prod_default_sends_no_noindex_header(): void
    {
        $this->get(route('login'))->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_test_site_sends_noindex_on_every_response(): void
    {
        config(['app.noindex' => true]);

        $this->get(route('login'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/no-such-page')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
