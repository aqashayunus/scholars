<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Models\User;
use App\Rules\RealEmailAddress;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Lists students and parents whose email fails today's registration check
 * (6 Dec 2026): bad format, typo or throwaway domain, our own staff domain,
 * a domain with no mail server, or a Gmail address that does not exist.
 * They never get reminders, so the admin can contact them (phone, or the
 * parent's email) and fix the address. Reads only; changes nothing.
 *
 *   php artisan emails:check
 *   php artisan emails:check --role=student
 */
class CheckUserEmails extends Command
{
    protected $signature = 'emails:check {--role=* : Roles to check (default: student and parent)}';

    protected $description = 'List students and parents whose email address cannot receive our emails';

    public function handle(): int
    {
        @set_time_limit(0);
        $roles = (array) $this->option('role') ?: ['student', 'parent'];

        $rows = [];
        $checked = 0;

        // Student's user id => their parent's email, so a bad student email can be fixed through the parent.
        $parentEmails = Student::query()
            ->join('users as parent', 'parent.id', '=', 'students.parent_user_id')
            ->pluck('parent.email', 'students.user_id');

        foreach (User::query()->whereIn('role', $roles)->orderBy('role')->orderBy('name')->cursor() as $user) {
            $checked++;
            $email = trim((string) $user->email);

            $check = Validator::make(['email' => $email], ['email' => ['required', 'email', new RealEmailAddress]]);
            if ($check->passes()) {
                continue;
            }

            $rows[] = [
                $user->id,
                $user->role,
                $user->name,
                $email === '' ? '(none)' : $email,
                $check->errors()->first('email'),
                $user->phone ?: '-',
                $user->role === 'student' ? ($parentEmails[$user->id] ?? '-') : '',
            ];
        }

        $this->info("Checked {$checked} account(s) (".implode(', ', $roles).').');

        if ($rows === []) {
            $this->info('Every email looks real.');

            return self::SUCCESS;
        }

        $this->warn(count($rows).' account(s) have an email that cannot receive our emails:');
        $this->table(['ID', 'Role', 'Name', 'Email', 'Problem', 'Phone', "Parent's email"], $rows);

        return self::SUCCESS;
    }
}
