<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Support\MyKad;
use Illuminate\Console\Command;

/**
 * One-off (2026-11-30): fill in the full IC of students who registered before
 * full ICs were kept (encrypted). Those rows only have a one-way SHA-256 of
 * the 12 digits, but their date of birth (and gender) came from that same IC,
 * which fixes the first 6 digits (and whether the last digit is odd or even).
 * Only the 6 digits after the date are unknown, so every candidate is hashed
 * and compared: at most 1,000,000 hashes, about a second per student.
 *
 * An IC is saved only on an exact hash match. Parents are not covered: no
 * date of birth is stored for them, so they still need Verify IC.
 *
 *   php artisan ic:recover-students --dry-run   # report only
 *   php artisan ic:recover-students             # save the matches
 */
class RecoverStudentIcs extends Command
{
    protected $signature = 'ic:recover-students {--dry-run : Report only, save nothing} {--id=* : Only these student ids}';

    protected $description = 'Recover the full IC of older students from their IC hash and date of birth';

    public function handle(): int
    {
        @set_time_limit(0);
        $dry = (bool) $this->option('dry-run');
        $ids = array_map('intval', (array) $this->option('id'));

        $query = Student::query()
            ->whereNotNull('ic_number_hash')
            ->whereNull('ic_number')
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('id');

        $found = 0;
        $noDob = [];
        $noMatch = [];

        foreach ($query->lazyById(100) as $student) {
            if (! $student->date_of_birth) {
                $noDob[] = $student->id;

                continue;
            }

            $ic = self::search($student->date_of_birth->format('ymd'), (string) $student->ic_number_hash, $student->gender);
            if ($ic === null) {
                $noMatch[] = $student->id;

                continue;
            }

            $found++;
            $this->line("  #{$student->id}: found ".Student::maskedIc($ic).($dry ? ' (dry run, not saved)' : ''));
            if (! $dry) {
                $student->forceFill([
                    'ic_number' => MyKad::format($ic),
                    'ic_masked' => $student->ic_masked ?: Student::maskedIc($ic),
                ])->saveQuietly();
            }
        }

        $this->newLine();
        $this->info(($dry ? '[dry run] ' : '')."Recovered: {$found}");
        $this->line('No date of birth (use Verify IC): '.count($noDob).($noDob ? ' -> #'.implode(', #', $noDob) : ''));
        $this->line('No match (date of birth may not come from the IC; use Verify IC): '.count($noMatch).($noMatch ? ' -> #'.implode(', #', $noMatch) : ''));

        return self::SUCCESS;
    }

    /**
     * The 12-digit IC whose SHA-256 is $hash, given its first six digits.
     * Tries the last-digit parity that matches the stored gender first (odd =
     * male), then the rest, so a wrong gender only costs time.
     */
    public static function search(string $yymmdd, string $hash, ?string $gender): ?string
    {
        $hash = strtolower($hash);
        $g = strtolower((string) $gender);
        $parities = $g === 'male' ? [1, 0] : ($g === 'female' ? [0, 1] : [null]);

        foreach ($parities as $parity) {
            for ($n = 0; $n < 1000000; $n++) {
                if ($parity !== null && $n % 2 !== $parity) {
                    continue;
                }
                $candidate = $yymmdd.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
                if (hash('sha256', $candidate) === $hash) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
