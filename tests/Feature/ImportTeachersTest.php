<?php

namespace Tests\Feature;

use App\Mail\WelcomeMail;
use App\Models\Teacher;
use App\Models\User;
use App\Support\RefNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ImportTeachersTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tch').'.csv';
        file_put_contents($path, "\xEF\xBB\xBFcode,name,email,phone,subjects,levels\n".$body);

        return $path;
    }

    private const TWO = "OS-T001,Nur Ain Fatiha,N.AinFatiha05@gmail.com,017-8024373,Bahasa Melayu,Primary (Year 4–6)\n"
        ."OS-T008,Vishaalinni Rajakumar,vishaal@gmail.com,Belum diperoleh,\"English, Science*\",Secondary (Form 1–5)\n";

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('teachers:import', ['file' => $this->csv(self::TWO), '--dry-run' => true])
            ->expectsOutputToContain('Added: 2')->assertSuccessful();

        $this->assertSame(0, Teacher::count());
    }

    public function test_adds_teachers_with_their_codes_and_sends_no_email(): void
    {
        Mail::fake();
        $this->artisan('teachers:import', ['file' => $this->csv(self::TWO)])->assertSuccessful();

        $ain = User::where('email', 'n.ainfatiha05@gmail.com')->firstOrFail();
        $this->assertSame('teacher', $ain->role);
        $this->assertTrue($ain->must_change_password);
        $this->assertSame('OS-T001', $ain->teacherProfile->code);
        $this->assertSame('017-8024373', $ain->phone);

        $vish = User::where('email', 'vishaal@gmail.com')->firstOrFail();
        $this->assertSame('OS-T008', $vish->teacherProfile->code);
        $this->assertNull($vish->phone);
        $this->assertSame('English, Science', $vish->teacherProfile->specialization);
        $this->assertSame('Secondary (Form 1–5)', $vish->teacherProfile->teaching_levels);

        // The next teacher added in Scholars carries on after the highest code.
        $this->assertSame(9, RefNumber::peek('teachers'));
        Mail::assertNothingSent();
    }

    public function test_running_again_adds_nothing_twice_and_send_welcome_emails_only_new_sign_ins(): void
    {
        Mail::fake();
        $file = $this->csv(self::TWO);
        $this->artisan('teachers:import', ['file' => $file])->assertSuccessful();
        User::where('email', 'vishaal@gmail.com')->update(['must_change_password' => false]);

        $this->artisan('teachers:import', ['file' => $file, '--send-welcome' => true])
            ->expectsOutputToContain('Added: 0')->assertSuccessful();

        $this->assertSame(2, Teacher::count());
        Mail::assertSent(WelcomeMail::class, 1);
        Mail::assertSent(WelcomeMail::class, fn ($m) => $m->hasTo('n.ainfatiha05@gmail.com'));
    }

    public function test_a_code_or_email_used_by_someone_else_stops_the_whole_import(): void
    {
        $other = User::factory()->create(['role' => 'teacher', 'name' => 'Someone Else']);
        (new Teacher(['user_id' => $other->id, 'qualification' => '']))->forceFill(['ref_no' => 8])->save();
        User::factory()->create(['role' => 'student', 'email' => 'taken@gmail.com']);

        $this->artisan('teachers:import', ['file' => $this->csv(self::TWO."OS-T009,Third,taken@gmail.com,,Science,\n")])
            ->expectsOutputToContain('OS-T008 already belongs to SOMEONE ELSE')
            ->expectsOutputToContain('already a student account')
            ->assertFailed();

        $this->assertSame(1, Teacher::count());
        $this->assertFalse(User::where('email', 'n.ainfatiha05@gmail.com')->exists());
    }

    public function test_renumber_others_moves_teachers_not_in_the_csv_and_listed_teachers_can_swap_codes(): void
    {
        $make = function (string $name, string $email, int $ref) {
            $u = User::factory()->create(['role' => 'teacher', 'name' => $name, 'email' => $email]);
            (new Teacher(['user_id' => $u->id, 'qualification' => '']))->forceFill(['ref_no' => $ref])->save();

            return $u;
        };
        $demo = $make('Demo Teacher', 'demo@example.test', 1);
        $ain = $make('Nur Ain Fatiha', 'n.ainfatiha05@gmail.com', 8);
        $vish = $make('Vishaalinni Rajakumar', 'vishaal@gmail.com', 2);
        RefNumber::claim('teachers', 8);

        $csv = $this->csv("OS-T002,Nur Ain Fatiha,n.ainfatiha05@gmail.com,,BM,\nOS-T008,Vishaalinni Rajakumar,vishaal@gmail.com,,English,\nOS-T001,New One,new@gmail.com,,Science,\n");
        $this->artisan('teachers:import', ['file' => $csv])->expectsOutputToContain('--renumber-others')->assertFailed();

        $this->artisan('teachers:import', ['file' => $csv, '--renumber-others' => true])
            ->expectsOutputToContain('move OS-T001 -> OS-T009')->assertSuccessful();

        $this->assertSame('OS-T009', $demo->teacherProfile()->first()->code);
        $this->assertSame('OS-T002', $ain->teacherProfile()->first()->code);
        $this->assertSame('OS-T008', $vish->teacherProfile()->first()->code);
        $this->assertSame('OS-T001', User::where('email', 'new@gmail.com')->first()->teacherProfile->code);
        $this->assertSame(10, RefNumber::peek('teachers'));
    }
}
