<?php

namespace App\Console\Commands;

use App\Mail\WelcomeMail;
use App\Models\Teacher;
use App\Models\User;
use App\Support\RefNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Add teachers from a CSV, keeping the teacher codes the office already uses
 * (OS-T001, OS-T008, ...). Admin > Add User needs an IC number, which the
 * office list does not have, so the teachers are added from the server.
 *
 * CSV header: code,name,email,phone,subjects,levels
 * Each email is the Gmail the teacher signs in to Scholars with; the Google
 * Calendar sync matches a class's guest to its teacher through it. A phone
 * of "Belum diperoleh" or "-" is left empty.
 *
 * Nothing is saved when any row has a problem (an email that is already a
 * student, parent or admin account, or a code held by a teacher who is not in
 * the CSV). With --renumber-others, a teacher who is not in the CSV but holds
 * one of its codes is moved to the next code after the highest one in it. An email that is already a teacher is not added twice:
 * a missing code, phone or subjects is filled in and the rest is left alone.
 *
 * New accounts get a random password they must change on first sign-in.
 * No email goes out unless --send-welcome is given; running it again later
 * with --send-welcome gives every listed teacher who has not signed in yet a
 * new temporary password and the welcome email with it.
 *
 *   php artisan teachers:import teachers.csv --dry-run [--renumber-others]
 *   php artisan teachers:import teachers.csv
 *   php artisan teachers:import teachers.csv --send-welcome
 */
class ImportTeachers extends Command
{
    protected $signature = 'teachers:import {file : CSV with code,name,email,phone,subjects,levels}
        {--dry-run : Report only, save nothing}
        {--send-welcome : Email each teacher who has not signed in yet a temporary password}
        {--renumber-others : Move teachers who are not in the CSV off the codes it uses}';

    protected $description = 'Add teachers from a CSV, keeping their OS-T codes';

    private const NO_PHONE = ['', '-', 'belum diperoleh', 'tiada', 'n/a', 'na'];

