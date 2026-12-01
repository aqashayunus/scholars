<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LiveClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Admin\CurriculumService;
use App\Services\TimetableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A class assigned to a teacher (a relief teacher, or the Google Calendar
 * co-host) shows only for that teacher. The course owner sees their course's
 * classes only when no teacher is assigned.
 */
class TeacherClassVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $owner;

    private Teacher $relief;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = Teacher::factory()->create();
        $this->relief = Teacher::factory()->create();
        $this->course = Course::factory()->create(['teacher_id' => $this->owner->id]);
    }

    private function classFor(?Teacher $teacher, string $title, int $hoursAhead = 2): LiveClass
    {
        return LiveClass::create([
            'course_id' => $this->course->id,
            'teacher_id' => $teacher?->id,
            'title' => $title,
            'scheduled_at' => now()->addHours($hoursAhead),
            'duration_minutes' => 60,
            'status' => 'upcoming',
        ]);
    }

    /** @return list<string> */
    private function timetableTitles(Teacher $teacher): array
    {
        $user = User::findOrFail($teacher->user_id);
        $events = app(TimetableService::class)->eventsJson($user, now()->startOfDay()->toIso8601String(), now()->addDays(2)->toIso8601String(), (int) now()->year, 'teacher', null, null);

        return collect($events['events'])->where('type', 'live_class')->pluck('title')->values()->all();
    }

    public function test_a_relief_class_shows_only_for_the_relief_teacher(): void
    {
        $this->classFor($this->relief, 'Relief class');

        $this->assertContains('Relief class', $this->timetableTitles($this->relief));
        $this->assertNotContains('Relief class', $this->timetableTitles($this->owner));
    }

    public function test_the_course_owner_sees_their_own_and_unassigned_classes(): void
    {
        $this->classFor($this->owner, 'Own class');
        $this->classFor(null, 'Unassigned class');

        $titles = $this->timetableTitles($this->owner);
        $this->assertContains('Own class', $titles);
        $this->assertContains('Unassigned class', $titles);
        $this->assertSame([], $this->timetableTitles($this->relief));
    }

    public function test_the_query_scope_matches_the_rule(): void
    {
        $own = $this->classFor($this->owner, 'Own');
        $unassigned = $this->classFor(null, 'Unassigned');
        $relief = $this->classFor($this->relief, 'Relief');

        $ownerIds = LiveClass::taughtBy($this->owner, [$this->course->id])->pluck('id')->all();
        $reliefIds = LiveClass::taughtBy($this->relief, [])->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$own->id, $unassigned->id], $ownerIds);
        $this->assertSame([$relief->id], $reliefIds);
    }

    public function test_the_dashboard_todays_classes_card_lists_the_relief_class_for_the_relief_teacher_only(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $class = $this->classFor($this->relief, 'Relief class');
        $class->update(['meeting_url' => 'https://meet.google.com/abc-defg-hij']);
        $this->classFor($this->owner, 'Ended class', -3);

        $this->actingAs(User::findOrFail($this->relief->user_id))
            ->get(route('teacher.dashboard'))->assertOk()
            ->assertSee('Relief class')
            ->assertDontSee('No running or upcoming classes today.')
            // Not the relief teacher's course, so Join goes to the Meet link
            ->assertSee('https://meet.google.com/abc-defg-hij');

        $this->actingAs(User::findOrFail($this->owner->user_id))
            ->get(route('teacher.dashboard'))->assertOk()
            ->assertDontSee('Relief class')
            ->assertDontSee('Ended class')
            ->assertSee('No running or upcoming classes today.');
    }

    public function test_changing_the_course_teacher_hands_over_upcoming_classes_but_not_relief_ones(): void
    {
        $newTeacher = Teacher::factory()->create();
        $upcoming = $this->classFor($this->owner, 'Upcoming');
        $reliefClass = $this->classFor($this->relief, 'Relief');
        $past = LiveClass::create([
            'course_id' => $this->course->id, 'teacher_id' => $this->owner->id, 'title' => 'Past',
            'scheduled_at' => now()->subDay(), 'duration_minutes' => 60, 'status' => 'completed',
        ]);

        app(CurriculumService::class)->updateCourse($this->course, ['teacher_id' => (string) $newTeacher->id]);

        $this->assertSame($newTeacher->id, $upcoming->fresh()->teacher_id);
        $this->assertSame($this->relief->id, $reliefClass->fresh()->teacher_id);
        $this->assertSame($this->owner->id, $past->fresh()->teacher_id);
    }
}
