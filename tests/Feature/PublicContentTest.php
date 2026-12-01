<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 2026-11-30: the public website shows real data only. No invented
 * testimonials, statistics, teachers, ratings or contact details.
 */
class PublicContentTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE = ['10,000+', 'Since 2015', 'Muhammad Hariz', 'Priya Nair', 'Daniel Wong', 'Siti Rahimah', '4,969', '12-345 6789', 'hello@olympianscholars.my', 'since 2027', 'largest student community'];

    private function assertNoSampleContent(string $html): void
    {
        foreach (self::SAMPLE as $s) {
            $this->assertStringNotContainsString($s, $html, "sample content \"{$s}\" is still on the page");
        }
    }

    private function teacher(string $name, string $status = 'active'): Teacher
    {
        $teacher = Teacher::factory()->create([
            'user_id' => User::factory()->create(['role' => 'teacher', 'name' => $name])->id,
            'application_status' => $status, 'qualification' => 'B.Ed (Hons)', 'experience_years' => 3, 'bio' => '',
        ]);
        $subject = Subject::create(['name' => 'Mathematics', 'slug' => 'pc-maths-'.$teacher->id, 'code' => 'PCM'.$teacher->id,
            'education_type' => 'secondary', 'form_year' => 'Form 4', 'category' => 'Core', 'monthly_fee' => 79, 'is_active' => true]);
        $teacher->subjects()->attach($subject->id);

        return $teacher;
    }

    public function test_public_pages_have_no_sample_content_and_show_the_real_contact_details(): void
    {
        foreach (['home', 'about', 'programmes', 'teachers', 'pricing', 'faq', 'success-stories'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertNoSampleContent($html);
            $this->assertStringContainsString('admin@olympianscholars.com', $html);
            $this->assertStringContainsString('03-8959 7999', $html);
            $this->assertStringContainsString('since 2026', $html);
        }
    }

    public function test_testimonials_appear_only_when_real_ones_exist(): void
    {
        $this->get(route('home'))->assertSee('What Our Students Say')
            ->assertSee('Our first stories are on their way')->assertDontSee('Read More Stories');
        $this->get(route('success-stories'))->assertSee('Our first stories are on their way');

        Testimonial::create(['name' => 'Puan Aminah', 'role' => 'Parent', 'quote' => 'Anak saya lebih yakin.', 'rating' => 5, 'is_active' => true]);

        $this->get(route('home'))->assertSee('What Our Students Say')->assertSee('Puan Aminah')
            ->assertDontSee('Our first stories are on their way');
        $this->get(route('success-stories'))->assertSee('Anak saya lebih yakin.');
    }

    public function test_teachers_page_lists_real_active_teachers_only(): void
    {
        $this->teacher('Cikgu Real');
        $this->teacher('Cikgu Inactive', 'inactive');

        $this->get(route('teachers'))->assertOk()
            ->assertSee('CIKGU REAL')->assertSee('B.Ed (Hons)')->assertSee('Mathematics')
            ->assertDontSee('CIKGU INACTIVE');
    }

    public function test_teacher_profile_shows_only_what_the_teacher_entered(): void
    {
        $t = $this->teacher('Cikgu Real');
        $html = $this->get(route('teacher.show', $t->id))->assertOk()->assertSee('CIKGU REAL')->assertSee('3+ years')->getContent();
        foreach (['MOE Certified Master Teaching License', 'Distinction Rate', 'SPM & IGCSE Specialist', 'Premier National University'] as $invented) {
            $this->assertStringNotContainsString($invented, $html);
        }

        $hidden = $this->teacher('Cikgu Inactive', 'inactive');
        $this->get(route('teacher.show', $hidden->id))->assertNotFound();
    }

    public function test_subject_page_shows_its_real_teachers_and_price(): void
    {
        $t = $this->teacher('Cikgu Real');
        $subject = $t->subjects()->first();

        $html = $this->get(route('subject.show', $subject))->assertOk()
            ->assertSee('CIKGU REAL')->assertSee('RM79')->getContent();
        $this->assertStringNotContainsString('Lim Wei Xuan', $html);
        $this->assertStringNotContainsString('1000+', $html);
        $this->assertNoSampleContent($html);
    }
}