    public function handle(): int
    {
        $rows = $this->readCsv((string) $this->argument('file'));
        if ($rows === null) {
            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $plan = [];
        $problems = [];
        $seenCodes = [];
        $seenEmails = [];
        $holders = [];

        foreach ($rows as $line => $r) {
            $where = "Line {$line} ({$r['name']})";
            $refNo = self::refNo($r['code']);
            $email = strtolower(trim($r['email']));

            if ($r['name'] === '') {
                $problems[] = "{$where}: no name.";
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $problems[] = "{$where}: \"{$r['email']}\" is not an email address.";
            }
            if ($r['code'] !== '' && $refNo === null) {
                $problems[] = "{$where}: \"{$r['code']}\" is not a teacher code like OS-T001.";
            }
            if ($refNo !== null && isset($seenCodes[$refNo])) {
                $problems[] = "{$where}: code ".Teacher::codeFor($refNo)." is also on line {$seenCodes[$refNo]}.";
            }
            if (isset($seenEmails[$email])) {
                $problems[] = "{$where}: email {$email} is also on line {$seenEmails[$email]}.";
            }
            $seenCodes[$refNo ?? 'none-'.$line] = $line;
            $seenEmails[$email] = $line;

            $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
            $teacher = $user ? Teacher::where('user_id', $user->id)->first() : null;

            if ($user && $user->role !== 'teacher') {
                $problems[] = "{$where}: {$email} is already a {$user->role} account.";
            }

            if ($refNo !== null) {
                $holder = Teacher::where('ref_no', $refNo)->with('user')->first();
                if ($holder && (! $teacher || $holder->id !== $teacher->id)) {
                    $holders[$holder->id] = [$holder, $where];
                }
            }

            $plan[] = ['line' => $line, 'row' => $r, 'email' => $email, 'refNo' => $refNo, 'user' => $user, 'teacher' => $teacher];
        }

        // A code in the CSV held by a teacher who is also in the CSV is a swap, handled below.
        // One held by a teacher who is not in the CSV needs --renumber-others.
        $listed = array_filter(array_map(fn ($p) => $p['teacher']?->id, $plan));
        $toMove = [];
        foreach ($holders as $id => [$holder, $where]) {
            if (in_array($id, $listed, true)) {
                continue;
            }
            if ($this->option('renumber-others')) {
                $toMove[$id] = $holder;
            } else {
                $problems[] = "{$where}: code {$holder->code} already belongs to ".($holder->user->name ?? "teacher #{$id}").', who is not in the CSV (add --renumber-others to give them a new code).';
            }
        }

        if ($problems !== []) {
            $this->error('Nothing was saved. Fix these first:');
            foreach ($problems as $p) {
                $this->line("  - {$p}");
            }

            return self::FAILURE;
        }

        $added = $updated = $unchanged = 0;
        $welcome = [];

        DB::transaction(function () use ($plan, $dry, $toMove, &$added, &$updated, &$unchanged, &$welcome) {
            $csvCodes = array_filter(array_column($plan, 'refNo'));
            $maxCode = $csvCodes === [] ? 0 : max($csvCodes);

            // Free every code that changes hands first, so the unique index never sees two at once.
            $changing = array_keys($toMove);
            foreach ($plan as $p) {
                if ($p['teacher'] && $p['refNo'] !== null && (int) $p['teacher']->ref_no !== $p['refNo']) {
                    $changing[] = $p['teacher']->id;
                }
            }
            if (! $dry) {
                RefNumber::claim('teachers', $maxCode);
                DB::table('teachers')->whereIn('id', $changing)->update(['ref_no' => null]);
            }

            $nextFree = max(RefNumber::peek('teachers'), $maxCode + 1);
            foreach ($toMove as $holder) {
                $new = $dry ? $nextFree++ : RefNumber::next('teachers');
                $this->line("  > move {$holder->code} -> ".Teacher::codeFor($new).'  '.($holder->user->name ?? "teacher #{$holder->id}").' (not in the CSV)');
                if (! $dry) {
                    DB::table('teachers')->where('id', $holder->id)->update(['ref_no' => $new]);
                }
            }

            foreach ($plan as $p) {
                $r = $p['row'];
                $phone = self::phone($r['phone']);
                $specialization = self::clean($r['subjects']);
                $levels = strtolower(trim($r['levels'])) === 'to be confirmed' ? null : self::clean($r['levels']);

                if (! $p['user']) {
                    $added++;
                    $code = $p['refNo'] !== null ? Teacher::codeFor($p['refNo']) : 'next free code';
                    $this->line("  + add  {$code}  {$r['name']} <{$p['email']}>");
                    if ($dry) {
                        continue;
                    }

                    $password = Str::password(14);
                    $user = new User(['name' => $r['name'], 'email' => $p['email'], 'phone' => $phone, 'password' => Hash::make($password)]);
                    $user->role = 'teacher';
                    $user->must_change_password = true;
                    $user->save();

                    $teacher = new Teacher(['user_id' => $user->id, 'qualification' => '', 'specialization' => $specialization, 'teaching_levels' => $levels, 'rating' => 5.0, 'experience_years' => 0]);
                    $teacher->forceFill(['ref_no' => $p['refNo'], 'wallet_balance' => 0, 'total_gigs_completed' => 0]);
                    $teacher->save();
                    if ($p['refNo'] !== null) {
                        RefNumber::claim('teachers', $p['refNo']);
                    }

                    $welcome[] = [$user, $password];

                    continue;
                }

                /** @var User $user */
                $user = $p['user'];
                $teacher = $p['teacher'];
                $changes = [];
                $needsPhone = $phone !== null && blank($user->getAttribute('phone'));
                if (! $teacher) {
                    $changes[] = 'teacher profile';
                } else {
                    if ($p['refNo'] !== null && (int) $teacher->ref_no !== $p['refNo']) {
                        $changes[] = 'code '.($teacher->ref_no ? $teacher->code : '(none)').' -> '.Teacher::codeFor($p['refNo']);
                    }
                    if (blank($teacher->specialization) || $teacher->specialization === 'General Academic') {
                        $changes[] = 'subjects';
                    }
                }
                if ($needsPhone) {
                    $changes[] = 'phone';
                }

                if ($changes === []) {
                    $unchanged++;
                    $this->line("  = same {$teacher->code}  {$user->name} <{$user->email}>");
                } else {
                    $updated++;
                    $this->line('  ~ fill '.($teacher->code ?? Teacher::codeFor((int) $p['refNo']))."  {$user->name}: ".implode(', ', $changes));
                }

                if (! $dry && $changes !== []) {
                    if ($needsPhone) {
                        $user->phone = $phone;
                        $user->save();
                    }
                    $teacher ??= new Teacher(['user_id' => $user->id, 'qualification' => '', 'rating' => 5.0, 'experience_years' => 0]);
                    if (blank($teacher->specialization) || $teacher->specialization === 'General Academic') {
                        $teacher->specialization = $specialization;
                        $teacher->teaching_levels ??= $levels;
                    }
                    if ($p['refNo'] !== null) {
                        $teacher->forceFill(['ref_no' => $p['refNo']]);
                    }
                    $teacher->save();
                    if ($p['refNo'] !== null) {
                        RefNumber::claim('teachers', $p['refNo']);
                    }
                }

                // Re-sending the welcome email: only to someone who never set their own password.
                if (! $dry && $this->option('send-welcome') && $user->must_change_password) {
                    $password = Str::password(14);
                    $user->password = Hash::make($password);
                    $user->save();
                    $welcome[] = [$user, $password];
                }
            }
        });

        $this->newLine();
        $this->info(($dry ? '[dry run, nothing saved] ' : '')."Added: {$added}  Filled in: {$updated}  Already complete: {$unchanged}".($toMove ? '  Moved to a new code: '.count($toMove) : ''));

        if ($dry) {
            return self::SUCCESS;
        }

        if (! $this->option('send-welcome')) {
            $this->line('No emails were sent. When the teachers should sign in, run this again with --send-welcome.');

            return self::SUCCESS;
        }

        $sent = 0;
        foreach ($welcome as [$user, $password]) {
            try {
                Mail::to($user->email)->send(new WelcomeMail($user, $password));
                $sent++;
            } catch (\Throwable $e) {
                $this->warn("  Welcome email to {$user->email} failed: ".$e->getMessage());
                report($e);
            }
        }
        $this->info("Welcome emails sent: {$sent}");

        return self::SUCCESS;
    }

    /** @return array<int, array{code: string, name: string, email: string, phone: string, subjects: string, levels: string}>|null */
    private function readCsv(string $file): ?array
    {
        if (! is_file($file) || ($h = fopen($file, 'r')) === false) {
            $this->error("Cannot read {$file}.");

            return null;
        }

        $header = fgetcsv($h, null, ',', '"', '');
        $header = array_map(fn ($c) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c))), $header ?: []);
        foreach (['code', 'name', 'email'] as $need) {
            if (! in_array($need, $header, true)) {
                fclose($h);
                $this->error("The CSV needs a header row with: code,name,email,phone,subjects,levels (missing \"{$need}\").");

                return null;
            }
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($h, null, ',', '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue;
            }
            $get = fn (string $col) => trim((string) ($cells[array_search($col, $header, true)] ?? ''));
            $rows[$line] = [
                'code' => in_array('code', $header, true) ? $get('code') : '',
                'name' => preg_replace('/\s+/', ' ', $get('name')),
                'email' => $get('email'),
                'phone' => in_array('phone', $header, true) ? $get('phone') : '',
                'subjects' => in_array('subjects', $header, true) ? $get('subjects') : '',
                'levels' => in_array('levels', $header, true) ? $get('levels') : '',
            ];
        }
        fclose($h);

        return $rows;
    }

    private static function refNo(string $code): ?int
    {
        return preg_match('/^(?:OS-?T)?\s*0*(\d{1,5})$/i', trim($code), $m) === 1 && (int) $m[1] > 0 ? (int) $m[1] : null;
    }

    private static function phone(string $phone): ?string
    {
        return in_array(strtolower(trim($phone)), self::NO_PHONE, true) ? null : trim($phone);
    }

    /** Office notes like "Science*" lose the asterisk. */
    private static function clean(string $text): ?string
    {
        $text = trim(str_replace('*', '', $text));

        return $text === '' ? null : Str::limit($text, 250, '');
    }
}
