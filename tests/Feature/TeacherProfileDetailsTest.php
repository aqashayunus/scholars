<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * My Profile: Personal Information carries what the teacher gave when they
 * registered (IC included), Teaching & Curriculum is what /teachers shows,
 * and each form only changes its own fields.
 */
class TeacherProfileDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'teacher', 'name' => 'Nur Ain Fatiha', 'phone' => '017-8024373']);
        $this->teacher = Teacher::create([
            'user_id' => $this->user->id, 'application_status' => 'active', 'qualification' => '',
            'experience_years' => 0, 'specialization' => 'Bahasa Melayu', 'teaching_levels' => 'Primary (Year 4–6)',
        ]);
    }

    private function personal(array $overrides = []): array
    {
        return array_merge(['tab' => 'profile', 'name' => 'Nur Ain Fatiha', 'phone' => '017-8024373', 'ic_number' => '950505-10-5566'], $overrides);
    }

    private function academic(array $overrides = []): array
    {
        return array_merge([
            'tab' => 'professional', 'teaching_levels_sent' => '1',
            'qualification' => 'Ijazah Sarjana Muda Pendidikan (BM)', 'institution' => 'UPSI', 'experience_years' => 4,
            'specialization' => 'Bahasa Melayu, Sejarah', 'teaching_levels' => ['Primary School (Year 4–6)', 'Lower Secondary (Form 1–3)'],
            'teaching_style' => 'Fun and interactive', 'bio' => 'I love teaching BM.',
        ], $overrides);
    }

    public function test_the_page_title_shows_an_ampersand_not_the_html_code(): void
    {
        $this->actingAs($this->user)->get(route('teacher.profile'))->assertOk()
            ->assertSee('My Profile &amp; Documents', false)
            ->assertDontSee('&amp;amp;', false);
    }

    public function test_personal_information_saves_the_ic_and_leaves_the_academic_details_alone(): void
    {
        $this->teacher->update(['qualification' => 'B.Ed', 'experience_years' => 7]);

        $this->actingAs($this->user)->put(route('teacher.profile.update'), $this->personal())->assertSessionHasNoErrors();

        $this->user->refresh();
        $this->assertSame('950505-10-5566', $this->user->ic_number);
        $this->assertTrue($this->user->matchesIc('950505105566'));
        $this->assertSame('B.Ed', $this->teacher->fresh()->qualification);
        $this->assertSame(7, (int) $this->teacher->fresh()->experience_years);
        $this->assertSame('950505-10-5566', TeacherApplication::where('user_id', $this->user->id)->value('ic_number'));

        $this->actingAs($this->user)->get(route('teacher.profile'))->assertSee('value="950505-10-5566"', false);
    }

    public function test_a_passport_is_kept_as_typed_and_a_bad_or_taken_ic_is_refused(): void
    {
        $this->actingAs($this->user)->put(route('teacher.profile.update'), $this->personal(['ic_number' => 'a1234567']))->assertSessionHasNoErrors();
        $this->assertSame('A1234567', $this->user->fresh()->passport_number);

        $this->actingAs($this->user)->put(route('teacher.profile.update'), $this->personal(['ic_number' => '991399-10-5566']))
            ->assertSessionHasErrors('ic_number');

        $other = User::factory()->create(['role' => 'teacher']);
        $other->setIcNumber('880808-08-8888');
        $other->save();
        $this->actingAs($this->user)->put(route('teacher.profile.update'), $this->personal(['ic_number' => '880808088888']))
            ->assertSessionHasErrors(['ic_number' => 'This IC number is already registered to another account.']);
    }

    public function test_teaching_and_curriculum_saves_what_the_public_profile_shows(): void
    {
        $this->actingAs($this->user)->put(route('teacher.profile.update'), $this->academic())->assertSessionHasNoErrors();

        $t = $this->teacher->fresh();
        $this->assertSame('UPSI', $t->institution);
        $this->assertSame('Primary School (Year 4–6), Lower Secondary (Form 1–3)', $t->teaching_levels);
        $this->assertSame('017-8024373', $this->user->fresh()->phone, 'the personal details are not touched');

        $this->get(route('teacher.show', $t))->assertOk()
            ->assertSee('Ijazah Sarjana Muda Pendidikan (BM) — UPSI')
            ->assertSee('Sejarah')
            ->assertSee('I love teaching BM.');
        $this->get(route('teachers'))->assertOk()->assertSee('Ijazah Sarjana Muda Pendidikan (BM) — UPSI');

        // Unticking every level clears them.
        $this->actingAs($this->user)->put(route('teacher.profile.update'), $this->academic(['teaching_levels' => null]))->assertSessionHasNoErrors();
        $this->assertNull($this->teacher->fresh()->teaching_levels);
    }

    public function test_levels_and_subjects_from_the_profile_count_on_the_public_page_until_admin_assigns_subjects(): void
    {
        $this->teacher->update(['specialization' => 'Mathematics, Science*', 'teaching_levels' => 'Lower Secondary (Form 1–3)']);

        $this->assertSame(['Mathematics', 'Science'], $this->teacher->fresh()->publicSubjectNames());
        $this->assertSame(['secondary'], $this->teacher->fresh()->publicLevels());
    }

    public function test_the_qualification_is_required_on_the_academic_form(): void
    {
        $this->actingAs($this->user)->put(route('teacher.profile.update'), $this->academic(['qualification' => '']))
            ->assertSessionHasErrors('qualification');
    }
}
