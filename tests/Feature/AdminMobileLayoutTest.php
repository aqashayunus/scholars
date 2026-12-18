<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The phone layout of the admin portal (admin/partials/mobile-nav, mobile-portal.css).
 */
class AdminMobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_dashboard_has_the_phone_top_bar_and_tabs(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('<body class="m-portal m-admin', $html);
        $this->assertStringContainsString('class="m-only m-topbar"', $html);
        $this->assertStringContainsString('class="m-only m-tabbar"', $html);

        foreach (['overview' => 'Home', 'users' => 'People', 'courses' => 'Classes', 'financials' => 'Finance'] as $key => $label) {
            $this->assertMatchesRegularExpression(
                '/href="'.preg_quote(route('admin.dashboard').'#'.$key, '/').'" class="m-tab"[\s\S]*?<span>'.$label.'<\/span>/',
                $html
            );
        }

        // The rest of the sections are in More, next to Settings
        foreach (['Master timetable', 'Attendance', 'Class requests', 'Teachers and applications', 'Parent accounts', 'Teacher claims', 'Full reports', 'Email settings'] as $label) {
            $this->assertStringContainsString('<span class="m-row-body m-row-title">'.$label.'</span>', $html);
        }
        $this->assertStringContainsString('<span class="m-row-title">Settings</span>', $html);
    }

    public function test_switching_sections_tells_the_phone_navigation(): void
    {
        $this->actingAs($this->admin())->get(route('admin.dashboard'))
            ->assertSee("window.dispatchEvent(new CustomEvent('admin-tab', { detail: cleanId }));", false);
    }

    public function test_people_has_role_chips_with_counts(): void
    {
        User::factory()->count(2)->create(['role' => 'teacher']);
        User::factory()->create(['role' => 'parent']);

        $html = $this->actingAs($this->admin())->get(route('admin.dashboard'))->getContent();

        $this->assertMatchesRegularExpression('/handleUsersRoleFilter\(role\)">\s*All 4\s*</', $html);
        $this->assertMatchesRegularExpression('/handleUsersRoleFilter\(role\)">\s*Teachers 2\s*</', $html);
        $this->assertMatchesRegularExpression('/handleUsersRoleFilter\(role\)">\s*Parents 1\s*</', $html);
    }

    public function test_other_admin_pages_get_a_short_title_and_a_way_back(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.settings'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/aria-label="Back to the dashboard"[\s\S]*?<h1 class="font-heading truncate"\s*>Settings<\/h1>/', $html);
    }
}
