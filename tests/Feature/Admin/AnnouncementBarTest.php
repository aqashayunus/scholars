<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Admin > Content & Media > Announcement Bar, and the bar on the homepage. */
class AnnouncementBarTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'aria-label="Announcement"';

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'bar_enabled' => '1',
            'bar_messages' => [
                ['icon' => '📢', 'headline' => 'INTAKE OPEN!', 'text' => 'Year 4 to Form 5'],
                ['icon' => '', 'headline' => 'SECOND ONE', 'text' => ''],
            ],
            'bar_button_label' => 'Join Us',
            'bar_button_link' => '/pricing',
            'bar_starts_on' => '',
            'bar_ends_on' => '',
        ], $overrides);
    }

    private function save(array $overrides = [])
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.content.announcement.update'), $this->payload($overrides));
    }

    public function test_the_bar_is_off_until_an_admin_turns_it_on(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee(self::MARKER, false);
    }

    public function test_admin_can_publish_the_bar_on_the_homepage_only(): void
    {
        $this->save()->assertRedirect(route('admin.dashboard').'#content')
            ->assertSessionHas('success')->assertSessionHas('content_subtab', 'announcement');

        $this->get(route('home'))->assertSee(self::MARKER, false)->assertSee('INTAKE OPEN!')
            ->assertSee('Year 4 to Form 5')->assertSee('SECOND ONE')->assertSee('Join Us')->assertSee('href="'.url('/pricing').'"', false);
        $this->get(route('about'))->assertOk()->assertDontSee(self::MARKER, false);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Save Announcement Bar');
    }

    public function test_switching_it_off_hides_it(): void
    {
        $this->save();
        $this->save(['bar_enabled' => null]);

        $this->get(route('home'))->assertDontSee(self::MARKER, false);
    }

    public function test_it_shows_from_the_first_day_to_the_last_day_included(): void
    {
        $this->save(['bar_starts_on' => '2027-01-02', 'bar_ends_on' => '2027-01-04']);

        foreach (['2027-01-01 23:59' => false, '2027-01-02 00:00' => true, '2027-01-04 23:59' => true, '2027-01-05 00:00' => false] as $time => $shown) {
            Carbon::setTestNow($time);
            $response = $this->get(route('home'));
            $shown ? $response->assertSee(self::MARKER, false) : $response->assertDontSee(self::MARKER, false);
        }
    }

    #[DataProvider('badInput')]
    public function test_bad_input_is_refused(array $overrides, string $field): void
    {
        $this->save($overrides)->assertSessionHasErrors($field)->assertSessionHas('content_subtab', 'announcement');
        $this->assertDatabaseMissing('settings', ['key' => 'announcement_bar_enabled']);
    }

    public static function badInput(): array
    {
        return [
            'no messages' => [['bar_messages' => []], 'bar_messages'],
            'messages not a list' => [['bar_messages' => 'text'], 'bar_messages'],
            'no bold text' => [['bar_messages' => [['headline' => '', 'text' => 'Hi']]], 'bar_messages.0.headline'],
            'too many messages' => [['bar_messages' => array_fill(0, 6, ['headline' => 'Hi'])], 'bar_messages'],
            'unknown icon' => [['bar_messages' => [['icon' => 'x', 'headline' => 'Hi']]], 'bar_messages.0.icon'],
            'script link' => [['bar_button_link' => 'javascript:alert(1)'], 'bar_button_link'],
            'button without a link' => [['bar_button_link' => ''], 'bar_button_link'],
            'ends before it starts' => [['bar_starts_on' => '2027-01-05', 'bar_ends_on' => '2027-01-01'], 'bar_ends_on'],
        ];
    }

    public function test_text_is_escaped(): void
    {
        $this->save(['bar_messages' => [['headline' => '<b>Hi</b>']]]);

        $this->get(route('home'))->assertSee('&lt;b&gt;Hi&lt;/b&gt;', false);
    }

    public function test_only_admins_can_change_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'teacher']))
            ->post(route('admin.content.announcement.update'), $this->payload());

        $this->assertDatabaseMissing('settings', ['key' => 'announcement_bar_enabled']);
    }
}
