<?php

namespace Tests\Feature\Admin;

use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin > Content & Media > Testimonials: add, edit, show/hide and delete the
 * quotes behind the homepage "What Our Students Say" section.
 */
class TestimonialManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Puan Aminah',
            'role' => 'Parent',
            'subject' => 'Mathematics',
            'quote' => 'Anak saya lebih yakin dalam kelas.',
            'rating' => 5,
            'is_active' => '1',
        ], $overrides);
    }

    public function test_admin_can_add_a_testimonial_and_it_shows_on_the_homepage(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.content.testimonials.store'), $this->payload())
            ->assertRedirect(route('admin.dashboard').'#content')
            ->assertSessionHas('content_subtab', 'testimonials');

        $this->assertDatabaseHas('testimonials', ['name' => 'Puan Aminah', 'is_active' => true]);

        $this->get(route('home'))->assertSee('Puan Aminah')->assertSee('Anak saya lebih yakin dalam kelas.')
            ->assertDontSee('Our first stories are on their way');
    }

    public function test_the_content_tab_lists_testimonials(): void
    {
        Testimonial::create($this->payload(['is_active' => true]));

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('New Testimonial')->assertSee('Puan Aminah');
    }

    public function test_admin_can_edit_a_testimonial(): void
    {
        $t = Testimonial::create($this->payload(['is_active' => true]));

        $this->actingAs($this->admin)
            ->put(route('admin.content.testimonials.update', $t), $this->payload(['quote' => 'Updated words.', 'rating' => 4]))
            ->assertRedirect();

        $t->refresh();
        $this->assertSame('Updated words.', $t->quote);
        $this->assertEquals(4, $t->rating);
    }

    public function test_unticking_show_hides_it_from_the_website(): void
    {
        $t = Testimonial::create($this->payload(['is_active' => true]));

        $this->actingAs($this->admin)
            ->put(route('admin.content.testimonials.update', $t), array_diff_key($this->payload(), ['is_active' => 1]))
            ->assertRedirect();

        $this->assertFalse($t->fresh()->is_active);
        $this->get(route('home'))->assertDontSee('Puan Aminah')->assertSee('Our first stories are on their way');
    }

    public function test_toggle_switches_between_shown_and_hidden(): void
    {
        $t = Testimonial::create($this->payload(['is_active' => true]));

        $this->actingAs($this->admin)->patch(route('admin.content.testimonials.toggle', $t))->assertRedirect();
        $this->assertFalse($t->fresh()->is_active);

        $this->actingAs($this->admin)->patch(route('admin.content.testimonials.toggle', $t))->assertRedirect();
        $this->assertTrue($t->fresh()->is_active);
    }

    public function test_admin_can_delete_a_testimonial(): void
    {
        $t = Testimonial::create($this->payload(['is_active' => true]));

        $this->actingAs($this->admin)->delete(route('admin.content.testimonials.destroy', $t))->assertRedirect();

        $this->assertDatabaseMissing('testimonials', ['id' => $t->id]);
    }

    public function test_name_quote_and_a_valid_rating_are_required(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.content.testimonials.store'), $this->payload(['name' => '', 'quote' => '', 'rating' => 9]))
            ->assertSessionHasErrors(['name', 'quote', 'rating']);

        $this->assertDatabaseCount('testimonials', 0);
    }

    public function test_non_admins_cannot_manage_testimonials(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $t = Testimonial::create($this->payload(['is_active' => true]));

        $this->actingAs($parent)->post(route('admin.content.testimonials.store'), $this->payload())->assertForbidden();
        $this->actingAs($parent)->delete(route('admin.content.testimonials.destroy', $t))->assertForbidden();

        $this->assertDatabaseCount('testimonials', 1);
    }
}
