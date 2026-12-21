<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Subject;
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

        $this->assertStringContainsString('<body class="m-portal m-app m-admin', $html);
        $this->assertStringContainsString('class="m-only m-topbar"', $html);
        $this->assertStringContainsString('class="m-only m-tabbar"', $html);

        foreach (['overview' => 'Home', 'users' => 'People', 'courses' => 'Classes', 'financials' => 'Finance'] as $key => $label) {
            $this->assertMatchesRegularExpression(
                '/href="'.preg_quote(route('admin.dashboard').'#'.$key, '/').'" class="m-tab"[\s\S]*?<span>'.$label.'<\/span>/',
                $html
            );
        }

        // The rest of the sections are in More, next to Settings
        foreach (['Master timetable', 'Attendance', 'Class requests', 'Teachers', 'Parent accounts', 'Teacher claims', 'Full reports', 'Email settings'] as $label) {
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

        $this->assertMatchesRegularExpression('/aria-label="Back to the dashboard"[\s\S]*?<h1\s*>Settings<\/h1>/', $html);
    }

    public function test_home_lists_only_what_is_waiting(): void
    {
        Subject::query()->update(['is_active' => false]); // the sample subjects have no diagnostic test
        $admin = $this->admin();
        $toDo = fn () => str($this->actingAs($admin)->get(route('admin.dashboard'))->getContent())->betweenFirst('aria-label="To do"', '</section>')->value();

        $this->assertStringContainsString('Nothing is waiting for you.', $toDo());

        Payment::factory()->create(['status' => 'pending']);

        $html = $toDo();
        $this->assertStringContainsString('Payments to verify', $html);
        $this->assertStringContainsString('<b class="m-count">1</b>', $html);
        $this->assertStringNotContainsString('Teacher applications', $html);
        $this->assertStringNotContainsString('Nothing is waiting', $html);
    }

    public function test_home_figures_come_from_the_records(): void
    {
        User::factory()->count(2)->create(['role' => 'student']);
        User::factory()->create(['role' => 'teacher']);

        $this->actingAs($this->admin())->get(route('admin.dashboard'))
            ->assertSee('<b>2</b><span>Students</span>', false)
            ->assertSee('<b>1</b><span>Teacher</span>', false)
            ->assertSee('<b>0</b><span>Classes today</span>', false)
            ->assertSee('No payments yet.');
    }

    public function test_every_pop_up_is_inside_the_page(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.dashboard'))->getContent();
        $before = str($html)->betweenFirst('<main class="admin-main">', '<div id="adminImageZoomModal"')->value();
        $before = preg_replace('/<(script|style)\b.*?<\/\1>|<!--.*?-->/s', '', $before);

        // One closing tag too many ends the page early and leaves the pop-ups after it unstyled on phones
        $this->assertSame(preg_match_all('/<div\b/', $before), substr_count($before, '</div>'));
    }

    public function test_messages_has_the_phone_heading_and_people_switch(): void
    {
        $this->actingAs($this->admin())->get(route('admin.dashboard'))
            ->assertSee('m-only m-chat-top', false)
            ->assertSee(':aria-pressed="adminRoleFilter === \'teacher\'"', false);
    }
}
