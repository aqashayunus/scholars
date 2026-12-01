<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LiveClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Google\GoogleCalendarSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesGoogleServiceAccount;
use Tests\TestCase;

/** "Sync now" on the admin Master Timetable runs the Google Calendar sync. */
class GoogleCalendarSyncButtonTest extends TestCase
{
    use FakesGoogleServiceAccount;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    protected function tearDown(): void
    {
        $this->forgetGoogleServiceAccount();
        parent::tearDown();
    }

    /** @param list<array<string, mixed>> $items */
    private function fakeCalendar(array $items): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['items' => $items]),
        ]);
    }

    public function test_sync_now_creates_classes_and_reports_what_changed(): void
    {
        $this->fakeGoogleServiceAccount();
        $course = Course::factory()->create(['teacher_id' => Teacher::factory()->create()->id]);
        $start = now()->addDays(2)->setTime(14, 0);
        $this->fakeCalendar([
            [
                'id' => 'evt_1', 'status' => 'confirmed', 'summary' => "[{$course->sync_code}] Trial class",
                'start' => ['dateTime' => $start->toRfc3339String()],
                'end' => ['dateTime' => $start->copy()->addHour()->toRfc3339String()],
            ],
            [
                'id' => 'evt_2', 'status' => 'confirmed', 'summary' => 'Staff meeting',
                'start' => ['dateTime' => $start->toRfc3339String()],
                'end' => ['dateTime' => $start->copy()->addHour()->toRfc3339String()],
            ],
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.google.sync-calendar'))
            ->assertRedirect(route('admin.dashboard').'#timetable')
            ->assertSessionHas('success', 'Google Calendar synced: 1 new. 1 event(s) skipped: no [OS-…] course code in the title.');

        $this->assertDatabaseHas('live_classes', ['google_event_id' => 'evt_1', 'title' => 'Trial class']);
        $this->assertNotNull(GoogleCalendarSync::lastRunAt());
    }

    public function test_nothing_to_change_says_up_to_date(): void
    {
        $this->fakeGoogleServiceAccount();
        $this->fakeCalendar([]);

        $this->actingAs($this->admin)
            ->post(route('admin.google.sync-calendar'))
            ->assertSessionHas('success', 'Google Calendar synced. Everything is already up to date.');
    }

    public function test_a_google_sign_in_failure_shows_the_fix(): void
    {
        $this->fakeGoogleServiceAccount();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['error' => 'unauthorized_client', 'error_description' => 'Client is unauthorized'], 401),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.google.sync-calendar'))
            ->assertSessionHas('error', fn (string $m) => str_starts_with($m, 'Google sign-in failed. Domain-wide delegation'));

        $this->assertSame(0, LiveClass::count());
    }

    public function test_without_a_key_it_says_not_connected(): void
    {
        config(['services.google_workspace.credentials' => null]);

        $this->actingAs($this->admin)
            ->post(route('admin.google.sync-calendar'))
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'not connected'));
    }

    public function test_only_admins_can_sync(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)->post(route('admin.google.sync-calendar'))->assertForbidden();
    }

    public function test_the_timetable_tab_shows_the_button_only_when_connected(): void
    {
        config(['services.google_workspace.credentials' => null]);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Google Calendar sync');

        $this->fakeGoogleServiceAccount();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Google Calendar sync')->assertSee('Sync now')->assertSee('Last synced:');
    }
}
