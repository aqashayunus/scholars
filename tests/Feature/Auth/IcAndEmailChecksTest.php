<?php

namespace Tests\Feature\Auth;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\User;
use App\Support\MyKad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 2026-11-30 (Sisi): registration rejects impossible or already-used ICs
 * (across students and users), checks the email before the last step, and
 * admin sees the full IC (kept encrypted) in the user details.
 */
class IcAndEmailChecksTest extends TestCase
{
    use RefreshDatabase;

    private function studentPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aina Scholar', 'ic_number' => '090101-10-9876', 'email' => 'aina@example.test',
            'phone' => '+60 12-345 6789', 'nationality' => 'Malaysian', 'state' => 'Selangor',
            'programme' => 'secondary', 'level' => 'Form 4',
            'password' => 'StrongPass123!', 'password_confirmation' => 'StrongPass123!',
        ], $overrides);
    }

    private function parentPayload(array $overrides = []): array
    {
        return array_merge([
            'nationality_type' => 'local', 'parent_name' => 'Puan Rohana', 'parent_ic_number' => '800101-14-1234',
            'relationship' => 'Mother', 'address_line_1' => '1 Jalan Ujian', 'postcode' => '43300',
            'city' => 'Seri Kembangan', 'state' => 'Selangor', 'email' => 'rohana@example.test',
            'phone' => '+60123456788', 'password' => 'ValidPass123!', 'password_confirmation' => 'ValidPass123!',
            'child_has_account' => 'no', 'child_name' => 'Adam Rohana', 'child_ic_number' => '100202-14-5671',
            'programme' => 'secondary', 'level' => 'Form 3',
        ], $overrides);
    }

    public function test_mykad_date_rules(): void
    {
        $this->assertTrue(MyKad::isValid('900101-14-5678'));
        $this->assertTrue(MyKad::isValid('000229-14-5678'), '29 Feb 2000 is a real date');
        $this->assertFalse(MyKad::isValid('991399-14-5678'), 'month 13');
        $this->assertFalse(MyKad::isValid('990230-14-5678'), '30 Feb');
        $this->assertFalse(MyKad::isValid('12345'));
        $this->assertSame('900101-14-5678', MyKad::format('900101145678'));
    }

    public function test_student_registration_rejects_an_impossible_ic(): void
    {
        $this->from(route('register.student'))
            ->post(route('register.student.submit'), $this->studentPayload(['ic_number' => '091399-10-9876']))
            ->assertSessionHasErrors('ic_number');
        $this->assertDatabaseMissing('users', ['email' => 'aina@example.test']);
    }

    public function test_student_registration_rejects_an_ic_already_used_by_a_parent(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $parent->setIcNumber('090101-10-9876');
        $parent->save();

        $this->from(route('register.student'))
            ->post(route('register.student.submit'), $this->studentPayload())
            ->assertSessionHasErrors(['ic_number' => 'This IC number is already registered. Please log in, or contact us if this is a mistake.']);
    }

    public function test_full_ic_is_stored_encrypted_and_shown_to_admin(): void
    {
        $this->post(route('register.student.submit'), $this->studentPayload())
            ->assertSessionHasNoErrors();

        $student = Student::whereHas('user', fn ($q) => $q->where('email', 'aina@example.test'))->sole();
        $raw = DB::table('students')->where('id', $student->id)->value('ic_number');
        $this->assertNotEmpty($raw);
        $this->assertStringNotContainsString('090101', (string) $raw, 'stored encrypted, not as plain text');
        $this->assertSame('090101-10-9876', $student->ic_number);
        $this->assertArrayNotHasKey('ic_number', $student->toArray(), 'never serialised into page JSON by accident');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('090101-10-9876');
    }

    public function test_parent_registration_keeps_both_full_ics(): void
    {
        $this->post(route('register.parent.submit'), $this->parentPayload())->assertSessionHasNoErrors();

        $parent = User::where('email', 'rohana@example.test')->sole();
        $this->assertSame('800101-14-1234', $parent->ic_number);
        $this->assertSame('100202-14-5671', Student::where('parent_user_id', $parent->id)->sole()->ic_number);
    }

    public function test_parent_registration_rejects_a_child_ic_already_used(): void
    {
        $existing = Student::factory()->create(['user_id' => User::factory()->create(['role' => 'student'])->id]);
        $existing->setIcNumber('100202-14-5671');
        $existing->save();

        $this->from(route('register.parent'))
            ->post(route('register.parent.submit'), $this->parentPayload())
            ->assertSessionHasErrors('child_ic_number');
        $this->assertDatabaseMissing('users', ['email' => 'rohana@example.test']);
    }

    public function test_live_check_reports_used_email_and_ic_and_bad_dates(): void
    {
        $user = User::factory()->create(['email' => 'taken@example.test', 'role' => 'parent']);
        $user->setIcNumber('800101-14-1234');
        $user->save();

        $this->postJson(route('register.check'), ['email' => 'taken@example.test', 'ic' => '800101-14-1234'])
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonStructure(['errors' => ['email', 'ic']]);

        $this->postJson(route('register.check'), ['ic' => '801301-14-1234'])
            ->assertJsonPath('errors.ic', 'This IC number is not valid: the first 6 digits must be a real date of birth (YYMMDD).');

        $this->postJson(route('register.check'), ['email' => 'free@example.test', 'ic' => '900101-14-5678'])
            ->assertJson(['ok' => true, 'errors' => []]);
    }

    private function teacherPayload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Cikgu Sarah', 'email' => 'sarah@example.test', 'phone' => '+60 12-345 6789',
            'ic_number' => '900101-14-5678', 'qualification' => 'B.Sc', 'experience_years' => 4,
            'preferred_subjects' => 'Mathematics', 'teaching_level' => ['Upper Secondary (Form 4–5)'],
            'resume' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ], $overrides);
    }

    public function test_teacher_application_rejects_a_used_ic_or_passport(): void
    {
        Storage::fake('public');
        TeacherApplication::create(['full_name' => 'First', 'email' => 'first@example.test', 'phone' => '0123456789',
            'ic_number' => 'A1234 5678', 'qualification' => 'B.Ed', 'experience_years' => 1, 'preferred_subjects' => 'Science', 'status' => 'pending']);

        $this->from(route('register.teacher'))
            ->post(route('register.teacher.submit'), $this->teacherPayload(['ic_number' => 'a1234-5678']))
            ->assertSessionHasErrors('ic_number');

        $student = Student::factory()->create(['user_id' => User::factory()->create(['role' => 'student'])->id]);
        $student->setIcNumber('900101-14-5678');
        $student->save();
        $this->from(route('register.teacher'))
            ->post(route('register.teacher.submit'), $this->teacherPayload())
            ->assertSessionHasErrors('ic_number');

        $this->from(route('register.teacher'))
            ->post(route('register.teacher.submit'), $this->teacherPayload(['ic_number' => '901301-14-5678']))
            ->assertSessionHasErrors('ic_number');

        $this->assertDatabaseMissing('teacher_applications', ['email' => 'sarah@example.test']);
    }

    public function test_teacher_application_rejects_an_email_that_already_has_an_account(): void
    {
        Storage::fake('public');
        User::factory()->create(['email' => 'sarah@example.test', 'role' => 'parent']);

        $this->from(route('register.teacher'))
            ->post(route('register.teacher.submit'), $this->teacherPayload())
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('teacher_applications', ['email' => 'sarah@example.test']);
    }

    public function test_teacher_details_show_the_ic(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacherUser = User::factory()->create(['role' => 'teacher', 'email' => 'cikgu@example.test']);
        Teacher::factory()->create(['user_id' => $teacherUser->id, 'application_status' => 'active']);
        TeacherApplication::create(['full_name' => 'Cikgu', 'email' => 'cikgu@example.test', 'phone' => '0123456789', 'user_id' => $teacherUser->id,
            'ic_number' => '850505-10-5555', 'qualification' => 'B.Ed', 'experience_years' => 1, 'preferred_subjects' => 'Science', 'status' => 'approved']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('id="modalTeacherDetailIc"', false)
            ->assertSee('850505-10-5555');
    }

    public function test_admin_created_users_keep_the_ic_and_used_ics_are_refused(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Pak Ali', 'email' => 'ali@example.test', 'role' => 'parent', 'ic_number' => '750303-08-1111',
        ])->assertSessionHasNoErrors();
        $this->assertSame('750303-08-1111', User::where('email', 'ali@example.test')->sole()->ic_number);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Someone Else', 'email' => 'else@example.test', 'role' => 'student', 'ic_number' => '750303081111',
        ])->assertSessionHasErrors('ic_number');
    }

    public function test_verify_ic_saves_the_full_ic_for_older_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
            'ic_number_hash' => Student::hashIc('080512-10-1234'), // registered before full ICs were kept
        ]);
        $this->assertSame('On file (use Verify IC to show it)', MyKad::forAdmin($student));

        $this->actingAs($admin)->postJson(route('admin.students.verify-ic', $student->id), ['ic' => '080512101234', 'who' => 'student'])
            ->assertOk()->assertJson(['match' => true, 'ic' => '080512-10-1234']);

        $this->assertSame('080512-10-1234', MyKad::forAdmin($student->fresh()));
    }
}
