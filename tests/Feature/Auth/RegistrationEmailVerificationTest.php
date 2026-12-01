<?php

namespace Tests\Feature\Auth;

use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Rules\RealEmailAddress;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Self-registration needs a real email: typo and throwaway domains are refused,
 * and the student / parent portal stays locked until the emailed link is clicked.
 * Accounts made any other way (admin, parent-created child, imports) are verified.
 */
class RegistrationEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function studentPayload(string $email): array
    {
        Subject::firstOrCreate(['name' => 'Mathematics'], [
            'education_type' => 'secondary', 'form_year' => 'Form 5', 'category' => 'Core', 'monthly_fee' => 80, 'is_active' => true,
        ]);

        return [
            'name' => 'Aiman Verify', 'ic_number' => '080512-14-5566', 'email' => $email,
            'phone' => '+60 12-888 9999', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'nationality' => 'Malaysian', 'state' => 'Selangor', 'programme' => 'secondary', 'level' => 'Form 5',
            'school_name' => 'SMK Taman Melawati', 'subjects' => ['Mathematics'],
        ];
    }

    public function test_a_typo_domain_is_refused_with_a_suggestion(): void
    {
        $this->post(route('register.student.submit'), $this->studentPayload('aiman@gmial.com'))
            ->assertSessionHasErrors(['email' => 'Please check the email address. Did you mean aiman@gmail.com?']);

        $this->assertDatabaseMissing('users', ['email' => 'aiman@gmial.com']);
    }

    public function test_a_throwaway_inbox_is_refused(): void
    {
        $this->post(route('register.student.submit'), $this->studentPayload('aiman@mailinator.com'))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'aiman@mailinator.com']);
    }

    public function test_the_dns_check_can_be_switched_off_for_tests(): void
    {
        // The DNS lookup is off in tests (no network); this checks the switch is honoured.
        config(['auth.registration_email_dns' => false]);
        $this->assertTrue(Validator::make(['e' => 'someone@no-such-domain-olympia.invalid'], ['e' => [new RealEmailAddress]])->passes());
    }

    public function test_a_new_student_gets_a_verification_link_and_the_portal_waits_for_it(): void
    {
        Notification::fake();

        $this->post(route('register.student.submit'), $this->studentPayload('aiman.verify@gmail.com'))->assertSessionHasNoErrors();

        $user = User::where('email', 'aiman.verify@gmail.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);

        // Locked until verified
        $this->actingAs($user)->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get(route('verification.notice'))->assertOk()
            ->assertSee('Verify your email address')->assertSee('aiman.verify@gmail.com');

        // Clicking the link opens the portal
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($link)->assertRedirect();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->actingAs($user->fresh())->get(route('student.dashboard'))->assertOk();
    }

    public function test_the_welcome_page_tells_them_to_verify_first(): void
    {
        Notification::fake();
        $this->post(route('register.student.submit'), $this->studentPayload('aiman.verify@gmail.com'));
        $user = User::where('email', 'aiman.verify@gmail.com')->firstOrFail();
        $student = Student::where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)->get(route('register.student.success', ['id' => $student->id]))->assertOk()
            ->assertSee('Verify your email')
            ->assertSee('We sent a verification link to aiman.verify@gmail.com');
    }

    public function test_accounts_not_made_by_self_registration_are_verified(): void
    {
        $byAdmin = User::create(['name' => 'Cikgu Admin Made', 'email' => 'cikgu@olympianscholars.my', 'password' => 'x']);
        $this->assertNotNull($byAdmin->email_verified_at);

        $unverified = User::factory()->unverified()->create();
        $this->assertNull($unverified->email_verified_at);
    }

    public function test_teachers_and_admins_are_never_blocked(): void
    {
        $teacher = User::factory()->unverified()->create(['role' => 'teacher']);
        Teacher::factory()->create(['user_id' => $teacher->id]);

        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk();
    }
}
