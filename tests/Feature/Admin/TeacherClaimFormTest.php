<?php

namespace Tests\Feature\Admin;

use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\TeacherClassClaim;
use App\Models\User;
use App\Services\Admin\TeacherClaimFormService;
use App\Support\AmountInWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

/**
 * Admin's monthly teacher claim form (14 Dec 2026, Sisi): a PDF per teacher
 * per month, approved and paid claims, month by class date, with the
 * teacher's IC and the company's SSM number.
 */
class TeacherClaimFormTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Office Admin']);
        $this->teacher = Teacher::create([
            'user_id' => User::factory()->create(['role' => 'teacher', 'name' => 'Siti Aminah'])->id,
            'qualification' => 'B.Ed',
            'experience_years' => 5,
            'bank_name' => 'Maybank',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Siti Aminah',
        ]);
    }

    private function claim(string $number, string $classDate, string $status = 'approved', ?Teacher $teacher = null): TeacherClassClaim
    {
        return TeacherClassClaim::create([
            'claim_number' => $number,
            'teacher_id' => ($teacher ?? $this->teacher)->id,
            'subject_name' => 'Mathematics',
            'class_title' => 'Algebra '.$number,
            'class_date' => $classDate,
            'duration_minutes' => 90,
            'rate_per_class' => 30,
            'amount' => 30,
            'bank_name' => 'Maybank',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Siti Aminah',
            'status' => $status,
        ]);
    }

    private function pdfText(string $content): string
    {
        return (new Parser)->parseContent($content)->getText();
    }

    public function test_admin_downloads_a_pdf_with_only_that_months_approved_and_paid_claims(): void
    {
        $this->claim('CLM-A1', '2026-12-03');
        $this->claim('CLM-A2', '2026-12-31');
        $this->claim('CLM-PAID', '2026-12-12', 'paid')->update(['paid_at' => '2026-12-20 10:00:00']);
        $this->claim('CLM-PENDING', '2026-12-10', 'pending');
        $this->claim('CLM-REJECTED', '2026-12-11', 'rejected');
        $this->claim('CLM-NOV', '2026-11-30');
        $this->claim('CLM-JAN', '2027-01-01');
        $other = Teacher::create(['user_id' => User::factory()->create(['role' => 'teacher'])->id, 'qualification' => 'B.Ed', 'experience_years' => 1]);
        $this->claim('CLM-OTHER', '2026-12-05', 'approved', $other);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Claim-Form_'.$this->teacher->code.'_2026-12.pdf', (string) $response->headers->get('content-disposition'));

        $text = $this->pdfText($response->getContent());
        $this->assertStringContainsString('CLM-A1', $text);
        $this->assertStringContainsString('CLM-A2', $text);
        $this->assertStringContainsString('CLM-PAID', $text);
        $this->assertStringContainsString('20 Dec 2026', $text); // paid date in the Status column
        foreach (['CLM-PENDING', 'CLM-REJECTED', 'CLM-NOV', 'CLM-JAN', 'CLM-OTHER'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $text);
        }
        $this->assertStringContainsString('SITI AMINAH', $text);
        $this->assertStringContainsString('RM 90.00', $text); // total claimed
        $this->assertStringContainsString('Ringgit Malaysia Ninety Only', $text);
        $this->assertStringContainsString('(RM 30.00)', $text); // less: already paid
        $this->assertMatchesRegularExpression('/BALANCE PAYABLE\s+RM 60\.00/', $text);
        $this->assertStringContainsString('TCF-202612-'.$this->teacher->code, $text);
        $this->assertStringContainsString('Page 1 of 1', $text);
    }

    public function test_the_signatures_are_on_one_line_and_a_full_month_fits_on_one_page(): void
    {
        // 18 Dec 2026 (Sisi): claimant, verified by and approved by side by side; one page
        foreach (range(1, 28) as $day) {
            $this->claim('CLM-'.$day, sprintf('2026-12-%02d', $day));
        }

        $response = $this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']));
        $text = $this->pdfText($response->getContent());

        $this->assertStringContainsString('Page 1 of 1', $text);
        $this->assertMatchesRegularExpression('/Claimant[\s\S]*Verified by[\s\S]*Approved by/', $text);
        $this->assertStringNotContainsString('Prepared by', $text);
        $this->assertSame(1, (new Parser)->parseContent($response->getContent())->getDetails()['Pages']);
    }

    public function test_the_form_shows_the_teacher_ic_and_the_company_registration(): void
    {
        config(['company.legal_name' => 'Olympia Education Sdn Bhd', 'company.registration_no' => '202401012345']);
        TeacherApplication::factory()->create([
            'user_id' => $this->teacher->user_id,
            'email' => $this->teacher->user->email,
            'ic_number' => '900101145678',
        ]);
        $this->claim('CLM-A1', '2026-12-03');

        $content = $this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']))
            ->assertOk()->getContent();
        $text = $this->pdfText($content);

        $this->assertStringContainsString('900101-14-5678', $text);
        $this->assertStringContainsString('Olympia Education Sdn Bhd', $text);
        $this->assertStringContainsString('SSM Reg. No. 202401012345', $text);
    }

    public function test_the_teachers_digital_signature_and_signing_date_are_on_the_form(): void
    {
        Storage::fake('local');
        $img = imagecreatetruecolor(300, 100);
        imageline($img, 10, 50, 290, 60, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagepng($img);
        Storage::disk('local')->put('signatures/teacher-1/a.png', (string) ob_get_clean());

        $this->claim('CLM-OLD', '2026-12-02'); // submitted before signatures existed
        $this->claim('CLM-S1', '2026-12-03')->update(['signature_path' => 'signatures/teacher-1/a.png', 'signed_at' => '2026-12-04 09:15:00']);
        $this->claim('CLM-S2', '2026-12-08')->update(['signature_path' => 'signatures/teacher-1/a.png', 'signed_at' => '2026-12-09 21:30:00']);

        $content = $this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']))
            ->assertOk()->getContent();
        $text = $this->pdfText($content);

        $this->assertStringContainsString('digitally signed', $text);
        $this->assertStringContainsString('09 Dec 2026, 9:30 PM', $text); // the latest signing
        $this->assertStringContainsString('2 of 3 claims signed digitally', $text);
        $this->assertStringContainsString('/Subtype /Image', $content);
    }

    public function test_an_unsigned_month_keeps_a_blank_line_to_sign_by_hand(): void
    {
        $this->claim('CLM-OLD', '2026-12-02');

        $text = $this->pdfText($this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']))
            ->getContent());

        $this->assertStringNotContainsString('digitally signed', $text);
        $this->assertStringContainsString('Date: ____', $text);
    }

    public function test_the_ssm_number_shows_on_its_own_until_the_registered_name_is_set(): void
    {
        config(['company.legal_name' => null, 'company.registration_no' => '200201006058']);
        $this->claim('CLM-A1', '2026-12-03');

        $text = $this->pdfText($this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']))
            ->getContent());

        $this->assertStringContainsString('SSM Reg. No. 200201006058', $text);
        $this->assertStringNotContainsString('(SSM Reg. No.', $text);
    }

    public function test_the_teacher_ic_falls_back_to_the_ic_on_their_account(): void
    {
        $this->teacher->user->forceFill(['ic_number' => '880202105555'])->save();

        $this->assertSame('880202-10-5555', app(TeacherClaimFormService::class)->teacherIc($this->teacher->fresh()));
    }

    public function test_a_month_without_approved_claims_goes_back_with_a_message(): void
    {
        $this->claim('CLM-PENDING', '2026-12-10', 'pending');

        $this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']))
            ->assertRedirect(route('admin.dashboard').'#teacher-claims')
            ->assertSessionHas('error');
    }

    public function test_the_teacher_and_month_are_validated(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => 999999, 'month' => 'December']))
            ->assertSessionHasErrors(['teacher_id', 'month']);
    }

    public function test_only_admins_can_download_a_claim_form(): void
    {
        $this->claim('CLM-A1', '2026-12-03');

        $this->actingAs($this->teacher->user)
            ->get(route('admin.teacher-claims.form', ['teacher_id' => $this->teacher->id, 'month' => '2026-12']))
            ->assertForbidden();
    }

    public function test_the_choices_list_each_teacher_and_month_with_approved_claims(): void
    {
        $this->claim('CLM-A1', '2026-12-03');
        $this->claim('CLM-A2', '2026-12-20');
        $this->claim('CLM-NOV', '2026-11-15');
        $this->claim('CLM-PENDING', '2026-10-01', 'pending');

        $forms = app(TeacherClaimFormService::class)->availableForms();

        $this->assertSame(['2026-12', '2026-11'], array_column($forms, 'month'));
        $this->assertSame(2, $forms[0]['count']);
        $this->assertEquals(60.0, $forms[0]['total']);
        $this->assertSame('December 2026', $forms[0]['label']);
    }

    public function test_amounts_are_written_in_words(): void
    {
        $this->assertSame('Ringgit Malaysia Zero Only', AmountInWords::ringgit(0));
        $this->assertSame('Ringgit Malaysia Thirty Only', AmountInWords::ringgit(30));
        $this->assertSame('Ringgit Malaysia Four Hundred Twenty Only', AmountInWords::ringgit(420));
        $this->assertSame('Ringgit Malaysia One Thousand Two Hundred Fifteen and Sen Fifty Only', AmountInWords::ringgit(1215.5));
        $this->assertSame('Ringgit Malaysia Two Million Five Thousand Eleven Only', AmountInWords::ringgit(2005011));
    }
}
