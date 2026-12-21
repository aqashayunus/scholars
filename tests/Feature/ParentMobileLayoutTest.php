<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\ShortName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The phone layout of the parent portal (same layout file as the student portal).
 */
class ParentMobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'home' => ['parent.dashboard', 'Home'],
            'progress' => ['parent.progress', 'Progress'],
            'timetable' => ['parent.timetable', 'Timetable'],
            'fees' => ['parent.fees', 'Fees'],
            'payments' => ['parent.payments', 'Fees'],
            'classes' => ['parent.classes', null],
            'attendance' => ['parent.attendance', null],
            'tasks' => ['parent.tasks', null],
            'profile' => ['parent.profile', null],
        ];
    }

    private function parentWithChildren(int $count = 1): array
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $children = Student::factory()->count($count)->create(['parent_user_id' => $parent->id]);

        return [$parent, $children];
    }

    #[DataProvider('pages')]
    public function test_every_page_has_the_parent_phone_navigation(string $route, ?string $activeTab): void
    {
        [$parent] = $this->parentWithChildren();

        $html = $this->actingAs($parent)->get(route($route))->assertOk()->getContent();

        $this->assertStringContainsString('m-portal', $html);
        $this->assertStringContainsString('m-tabbar', $html);
        foreach (['parent.classes', 'parent.attendance', 'parent.tasks', 'parent.payments', 'parent.profile', 'logout'] as $link) {
            $this->assertStringContainsString(route($link), $html);
        }
        $this->assertStringNotContainsString(route('student.dashboard'), $html);

        preg_match_all('/<a href="[^"]*" class="m-tab is-active"\s+aria-current="page"\s*>.*?<span>(\w+)<\/span>/s', $html, $active);
        $this->assertSame($activeTab ? [$activeTab] : [], $active[1]);
    }

    #[DataProvider('pages')]
    public function test_every_page_has_the_shared_phone_look(string $route): void
    {
        [$parent] = $this->parentWithChildren();

        $html = $this->actingAs($parent)->get(route($route))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<body class="[^"]*\bm-app m-parent\b/', $html);
        foreach (['m-large', 'm-chat-top', "My child's chats"] as $part) {
            $this->assertStringContainsString($part, $html);
        }
    }

    public function test_four_children_open_a_list_instead_of_tabs(): void
    {
        [$parent, $children] = $this->parentWithChildren(4);

        $this->actingAs($parent)->get(route('parent.progress', ['child_id' => $children[1]->id]))
            ->assertOk()
            ->assertSee('2 of 4 children')
            ->assertSee(route('parent.progress', ['child_id' => $children[3]->id]), false);
    }

    /** Late, excused and unmarked classes all used to say "Absent". */
    public function test_past_classes_show_the_real_attendance(): void
    {
        [$parent, $children] = $this->parentWithChildren();
        $course = Course::factory()->create();
        Enrollment::create(['student_id' => $children[0]->id, 'course_id' => $course->id]);
        foreach ([1 => 'attended', 2 => 'late', 3 => 'excused', 4 => null] as $daysAgo => $status) {
            $class = LiveClass::create(['title' => "Class $daysAgo", 'course_id' => $course->id, 'teacher_id' => $course->teacher_id, 'scheduled_at' => now()->subDays($daysAgo), 'duration_minutes' => 60, 'status' => 'completed']);
            if ($status) {
                StudentAttendance::create(['student_id' => $children[0]->id, 'live_class_id' => $class->id, 'status' => $status]);
            }
        }

        $html = $this->actingAs($parent)->get(route('parent.classes'))->assertOk()->getContent();
        $past = strstr($html, "activeTab === 'past'\" x-cloak");

        $this->assertNotFalse($past);
        foreach (['Attended', 'Late', 'Excused', 'Not marked yet'] as $label) {
            $this->assertStringContainsString($label.'</span>', $past);
        }
        $this->assertStringNotContainsString('✗ Absent', $past);
        $this->assertStringNotContainsString('>Absent<', $past);
    }

    public function test_a_parent_with_two_children_can_switch_child_on_the_phone(): void
    {
        [$parent, $children] = $this->parentWithChildren(2);

        $this->actingAs($parent)->get(route('parent.progress', ['child_id' => $children[1]->id]))
            ->assertOk()
            ->assertSee('Choose a child')
            ->assertSeeInOrder(['aria-current="true"', ShortName::first($children[1]->user->name)], false)
            ->assertSee(route('parent.progress', ['child_id' => $children[0]->id]), false);
    }

    public function test_home_shows_the_open_task_count(): void
    {
        [$parent, $children] = $this->parentWithChildren();
        StudentAssignment::factory()->count(2)->create(['student_id' => $children[0]->id]);

        $html = $this->actingAs($parent)->get(route('parent.dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<b>2<\/b><span>Tasks to do</', $html);
        $this->assertStringContainsString('Coming up', $html);
    }

    public function test_mark_all_as_read_works_for_a_parent(): void
    {
        [$parent] = $this->parentWithChildren();
        UserNotification::create(['user_id' => $parent->id, 'type' => 'fee', 'title' => 'Invoice ready', 'message' => 'December fees']);

        $html = $this->actingAs($parent)->get(route('parent.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString(route('parent.notifications.readAll'), $html);

        $this->actingAs($parent)->postJson(route('parent.notifications.readAll'))->assertOk()->assertJson(['success' => true]);
        $this->assertNotNull(UserNotification::where('user_id', $parent->id)->first()->read_at);
    }

    public function test_payment_history_pay_buttons_lead_to_the_fees_page(): void
    {
        [$parent] = $this->parentWithChildren();

        $this->actingAs($parent)->get(route('parent.payments'))
            ->assertOk()
            ->assertDontSee('@click="openPayAllModal()"', false);
    }
}
