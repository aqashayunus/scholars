<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentTopicMastery;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The phone layout of the student portal. The layout file is shared with the
 * parent portal, which gets its own navigation.
 */
class StudentMobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'home' => ['student.dashboard', 'Home'],
            'classes' => ['student.classes', 'Classes'],
            'tasks' => ['student.tasks', 'Tasks'],
            'learning' => ['student.learning', 'Learning'],
            'timetable' => ['student.timetable', null],
            'recordings' => ['student.recordings', null],
            'progress' => ['student.progress', null],
            'achievements' => ['student.achievements', null],
            'fees' => ['student.fees', null],
            'profile' => ['student.profile', null],
        ];
    }

    #[DataProvider('pages')]
    public function test_every_page_has_the_phone_navigation(string $route, ?string $activeTab): void
    {
        $student = Student::factory()->create();

        $html = $this->actingAs($student->user)->get(route($route))->assertOk()->getContent();

        $this->assertStringContainsString('m-tabbar', $html);
        foreach (['student.timetable', 'student.recordings', 'student.progress', 'student.achievements', 'student.fees', 'student.profile', 'logout'] as $link) {
            $this->assertStringContainsString(route($link), $html);
        }

        preg_match_all('/<a href="[^"]*" class="m-tab is-active"\s+aria-current="page"\s*>.*?<span>(\w+)<\/span>/s', $html, $active);
        $this->assertSame($activeTab ? [$activeTab] : [], $active[1]);
    }

    #[DataProvider('pages')]
    public function test_every_page_has_the_student_look(string $route): void
    {
        $student = Student::factory()->create();

        $html = $this->actingAs($student->user)->get(route($route))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<body class="[^"]*\bm-student\b/', $html);
        $this->assertStringContainsString('m-large', $html);
        // The messages screen has its own phone heading and people filter.
        $this->assertStringContainsString('m-chat-top', $html);
        $this->assertStringContainsString('m-chat-seg', $html);
    }

    public function test_the_student_look_stays_out_of_the_parent_portal(): void
    {
        $user = User::factory()->create(['role' => 'parent']);

        $html = $this->actingAs($user)->get(route('parent.dashboard'))->assertOk()->getContent();

        foreach (['m-student', 'mobile-student', 'm-large', 'm-chat-top', 'm-chat-seg'] as $hook) {
            $this->assertStringNotContainsString($hook, $html);
        }
    }

    public function test_topic_mastery_shows_the_saved_percentage(): void
    {
        $student = Student::factory()->create();
        StudentTopicMastery::factory()->create(['student_id' => $student->id, 'topic_name' => 'Fractions', 'mastery_percentage' => 73]);

        $this->actingAs($student->user)->get(route('student.progress'))
            ->assertOk()
            ->assertSee('width: 73%', false);
    }

    public function test_the_parent_portal_gets_its_own_navigation(): void
    {
        $user = User::factory()->create(['role' => 'parent']);

        $this->actingAs($user)->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('m-tabbar')
            ->assertSee(route('parent.fees'), false)
            ->assertDontSee(route('student.learning'), false);
    }

    public function test_the_bell_shows_unread_notifications_in_both_layouts(): void
    {
        $student = Student::factory()->create();
        UserNotification::create(['user_id' => $student->user_id, 'type' => 'task', 'title' => 'A new task for you', 'message' => 'Due on Sunday']);

        $html = $this->actingAs($student->user)->get(route('student.dashboard'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'A new task for you'));
    }

    public function test_the_phone_join_button_follows_the_15_minute_rule(): void
    {
        $student = Student::factory()->create();
        $course = Course::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'course_id' => $course->id, 'status' => 'active']);
        $class = LiveClass::create(['course_id' => $course->id, 'teacher_id' => $course->teacher_id, 'title' => 'Algebra live', 'scheduled_at' => now()->addMinutes(40), 'duration_minutes' => 60]);

        $this->actingAs($student->user)->get(route('student.dashboard'))->assertOk()
            ->assertSee('The Join button opens')
            ->assertDontSee('m-hero-btn--go');

        $class->update(['scheduled_at' => now()->addMinutes(10)]);

        $this->actingAs($student->user)->get(route('student.dashboard'))->assertOk()
            ->assertSee('m-hero-btn--go')
            ->assertDontSee('The Join button opens ');
    }
}
