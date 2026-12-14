<?php

namespace Tests\Feature\Teacher;

use App\Models\Course;
use App\Models\LiveClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassClaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Claim rules (8 Dec 2026, Sisi): only a completed class the teacher taught,
 * a fixed RM30 per class, and bank details must be on file. The class details
 * on the claim come from the class, never from the form.
 */
class ClaimSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private const BANK = ['bank_name' => 'Maybank', 'bank_account_number' => '1234567890', 'bank_account_holder' => 'Siti Aminah'];

    /** Every claim is signed: the declaration ticked, with the saved signature (14 Dec 2026). */
    private const SIGNED = ['declaration' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** A teacher with a saved signature, unless signature_path is given. */
    protected function makeTeacher(array $overrides = []): Teacher
    {
        $user = User::factory()->create(['role' => 'teacher']);

        $teacher = Teacher::create(array_merge([
            'user_id' => $user->id,
            'qualification' => 'B.Ed',
            'experience_years' => 5,
        ], $overrides));

        if (! array_key_exists('signature_path', $overrides)) {
            $path = "signatures/teacher-{$teacher->id}/sig.png";
            Storage::disk('local')->put($path, 'png');
            $teacher->update(['signature_path' => $path, 'signature_updated_at' => now()]);
        }

        return $teacher;
    }

    /** A class of this teacher's own course. */
    private function classOf(Teacher $teacher, string $startsAt = '-1 day', int $minutes = 60, string $status = 'upcoming'): LiveClass
    {
        $subject = Subject::firstOrCreate(['slug' => 'claim-math'], ['name' => 'Mathematics', 'level' => 'SPM']);
        $course = Course::create(['title' => 'SPM Maths', 'subject_id' => $subject->id, 'teacher_id' => $teacher->id,
            'level' => 'Form 5', 'status' => 'published', 'price' => 0]);

        $lc = LiveClass::create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'title' => 'Algebra Revision',
            'scheduled_at' => now()->modify($startsAt), 'duration_minutes' => $minutes]);
        if ($status === 'cancelled') {
            $lc->forceFill(['status' => 'cancelled'])->saveQuietly();
        }

        return $lc;
    }

    public function test_teacher_without_bank_details_is_blocked_from_submitting_a_claim(): void
    {
        $teacher = $this->makeTeacher();

        $this->actingAs($teacher->user)
            ->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $this->classOf($teacher)->id])
            ->assertSessionHasErrors('bank');

        $this->assertSame(0, TeacherClassClaim::count());
    }

    public function test_an_invalid_account_number_on_file_also_blocks_the_claim(): void
    {
        $teacher = $this->makeTeacher(['bank_name' => 'Maybank', 'bank_account_number' => 'abc', 'bank_account_holder' => 'Siti']);

        $this->actingAs($teacher->user)
            ->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $this->classOf($teacher)->id])
            ->assertSessionHasErrors('bank');
    }

    public function test_a_completed_class_is_claimed_at_the_fixed_rm30_with_its_own_details(): void
    {
        Storage::fake('public');
        $teacher = $this->makeTeacher(self::BANK);
        $lc = $this->classOf($teacher, '-2 days', 90);

        $this->actingAs($teacher->user)->post(route('teacher.claims.store'), self::SIGNED + [
            'live_class_id' => $lc->id,
            // Ignored: the amount and class details are not taken from the form.
            'rate_per_class' => 500,
            'amount' => 500,
            'subject_name' => 'Made up',
            'class_title' => 'Made up',
            'class_date' => '2020-01-01',
            'duration_minutes' => 480,
            'proof_attachment' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('teacher.claims'));

        $claim = TeacherClassClaim::firstOrFail();
        $this->assertEquals(30.00, (float) $claim->amount);
        $this->assertEquals(30.00, (float) $claim->rate_per_class);
        $this->assertStringStartsWith('Mathematics', $claim->subject_name); // display name, e.g. 'Mathematics - Form 4–5'
        $this->assertSame('Algebra Revision', $claim->class_title);
        $this->assertSame($lc->scheduled_at->toDateString(), $claim->class_date->toDateString());
        $this->assertSame(90, (int) $claim->duration_minutes);
        $this->assertSame($lc->course_id, $claim->course_id);
        $this->assertSame('pending', $claim->status);
        $this->assertSame('Siti Aminah', $claim->bank_account_holder);
        $this->assertSame($teacher->signature_path, $claim->signature_path);
        $this->assertNotNull($claim->signed_at);
        $this->assertNotNull($claim->signed_ip);
        $this->assertNotNull($claim->proof_attachment_path);
    }

    public function test_a_class_that_has_not_finished_cannot_be_claimed(): void
    {
        $teacher = $this->makeTeacher(self::BANK);

        foreach ([$this->classOf($teacher, '+1 day'), $this->classOf($teacher, '-30 minutes', 60)] as $lc) {
            $this->actingAs($teacher->user)
                ->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $lc->id])
                ->assertSessionHasErrors('live_class_id');
        }
        $this->assertSame(0, TeacherClassClaim::count());
    }

    public function test_a_cancelled_class_cannot_be_claimed(): void
    {
        $teacher = $this->makeTeacher(self::BANK);
        $lc = $this->classOf($teacher, '-1 day', 60, 'cancelled');

        $this->actingAs($teacher->user)
            ->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $lc->id])
            ->assertSessionHasErrors('live_class_id');
        $this->assertSame(0, TeacherClassClaim::count());
    }

    public function test_a_teacher_cannot_claim_another_teachers_class(): void
    {
        $teacher = $this->makeTeacher(self::BANK);
        $other = $this->classOf($this->makeTeacher());

        $this->actingAs($teacher->user)
            ->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $other->id])
            ->assertSessionHasErrors('live_class_id');
        $this->assertSame(0, TeacherClassClaim::count());
    }

    public function test_a_claim_without_a_class_is_refused(): void
    {
        $teacher = $this->makeTeacher(self::BANK);

        $this->actingAs($teacher->user)->post(route('teacher.claims.store'), self::SIGNED + [
            'claim_type' => 'manual',
            'subject_name' => 'Mathematics',
            'class_title' => 'Algebra',
            'class_date' => now()->toDateString(),
            'duration_minutes' => 60,
        ])->assertSessionHasErrors('live_class_id');
        $this->assertSame(0, TeacherClassClaim::count());
    }

    public function test_duplicate_claim_on_same_live_class_is_blocked(): void
    {
        $teacher = $this->makeTeacher(self::BANK);
        $lc = $this->classOf($teacher);

        $this->actingAs($teacher->user)->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $lc->id])
            ->assertRedirect(route('teacher.claims'));
        $this->actingAs($teacher->user)->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $lc->id])
            ->assertSessionHasErrors('live_class_id');

        $this->assertSame(1, TeacherClassClaim::count());
    }

    public function test_teacher_can_update_bank_details(): void
    {
        $teacher = $this->makeTeacher();

        $response = $this->actingAs($teacher->user)->post(route('teacher.claims.bank-details'), [
            'bank_name' => 'Public Bank',
            'bank_account_number' => '5566-7788 99',
            'bank_account_holder' => 'Jane Doe',
        ]);

        $response->assertRedirect(route('teacher.claims'));
        $teacher->refresh();
        $this->assertEquals('Public Bank', $teacher->bank_name);
        $this->assertEquals('5566-7788 99', $teacher->bank_account_number);
        $this->assertEquals('Jane Doe', $teacher->bank_account_holder);
    }

    public function test_bank_details_need_a_real_account_number_and_holder(): void
    {
        $teacher = $this->makeTeacher();

        $this->actingAs($teacher->user)->post(route('teacher.claims.bank-details'), [
            'bank_name' => 'Public Bank',
            'bank_account_number' => '12ab',
            'bank_account_holder' => '',
        ])->assertSessionHasErrors(['bank_account_number', 'bank_account_holder']);

        $this->assertNull($teacher->fresh()->bank_account_number);
    }

    public function test_claims_page_lists_only_finished_classes_and_shows_rm30(): void
    {
        $teacher = $this->makeTeacher(self::BANK);
        $done = $this->classOf($teacher, '-1 day');
        $running = $this->classOf($teacher, '-30 minutes', 60);
        $future = $this->classOf($teacher, '+1 day');

        $response = $this->actingAs($teacher->user)->get(route('teacher.claims'))->assertOk();

        $ids = collect($response->viewData('completedClasses'))->pluck('id')->all();
        $this->assertContains($done->id, $ids);
        $this->assertNotContains($running->id, $ids);
        $this->assertNotContains($future->id, $ids);
        $response->assertSee('RM 30.00')->assertDontSee('Manual Class Entry');
    }

    // ── Digital signature (14 Dec 2026, Sisi): drawn once, reused on every claim ──

    /** A drawn-looking signature: a dark scribble on a transparent canvas. */
    private function signaturePng(bool $blank = false): string
    {
        $img = imagecreatetruecolor(400, 150);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        if (! $blank) {
            imagesetthickness($img, 3);
            $ink = imagecolorallocate($img, 15, 23, 42);
            for ($i = 0; $i < 8; $i++) {
                imageline($img, 20 + $i * 45, 40 + ($i % 2) * 60, 65 + $i * 45, 100 - ($i % 2) * 60, $ink);
            }
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    public function test_a_claim_without_a_saved_signature_is_refused(): void
    {
        $teacher = $this->makeTeacher(self::BANK + ['signature_path' => null]);

        $this->actingAs($teacher->user)
            ->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $this->classOf($teacher)->id])
            ->assertSessionHasErrors('signature');

        $this->assertSame(0, TeacherClassClaim::count());
    }

    public function test_a_claim_without_the_declaration_ticked_is_refused(): void
    {
        $teacher = $this->makeTeacher(self::BANK);

        $this->actingAs($teacher->user)
            ->post(route('teacher.claims.store'), ['live_class_id' => $this->classOf($teacher)->id])
            ->assertSessionHasErrors('declaration');

        $this->assertSame(0, TeacherClassClaim::count());
    }

    public function test_teacher_saves_a_drawn_signature_privately(): void
    {
        $teacher = $this->makeTeacher(['signature_path' => null]);

        $this->actingAs($teacher->user)
            ->postJson(route('teacher.claims.signature'), ['signature' => $this->signaturePng()])
            ->assertOk()
            ->assertJson(['ok' => true])
            ->assertJsonPath('signature', fn ($uri) => str_starts_with($uri, 'data:image/png;base64,'));

        $teacher->refresh();
        $this->assertNotNull($teacher->signature_updated_at);
        $this->assertStringStartsWith("signatures/teacher-{$teacher->id}/", $teacher->signature_path);
        Storage::disk('local')->assertExists($teacher->signature_path);
        $this->assertArrayNotHasKey('signature_path', $teacher->toArray());
    }

    public function test_redrawing_keeps_the_signature_an_earlier_claim_was_signed_with(): void
    {
        $teacher = $this->makeTeacher(self::BANK);
        $first = $teacher->signature_path;

        $this->actingAs($teacher->user)->post(route('teacher.claims.store'), self::SIGNED + ['live_class_id' => $this->classOf($teacher)->id]);
        $this->actingAs($teacher->user)->postJson(route('teacher.claims.signature'), ['signature' => $this->signaturePng()])->assertOk();

        $this->assertNotSame($first, $teacher->refresh()->signature_path);
        $this->assertSame($first, TeacherClassClaim::firstOrFail()->signature_path);
        Storage::disk('local')->assertExists($first);
    }

    public function test_a_blank_or_fake_signature_is_refused(): void
    {
        $teacher = $this->makeTeacher(['signature_path' => null]);

        foreach ([$this->signaturePng(blank: true), 'data:image/png;base64,'.base64_encode('<?php echo 1;'), 'data:image/svg+xml;base64,PHN2Zz4=', 'hello'] as $bad) {
            $this->actingAs($teacher->user)
                ->postJson(route('teacher.claims.signature'), ['signature' => $bad])
                ->assertStatus(422)
                ->assertJsonValidationErrors('signature');
        }

        $this->assertNull($teacher->refresh()->signature_path);
    }

    public function test_only_teachers_can_save_a_signature(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)
            ->postJson(route('teacher.claims.signature'), ['signature' => $this->signaturePng()])
            ->assertForbidden();
    }
}
