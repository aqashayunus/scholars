<?php

namespace App\Services\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Mail\EngagementBlastMail;
use App\Mail\WelcomeMail;
use App\Models\Enrollment;
use App\Models\FinancialAuditLog;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\BillingNotificationService;
use App\Services\InvoiceService;
use App\Support\MyKad;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserManagementService
{
    // ── User CRUD ────────────────────────────────────────────────────────────

    public function createUser(array $validated): User
    {
        // Random temporary password — previously derived as 2 letters of the name
        // + last 6 IC digits, which is guessable by anyone who knows the user's
        // name and IC (and the public IC-lookup endpoint handed out exactly
        // that). must_change_password forces a real password on first login.
        $passwordText = Str::password(14);

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($passwordText),
        ]);
        $user->role = $validated['role'];
        $user->must_change_password = true;
        // The IC admin types in (StoreUserRequest already rejected a bad or used
        // MyKad): kept on the student profile for students, on the account for
        // everyone else. Anything that is not a MyKad is a passport number.
        $ic = (string) ($validated['ic_number'] ?? '');
        $isMyKad = preg_match('/^[\d\s\-]+$/', $ic) === 1 && strlen(MyKad::digits($ic)) === 12;
        if (! $isMyKad && $ic !== '') {
            $user->passport_number = strtoupper(trim($ic));
        } elseif ($isMyKad && $user->role !== 'student') {
            $user->setIcNumber($ic);
        }
        $user->save();

        if ($user->role === 'student') {
            $student = new Student([
                'user_id' => $user->id,
                'level' => $validated['level'],
                'total_points' => 0,
            ]);
            $student->parent_user_id = $validated['parent_user_id'] ?? null;
            if ($isMyKad) {
                $student->setIcNumber($ic);
                $dob = Student::dobFromIc($ic);
                $student->date_of_birth = $dob ? Carbon::parse($dob) : null;
                $student->gender = Student::genderFromIc($ic);
            }
            $student->save();

            if (! empty($validated['courses'])) {
                foreach ($validated['courses'] as $courseId) {
                    $enrollment = new Enrollment;
                    $enrollment->student_id = $student->id;
                    $enrollment->course_id = $courseId;
                    $enrollment->status = 'active';
                    $enrollment->progress_pct = 0;
                    $enrollment->completed_lessons = 0;
                    $enrollment->save();
                }

                try {
                    if (! InvoiceService::autoInvoicingPaused()) {
                        app(InvoiceService::class)->generateForStudent($student);
                    }
                } catch (\Exception $e) {
                    Log::info("Admin auto-invoice note for student #{$student->id}: ".$e->getMessage());
                }
            }
        } elseif ($user->role === 'teacher') {
            Teacher::firstOrCreate(['user_id' => $user->id], ['qualification' => '', 'specialization' => 'General Academic', 'rating' => 5.0, 'experience_years' => 0]);
        }

        try {
            Mail::to($user->email)->send(new WelcomeMail($user, $passwordText));
        } catch (\Exception $e) {
            report($e);
        }

        return $user;
    }

    public function findUserForJson(int $id): ?User
    {
        return User::with(['studentProfile', 'teacherProfile'])->find($id);
    }

    public function updateUser(User $user, array $validated): User
    {
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->role = $validated['role'];
        $user->phone = $validated['phone'] ?? null;

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        if ($user->role === 'student' && ! $user->studentProfile) {
            Student::create(['user_id' => $user->id, 'level' => 'SPM', 'total_points' => 0]);
        } elseif ($user->role === 'teacher' && ! $user->teacherProfile) {
            Teacher::create(['user_id' => $user->id, 'specialization' => 'General Academic', 'qualification' => 'Certified Educator', 'rating' => 5.0, 'experience_years' => 1]);
        }

        try {
            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'profile',
                'title' => 'ACCOUNT PROFILE UPDATED',
                'message' => 'Your profile details have been updated.',
                'read_at' => null,
            ]);
        } catch (\Throwable $e) {
        }

        return $user;
    }

    public function deleteUser(int $id): string
    {
        $user = User::findOrFail($id);
        $userName = $user->name;

        if ($user->studentProfile) {
            $user->studentProfile()->delete();
        }
        if ($user->teacherProfile) {
            $user->teacherProfile()->delete();
        }
        $user->delete();

        return $userName;
    }

    public function resetPassword(User $user, ?string $password): void
    {
        // A random password when the admin doesn't supply one — never a fixed,
        // shared default. Either way the user must set their own on next login,
        // and the value is never echoed back into the UI (it was previously
        // rendered into the success flash message, which persists in the
        // session store and any screenshot/log of the admin's screen).
        $newPassword = $password ?: Str::password(14);

        $user->password = Hash::make($newPassword);
        $user->must_change_password = true;
        $user->save();

        try {
            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'security',
                'title' => 'PASSWORD UPDATED',
                'message' => 'Your account password has been reset by an administrator. You will be asked to set a new password on your next login.',
                'read_at' => null,
            ]);
        } catch (\Throwable $e) {
        }
    }

    // ── Status Toggles ───────────────────────────────────────────────────────

    public function toggleStudentStatus(int $id): array
    {
        $student = Student::findOrFail($id);
        $newStatus = ($student->status === StudentStatus::Inactive) ? StudentStatus::Active : StudentStatus::Inactive;
        $student->status = $newStatus;
        $student->save();
        if ($student->user) {
            $student->user->is_active = ($newStatus === StudentStatus::Active);
            $student->user->save();
        }

        $name = $student->user->name ?? 'Student #'.$id;
        $label = ucfirst($newStatus->value);

        try {
            if ($student->user_id) {
                UserNotification::create([
                    'user_id' => $student->user_id,
                    'type' => 'account',
                    'title' => 'ACCOUNT STATUS UPDATED',
                    'message' => "Your student portal account status has been updated to {$label}.",
                    'read_at' => null,
                ]);
            }
            $parents = BillingNotificationService::getStudentParents($student);
            foreach ($parents as $parent) {
                UserNotification::create([
                    'user_id' => $parent->id,
                    'type' => 'account',
                    'title' => 'STUDENT ACCOUNT STATUS UPDATED',
                    'message' => "The account status for student {$name} has been updated to {$label}.",
                    'read_at' => null,
                ]);
            }
        } catch (\Throwable $e) {
        }

        try {
            FinancialAuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'student_status_changed',
                'target_type' => Student::class,
                'target_id' => $student->id,
                'ip_address' => request()->ip(),
                'details' => "Student '{$name}' (ID: {$student->id}) status set to {$newStatus->value} by Admin.",
            ]);
        } catch (\Throwable $e) {
            // Ignore audit fail silently to prevent blocking admin action
        }

        return [$name, $label];
    }

    public function toggleTeacherStatus(int $id): array
    {
        $teacher = Teacher::findOrFail($id);
        $newStatus = ($teacher->application_status === 'inactive' || $teacher->application_status === 'deactivated') ? 'active' : 'inactive';

        $teacher->application_status = $newStatus;
        if ($newStatus === 'inactive') {
            $teacher->is_online = false;
        }
        $teacher->save();
        if ($teacher->user) {
            $teacher->user->is_active = ($newStatus === 'active');
            $teacher->user->save();
        }

        $name = $teacher->user->name ?? 'Teacher #'.$id;
        $label = ucfirst($newStatus);

        try {
            if ($teacher->user_id) {
                UserNotification::create([
                    'user_id' => $teacher->user_id,
                    'type' => 'account',
                    'title' => 'ACCOUNT STATUS UPDATED',
                    'message' => "Your educator account status has been updated to {$label}.",
                    'read_at' => null,
                ]);
            }
        } catch (\Throwable $e) {
        }

        try {
            FinancialAuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'teacher_status_changed',
                'target_type' => Teacher::class,
                'target_id' => $teacher->id,
                'ip_address' => request()->ip(),
                'details' => "Teacher '{$name}' (ID: {$teacher->id}) status set to {$newStatus} by Admin for company record archiving.",
            ]);
        } catch (\Throwable $e) {
            // Ignore audit fail silently to prevent blocking admin action
        }

        return [$name, $label];
    }

    /**
     * @return array{0: string, 1: string}|null null when the admin tried to deactivate themselves.
     */
    public function toggleUserIsActive(int $id): ?array
    {
        $user = User::with(['studentProfile', 'teacherProfile'])->findOrFail($id);

        if ($user->id === auth()->id()) {
            return null;
        }

        $newActive = ! $user->is_active;
        $user->is_active = $newActive;
        $user->save();

        if ($user->studentProfile) {
            $user->studentProfile->status = $newActive ? 'active' : 'inactive';
            $user->studentProfile->save();
        }
        if ($user->teacherProfile) {
            $user->teacherProfile->application_status = $newActive ? 'active' : 'inactive';
            $user->teacherProfile->save();
        }

        $label = $newActive ? 'Reactivated' : 'Deactivated';

        try {
            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'account',
                'title' => 'ACCOUNT STATUS UPDATED',
                'message' => "Your account has been {$label} by the administrator.",
                'read_at' => null,
            ]);
        } catch (\Throwable $e) {
        }

        try {
            FinancialAuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'user_is_active_toggled',
                'target_type' => User::class,
                'target_id' => $user->id,
                'ip_address' => request()->ip(),
                'details' => "User '{$user->name}' (ID: {$user->id}, Role: {$user->role}) {$label} by Admin.",
            ]);
        } catch (\Throwable $e) {
        }

        return [$user->name, $label];
    }

    // ── Outreach & Engagement ────────────────────────────────────────────────

    /**
     * Non-active user ids: deactivated accounts, students restricted for
     * overdue payment, and deactivated teachers. Shared by the engagement
     * blast and the CSV export so both stay in sync on what "non-active" means.
     */
    public function nonActiveUserIds(): array
    {
        $restrictedStudentUserIds = Student::whereHas('invoices', function ($q) {
            $q->where('status', InvoiceStatus::Overdue)->whereDate('due_date', '<', now());
        })->pluck('user_id')->filter();

        $inactiveTeacherUserIds = Teacher::whereIn('application_status', ['inactive', 'deactivated'])
            ->pluck('user_id')->filter();

        $deactivatedUserIds = User::where('is_active', false)->pluck('id');

        $nonActiveUserIds = $deactivatedUserIds
            ->merge($restrictedStudentUserIds)
            ->merge($inactiveTeacherUserIds)
            ->unique()->values();

        return [$nonActiveUserIds, $restrictedStudentUserIds, $inactiveTeacherUserIds];
    }

    public function sendEngagementBlast(array $validated): array
    {
        [$nonActiveUserIds] = $this->nonActiveUserIds();

        $query = User::whereIn('id', $nonActiveUserIds);

        switch ($validated['blast_audience']) {
            case 'students_only':
                $query->where('role', 'student');
                break;
            case 'parents_only':
                $query->where('role', 'parent');
                break;
            case 'teachers_only':
                $query->where('role', 'teacher');
                break;
        }

        $recipients = $query->get();
        $sent = 0;
        $failed = 0;

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient->email)->send(
                    new EngagementBlastMail(
                        $recipient,
                        $validated['blast_subject'],
                        $validated['blast_body'],
                        $validated['blast_cta_link'] ?? '',
                        $validated['blast_cta_label'] ?? 'Return to Platform',
                    )
                );
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        try {
            FinancialAuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'engagement_blast_sent',
                'target_type' => User::class,
                'target_id' => auth()->id(),
                'ip_address' => request()->ip(),
                'details' => "Engagement blast '{$validated['blast_subject']}' sent to {$sent} recipient(s) (audience: {$validated['blast_audience']}). Failed: {$failed}.",
            ]);
        } catch (\Throwable $e) {
        }

        return [$sent, $failed];
    }

    public function exportInactiveUsersCsv(): StreamedResponse
    {
        [$nonActiveUserIds, $restrictedStudentUserIds, $inactiveTeacherUserIds] = $this->nonActiveUserIds();

        $users = User::whereIn('id', $nonActiveUserIds)->latest('id')->get();

        return response()->streamDownload(function () use ($users, $restrictedStudentUserIds, $inactiveTeacherUserIds) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['User ID', 'Full Name', 'Role', 'Email', 'Phone', 'Inactivity Reason', 'Registration Date']);
            foreach ($users as $u) {
                $reasons = [];
                if ($u->is_active === false) {
                    $reasons[] = 'Account Deactivated';
                }
                if ($restrictedStudentUserIds->contains($u->id)) {
                    $reasons[] = 'Payment Restricted';
                }
                if ($inactiveTeacherUserIds->contains($u->id)) {
                    $reasons[] = 'Teacher Deactivated';
                }
                fputcsv($handle, [
                    '#'.$u->id,
                    $u->name,
                    ucfirst($u->role),
                    $u->email,
                    $u->phone ?? '',
                    implode('; ', $reasons) ?: 'Deactivated',
                    $u->created_at ? $u->created_at->format('d M Y') : '',
                ]);
            }
            fclose($handle);
        }, 'inactive-users-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }
}
