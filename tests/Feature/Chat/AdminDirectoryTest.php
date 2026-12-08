<?php

namespace Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin "New chat" directory (8 Dec 2026). It used to return the first 40
 * accounts by id and the widget searched only within them, so a teacher who
 * signed up after 40 other accounts (Naveshaa on prod) could not be found.
 */
class AdminDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        User::factory()->count(60)->create(['role' => 'student', 'is_active' => true]);
        $this->teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Naveshaa Sivapragasam', 'is_active' => true]);
    }

    public function test_staff_come_first_so_a_late_teacher_is_listed(): void
    {
        $ids = collect($this->actingAs($this->admin)->getJson(route('chat.directory'))->assertOk()->json())
            ->pluck('contact_id');

        $this->assertContains($this->teacher->id, $ids->all());
        $this->assertSame($this->teacher->id, $ids->first()); // the only other staff account
    }

    public function test_search_reaches_the_whole_school(): void
    {
        $found = collect($this->actingAs($this->admin)
            ->getJson(route('chat.directory', ['search' => 'naveshaa']))
            ->assertOk()->json());

        $this->assertSame([$this->teacher->id], $found->pluck('contact_id')->all());
    }

    public function test_the_widget_sends_the_search_to_the_server_for_admins(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('@input.debounce.300ms="if (window.__IS_ADMIN__) fetchDirectory()"', false);
    }
}
