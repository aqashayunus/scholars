<?php

namespace Tests\Feature;

use App\Console\Commands\RecoverStudentIcs;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecoverStudentIcsTest extends TestCase
{
    use RefreshDatabase;

    /** An older student: only the hash, plus the DOB and gender that came from the IC. */
    private function olderStudent(string $ic, ?string $dob, ?string $gender): Student
    {
        return Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
            'ic_number_hash' => Student::hashIc($ic),
            'ic_masked' => null,
            'date_of_birth' => $dob,
            'gender' => $gender,
        ]);
    }

    public function test_search_finds_the_ic_from_date_and_hash(): void
    {
        $this->assertSame('080512101234', RecoverStudentIcs::search('080512', Student::hashIc('080512-10-1234'), 'Female'));
        // a wrong gender still finds it, it just checks the other half too
        $this->assertSame('080512101233', RecoverStudentIcs::search('080512', Student::hashIc('080512-10-1233'), 'Female'));
    }

    public function test_command_saves_matches_and_reports_the_rest(): void
    {
        $ok = $this->olderStudent('080512-10-1234', '2008-05-12', 'Female');
        $noDob = $this->olderStudent('090101-10-9877', null, null);
        $wrongDob = $this->olderStudent('100303-14-2222', '2010-03-04', 'Female');

        $this->artisan('ic:recover-students', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($ok->fresh()->getRawOriginal('ic_number'), 'dry run saves nothing');

        $this->artisan('ic:recover-students')
            ->expectsOutputToContain('Recovered: 1')
            ->expectsOutputToContain('#'.$noDob->id)
            ->expectsOutputToContain('#'.$wrongDob->id)
            ->assertSuccessful();

        $this->assertSame('080512-10-1234', $ok->fresh()->ic_number);
        $this->assertSame('******-**-1234', $ok->fresh()->ic_masked);
        $this->assertNull($noDob->fresh()->getRawOriginal('ic_number'));
        $this->assertNull($wrongDob->fresh()->getRawOriginal('ic_number'));
    }
}
