<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Rules\RealEmailAddress;
use App\Support\GmailInbox;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Self-registration needs a real email: typo and throwaway domains are refused,
 * on the form. For now only teachers verify by emailed link, so a new student or
 * parent goes straight into the portal.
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

    public function test_the_live_check_refuses_a_typo_domain(): void
    {
        $this->postJson(route('register.check'), ['email' => 'aiman@gmial.com'])
            ->assertJson(['ok' => false, 'errors' => ['email' => 'Please check the email address. Did you mean aiman@gmail.com?']]);
    }

    public function test_a_gmail_address_that_does_not_exist_is_refused(): void
    {
        config(['auth.registration_email_dns' => true]);
        $this->mock(GmailInbox::class)->shouldReceive('isMissing')->andReturnUsing(fn (string $email) => $email === 'nobody@gmail.com');
        $message = 'This email address does not exist. Please enter your real email address.';

        $this->postJson(route('register.check'), ['email' => 'nobody@gmail.com'])
            ->assertJson(['ok' => false, 'errors' => ['email' => $message]]);
        $this->postJson(route('register.check'), ['email' => 'aiman@gmail.com'])->assertJson(['ok' => true]);

        $this->post(route('register.student.submit'), $this->studentPayload('nobody@gmail.com'))
            ->assertSessionHasErrors(['email' => $message]);
        $this->assertDatabaseMissing('users', ['email' => 'nobody@gmail.com']);
    }

    public function test_our_staff_domain_is_refused_for_students_and_parents(): void
    {
        // A clear "staff only" message, not "does not exist".
        $message = 'Email addresses ending in @olympianscholars.com are reserved for Olympian Scholars staff. Please use your own personal email address.';

        foreach (['nur@olympianscholars.com', 'NUR@OlympianScholars.com'] as $email) {
            $this->postJson(route('register.check'), ['email' => $email])
                ->assertJson(['ok' => false, 'errors' => ['email' => $message]]);
        }
        $this->postJson(route('register.check'), ['email' => 'nur@mail.olympianscholars.com'])
            ->assertJson(['ok' => false, 'errors' => ['email' => str_replace('@olympianscholars.com', '@mail.olympianscholars.com', $message)]]);

        $this->post(route('register.student.submit'), $this->studentPayload('nur@olympianscholars.com'))
            ->assertSessionHasErrors(['email' => $message]);
        $this->assertDatabaseMissing('users', ['email' => 'nur@olympianscholars.com']);

        // A look-alike domain is not ours.
        $this->postJson(route('register.check'), ['email' => 'nur@notolympianscholars.com'])->assertJson(['ok' => true]);
    }

    public function test_admin_can_still_add_staff_on_our_domain_but_not_students(): void
    {
        $this->assertTrue(Validator::make(['e' => 'cikgu@olympianscholars.com'], ['e' => [new RealEmailAddress(allowStaffDomain: true)]])->passes());
        $this->assertTrue(Validator::make(['e' => 'cikgu@olympianscholars.com'], ['e' => [new RealEmailAddress]])->fails());

        $request = new StoreUserRequest;

        $request->merge(['role' => 'teacher']);
        $this->assertTrue(Validator::make(['email' => 'new.cikgu@olympianscholars.com'], ['email' => $request->rules()['email']])->passes());

        $request->merge(['role' => 'student']);
        $this->assertTrue(Validator::make(['email' => 'new.pelajar@olympianscholars.com'], ['email' => $request->rules()['email']])->fails());
    }

    public function test_a_new_student_enters_the_portal_without_a_verification_link(): void
    {
        Notification::fake();

        $this->post(route('register.student.submit'), $this->studentPayload('aiman.verify@gmail.com'))->assertSessionHasNoErrors();

        $user = User::where('email', 'aiman.verify@gmail.com')->firstOrFail();
        Notification::assertNotSentTo($user, VerifyEmail::class);
        $this->actingAs($user)->get(route('student.dashboard'))->assertOk();

        $student = Student::where('user_id', $user->id)->firstOrFail();
        $this->actingAs($user)->get(route('register.student.success', ['id' => $student->id]))->assertOk()
            ->assertDontSee('Verify your email');
    }

    public function test_accounts_not_made_by_self_registration_are_verified(): void
    {
        $byAdmin = User::create(['name' => 'Cikgu Admin Made', 'email' => 'cikgu@olympianscholars.my', 'password' => 'x']);
        $this->assertNotNull($byAdmin->email_verified_at);

        $unverified = User::factory()->unverified()->create();
        $this->assertNull($unverified->email_verified_at);
    }

    public function test_a_teacher_application_needs_a_real_outside_email(): void
    {
        Storage::fake('public');
        $payload = fn (string $email) => [
            'full_name' => 'Cikgu Sarah', 'email' => $email, 'phone' => '+60 12-345 6789',
            'ic_number' => '900101-14-5678', 'qualification' => 'B.Sc', 'experience_years' => 4,
            'preferred_subjects' => 'Mathematics', 'teaching_level' => ['Upper Secondary (Form 4–5)'],
            'resume' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ];

        foreach (['sarah@olympianscholars.com', 'sarah@mailinator.com', 'sarah@gmial.com'] as $email) {
            $this->post(route('register.teacher.submit'), $payload($email))->assertSessionHasErrors('email');
            $this->assertDatabaseMissing('teacher_applications', ['email' => $email]);
        }

        $this->post(route('register.teacher.submit'), $payload('sarah@example.test'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('teacher_applications', ['email' => 'sarah@example.test']);
    }

    public function test_students_and_parents_cannot_switch_to_a_fake_or_staff_email_later(): void
    {
        $parent = User::factory()->create(['role' => 'parent', 'email' => 'siti@example.test']);
        $studentUser = User::factory()->create(['role' => 'student', 'email' => 'aina@example.test']);
        Student::factory()->create(['user_id' => $studentUser->id, 'parent_user_id' => $parent->id]);

        foreach (['siti@olympianscholars.com', 'siti@mailinator.com'] as $email) {
            $this->actingAs($parent)->patch(route('parent.profile.update'), ['name' => 'Siti', 'email' => $email])
                ->assertSessionHasErrors('email');
        }
        foreach (['aina@olympianscholars.com', 'aina@gmial.com'] as $email) {
            $this->actingAs($studentUser)->patch(route('student.profile.update'), ['name' => 'Aina', 'email' => $email])
                ->assertSessionHasErrors('email');
        }
        $this->assertSame('siti@example.test', $parent->fresh()->email);
        $this->assertSame('aina@example.test', $studentUser->fresh()->email);

        // A real new address is fine.
        $this->actingAs($parent)->patch(route('parent.profile.update'), ['name' => 'Siti', 'email' => 'siti.new@example.test'])
            ->assertSessionHasNoErrors();
        $this->assertSame('siti.new@example.test', $parent->fresh()->email);
    }

    public function test_an_old_address_does_not_block_saving_the_rest_of_the_profile(): void
    {
        // Made before the check existed: saving the name keeps working.
        $parent = User::factory()->create(['role' => 'parent', 'email' => 'legacy@olympianscholars.com']);

        $this->actingAs($parent)->patch(route('parent.profile.update'), ['name' => 'Siti Baru', 'email' => 'legacy@olympianscholars.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('SITI BARU', $parent->fresh()->name);
    }

    public function test_when_changed_only_checks_a_different_address(): void
    {
        $this->assertSame([], RealEmailAddress::whenChanged('a@x.test', ' A@X.test '));
        $this->assertSame([], RealEmailAddress::whenChanged('a@x.test', ''));
        $this->assertCount(1, RealEmailAddress::whenChanged('a@x.test', 'b@x.test'));
    }

    public function test_teachers_and_admins_are_never_blocked(): void
    {
        $teacher = User::factory()->unverified()->create(['role' => 'teacher']);
        Teacher::factory()->create(['user_id' => $teacher->id]);

        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk();
    }
}
