<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Http\Controllers\Auth\StudentRegistrationController;
use App\Models\Course;
use App\Models\EmailAutomation;
use App\Models\EmailAutomationExecution;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\LiveClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentRenewal;
use App\Models\Subject;
use App\Models\User;
use App\Services\Email\EmailAutomationService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Continue in {school year}?" (decision 2026-11-27): invite, remind,
 * confirm (level + subjects + package -> first invoice), decline, and
 * "stop after this month".
 */
class RenewalService
{
    public function __construct(private InvoiceService $invoices) {}

    // ── Who can act ──────────────────────────────────────────────────────────

    /** The student themself, a linked parent, or an admin. */
    public function canAct(User $user, Student $student): bool
    {
        if ($user->role === 'admin' || $user->id === $student->user_id || $user->id === $student->parent_user_id) {
            return true;
        }

        return $student->parents()->where('users.id', $user->id)->exists();
    }

    // ── Invite / remind ──────────────────────────────────────────────────────

    /**
     * Students who can be invited for the school year: a working login, classes
     * that are active or paused (not only finished ones), and not invited or
     * answered for that year yet.
     *
     * @return Collection<int, Student>
     */
    public function invitable(SchoolYear $year): Collection
    {
        return Student::with('user')
            ->where('status', '!=', StudentStatus::Inactive->value)
            ->whereHas('enrollments', fn ($q) => $q->where('status', '!=', EnrollmentStatus::Completed->value))
            ->whereDoesntHave('renewals', fn ($q) => $q->where('school_year', $year->label)
                ->where(fn ($q2) => $q2->whereNotNull('invited_at')->orWhere('status', '!=', StudentRenewal::INVITED)))
            ->whereHas('user', fn ($q) => $q->where('role', 'student')->where('is_active', true))
            ->orderBy('id')
            ->get()
            ->values();
    }

    /**
     * How long one click may spend sending. Emails can go out inside the
     * request (QUEUE_CONNECTION=sync), and the server stops long requests, so
     * the rest is left for the next click instead of being cut off half-way.
     */
    public const SEND_SECONDS = 20;

    /**
     * Invite everyone who can be invited. A student only counts as invited once
     * an email has gone out; the others stay "Not invited" for the next click.
     *
     * @return array{sent: int, failed: list<string>, left: int}
     */
    public function inviteAll(SchoolYear $year, int $seconds = self::SEND_SECONDS): array
    {
        return $this->sendEach($this->invitable($year), $seconds, function (Student $student) use ($year): bool {
            $renewal = $this->ensureRenewal($student, $year);
            if (! $this->sendInvitation($renewal, $year, false)) {
                return false;
            }
            $renewal->forceFill(['invited_at' => now()])->save();

            return true;
        });
    }

    /**
     * Remind the invited families who have not answered, at most once a day each.
     *
     * @return array{sent: int, failed: list<string>, left: int}
     */
    public function remindUnanswered(SchoolYear $year, int $seconds = self::SEND_SECONDS): array
    {
        $students = Student::with('user')
            ->whereHas('renewals', fn ($q) => $q->where('school_year', $year->label)
                ->where('status', StudentRenewal::INVITED)
                ->whereNotNull('invited_at')
                ->where(fn ($q2) => $q2->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->startOfDay())))
            ->orderBy('id')
            ->get();

        return $this->sendEach($students, $seconds, function (Student $student) use ($year): bool {
            $renewal = $this->ensureRenewal($student, $year);
            if (! $this->sendInvitation($renewal, $year, true)) {
                return false;
            }
            $renewal->forceFill(['reminded_at' => now()])->save();

            return true;
        });
    }

    /**
     * @param  Collection<int, Student>  $students
     * @param  callable(Student): bool  $send
     * @return array{sent: int, failed: list<string>, left: int}
     */
    private function sendEach(Collection $students, int $seconds, callable $send): array
    {
        $result = ['sent' => 0, 'failed' => [], 'left' => 0];
        $stopAt = microtime(true) + $seconds;
        foreach ($students as $student) {
            if (microtime(true) >= $stopAt) {
                $result['left']++;
            } elseif ($send($student)) {
                $result['sent']++;
            } else {
                $result['failed'][] = $student->user->name ?? 'Student #'.$student->id;
            }
        }

        return $result;
    }

    /**
     * Classes still to come before the school year starts, for students who have
     * not confirmed yet. Confirming ends the current classes straight away, so
     * these are the classes a family would miss by confirming now.
     *
     * @return array{count: int, last: ?Carbon}
     */
    public function classesBeforeStart(SchoolYear $year): array
    {
        $confirmed = StudentRenewal::where('school_year', $year->label)->where('status', StudentRenewal::CONFIRMED)->select('student_id');
        $classes = LiveClass::where('status', '!=', 'cancelled')
            ->where('scheduled_at', '>=', now())
            ->where('scheduled_at', '<', $year->start)
            ->whereIn('course_id', Enrollment::whereNotIn('status', Enrollment::ENDED)->whereNotIn('student_id', $confirmed)->select('course_id'));
        $last = (clone $classes)->max('scheduled_at');

        return ['count' => $classes->count(), 'last' => $last ? Carbon::parse($last) : null];
    }

    /** Email Settings automations used for the invitation and the reminder. */
    public const AUTOMATION_INVITE = 'renewal_invitation';

    public const AUTOMATION_REMIND = 'renewal_reminder';

    /**
     * Send "Continue in {year}?" through the Email Settings automation (edit
     * the wording or switch it off there). The student and linked parents
     * receive it; the button opens Manage Subscription.
     *
     * @return bool whether at least one email was sent (now or in an earlier attempt)
     */
    public function sendInvitation(StudentRenewal $renewal, SchoolYear $year, bool $isReminder): bool
    {
        $student = $renewal->student()->with(['user', 'parents'])->firstOrFail();

        $automation = $isReminder ? self::AUTOMATION_REMIND : self::AUTOMATION_INVITE;
        // One invitation per renewal; one reminder per renewal per day.
        $key = $isReminder ? "renewal_remind_{$renewal->id}_".now()->toDateString() : "renewal_invite_{$renewal->id}";

        // Sent before, but the request was cut off before it was recorded: do not send it twice.
        if (EmailAutomationExecution::where('idempotency_key', $key)->where('status', 'success')->exists()) {
            return true;
        }

        $result = EmailAutomationService::trigger(
            $automation,
            [
                'student' => $student,
                'school_year' => $year->label,
                'reply_by_date' => $year->replyBy ? $year->replyBy->format('l, j F Y') : 'the start of the school year',
                'first_billing_month' => $year->firstMonthFor(now())->format('F Y'),
                'subscription_url' => route('subscription.go', $student->id),
            ],
            $key,
        );

        return $result === true || (is_array($result) && ($result['success'] ?? false));
    }

    /** The automation row, so Admin > Financials & Sales > Renewals & Subscriptions can warn when it is switched off. */
    public static function automation(string $key): ?EmailAutomation
    {
        return EmailAutomation::with('template')->where('key', $key)->first();
    }

    // ── The Continue page ────────────────────────────────────────────────────

    /**
     * Active subjects and packages per level for the Continue page.
     *
     * @return array{levels: array<int, string>, subjects: array<string, array<int, array{id: int, name: string, fee: float, category: string}>>,
     *               packages: array<int, array{id: int, name: string, amount: float, education_level: string}>}
     */
    public function choices(): array
    {
        $levels = StudentRegistrationController::REGISTRABLE_LEVELS;
        $subjects = [];
        foreach ($levels as $level) {
            $subjects[$level] = $this->subjectsFor($level)
                ->map(fn (Subject $s) => ['id' => $s->id, 'name' => (string) $s->name, 'fee' => (float) ($s->monthly_fee ?? 0), 'category' => (string) ($s->category ?? 'Core')])
                ->values()->all();
        }
        $packages = FeeStructure::where('is_active', true)
            ->whereNull('student_id')
            ->orderBy('name')
            ->get()
            ->map(fn (FeeStructure $f) => ['id' => $f->id, 'name' => (string) $f->name, 'amount' => (float) $f->amount, 'education_level' => (string) ($f->education_level ?? 'All')])
            ->values()->all();

        return ['levels' => $levels, 'subjects' => $subjects, 'packages' => $packages];
    }

    /**
     * Suggested level for the school year: one Form / Year up from the current
     * one, unless the child's age says the current level already is that year's
     * (some families registered with next year's level).
     */
    public function suggestedLevel(Student $student, ?SchoolYear $year = null): ?string
    {
        $levels = StudentRegistrationController::REGISTRABLE_LEVELS;
        $current = trim((string) $student->level);
        $i = array_search($current, $levels, true);
        if ($i === false) {
            return null;
        }
        // Year 4 is the year a child turns 10, up to Form 5 at 17.
        if ($year && $student->date_of_birth && $year->start->year - $student->date_of_birth->year - 10 === $i) {
            return $current;
        }
        $next = $levels[$i + 1] ?? null;

        // Year 6 -> Form 1 is a school change; suggest it, Form 5 has no next level.
        return $next ?? null;
    }

    /**
     * Confirm: set the level, move classes to the chosen subjects, and issue
     * the first monthly invoice.
     *
     * @param  list<int>  $subjectIds
     *
     * @throws ValidationException
     */
    public function confirm(StudentRenewal $renewal, string $level, array $subjectIds, ?int $feeStructureId, User $by): ?Invoice
    {
        $year = SchoolYear::current();
        if (! $year || $year->label !== $renewal->school_year) {
            throw ValidationException::withMessages(['level' => 'Renewals for '.$renewal->school_year.' are closed.']);
        }
        $subjects = $this->subjectsChosen($level, $subjectIds);
        $feeStructure = null;
        if ($feeStructureId) {
            $feeStructure = FeeStructure::where('is_active', true)->whereNull('student_id')->find($feeStructureId);
            if (! $feeStructure) {
                throw ValidationException::withMessages(['fee_structure_id' => 'That package is not available.']);
            }
            try {
                app(PackagePricingService::class)->validateSubjectSelection($feeStructure, $subjects->pluck('id')->all());
            } catch (\Throwable $e) {
                throw ValidationException::withMessages(['fee_structure_id' => $e->getMessage()]);
            }
        }

        return DB::transaction(function () use ($renewal, $level, $subjects, $feeStructure, $by, $year) {
            // Last year's / other classes end; chosen ones are (re)activated.
            $student = $this->moveToLevel(Student::findOrFail($renewal->student_id), $level, $subjects);

            $firstMonth = $year->firstMonthFor(now());
            $renewal->forceFill([
                'status' => StudentRenewal::CONFIRMED,
                'level' => $level,
                'subject_ids' => $subjects->pluck('id')->values()->all(),
                'fee_structure_id' => $feeStructure?->id,
                'billing_starts' => $firstMonth->toDateString(),
                'stops_after' => null,
                'responded_at' => now(),
                'responded_by_user_id' => $by->id,
                'paused_at' => null,
                'pause_reason' => null,
            ])->save();

            // First monthly invoice, unless that month already has one.
            $period = $firstMonth->format('F Y');
            $existing = Invoice::where('student_id', $student->id)
                ->where('billing_period', $period)
                ->whereNotIn('status', [InvoiceStatus::Cancelled->value, InvoiceStatus::Draft->value])
                ->first();
            if ($existing) {
                return null;
            }
            $dueDays = (int) Setting::get('billing.invoice_due_days', 7);
            $due = Carbon::now()->max($firstMonth)->copy()->addDays($dueDays);
            $invoice = $this->invoices->generateForStudent(Student::findOrFail($student->id), $feeStructure?->id, [
                'billing_period' => $period,
                'due_date' => $due->toDateString(),
                'notes' => "Monthly tuition, school year {$year->label}.",
            ]);
            $renewal->forceFill(['first_invoice_id' => $invoice->id])->save();

            return $invoice;
        });
    }

    /** "Not continuing": no invoices; classes are paused after the reply-by date (or now, if it has passed). */
    public function decline(StudentRenewal $renewal, User $by): void
    {
        $renewal->forceFill([
            'status' => StudentRenewal::DECLINED,
            'responded_at' => now(),
            'responded_by_user_id' => $by->id,
        ])->save();

        $year = SchoolYear::current();
        if ($year && $year->replyBy && now()->gt($year->replyBy) && $renewal->student) {
            app(MonthlyBillingService::class)->pause($renewal->student, 'Not continuing in '.$renewal->school_year.'.', StudentRenewal::DECLINED);
        }
    }

    // ── Manage Subscription (profile tab) ────────────────────────────────────

    /** This year's renewal row, created on first use (a family may renew without an invitation). */
    public function ensureRenewal(Student $student, SchoolYear $year): StudentRenewal
    {
        return StudentRenewal::firstOrCreate(
            ['student_id' => $student->id, 'school_year' => $year->label],
            ['status' => StudentRenewal::INVITED]
        );
    }

    /** Undo "stop after this month" while that month has not ended yet. */
    public function resume(StudentRenewal $renewal, User $by): bool
    {
        if ($renewal->status !== StudentRenewal::STOPPED || ! $renewal->stops_after || $renewal->stops_after->lt(now()->startOfMonth())) {
            return false;
        }
        $renewal->forceFill([
            'status' => StudentRenewal::CONFIRMED,
            'stops_after' => null,
            'responded_at' => now(),
            'responded_by_user_id' => $by->id,
        ])->save();

        return true;
    }

    /**
     * Everything the Manage Subscription panel shows for one student.
     *
     * state: closed (no school year open) | form (can confirm) | confirmed | stopping (stopped, last month not over)
     *
     * @return array<string, mixed>
     */
    public function panel(Student $student): array
    {
        $student->loadMissing(['user', 'activeEnrollments.course.subject']);
        $year = SchoolYear::current();
        $renewal = $year ? $student->renewals()->where('school_year', $year->label)->first() : null;

        $state = 'closed';
        if ($year) {
            $state = 'form';
            if ($renewal?->status === StudentRenewal::CONFIRMED) {
                $state = 'confirmed';
            } elseif ($renewal?->status === StudentRenewal::STOPPED && $renewal->stops_after && $renewal->stops_after->gte(now()->startOfMonth())) {
                $state = 'stopping';
            }
        }

        $invoices = $student->invoices()->latest('id')->limit(6)->get();

        return [
            'student' => $student,
            'year' => $year,
            'renewal' => $renewal,
            'state' => $state,
            'choices' => $state === 'form' ? $this->choices() : null,
            'suggestedLevel' => $renewal?->level ?: $this->suggestedLevel($student, $year),
            'currentSubjectNames' => $student->activeEnrollments->map(fn ($e) => $e->course?->subject?->name)->filter()->values()->all(),
            'currentSubjects' => $student->activeEnrollments->map(fn ($e) => $e->course?->subject)->filter()->values(),
            'invoices' => $invoices,
        ];
    }

    /** "Stop after this month": the current (or first) billed month is the last one. */
    public function stopAfterThisMonth(StudentRenewal $renewal, User $by): Carbon
    {
        $thisMonth = now()->startOfMonth();
        $last = $renewal->billing_starts && $renewal->billing_starts->gt($thisMonth) ? $renewal->billing_starts->copy() : $thisMonth;
        $renewal->forceFill([
            'status' => StudentRenewal::STOPPED,
            'stops_after' => $last->toDateString(),
            'responded_at' => now(),
            'responded_by_user_id' => $by->id,
        ])->save();

        return $last;
    }

    // ── Level and classes (shared by Continue and Admin > Change level) ─────

    /**
     * The chosen subjects, checked: a registrable level, all subjects active
     * and found, and each one taught at $level.
     *
     * @param  list<int>  $subjectIds
     * @return EloquentCollection<int, Subject>
     *
     * @throws ValidationException
     */
    public function subjectsChosen(string $level, array $subjectIds): EloquentCollection
    {
        if (! in_array($level, StudentRegistrationController::REGISTRABLE_LEVELS, true)) {
            throw ValidationException::withMessages(['level' => 'Choose a Form / Year.']);
        }
        $subjects = Subject::where('is_active', true)->whereIn('id', $subjectIds)->get();
        if ($subjects->isEmpty() || $subjects->count() !== count(array_unique($subjectIds))) {
            throw ValidationException::withMessages(['subject_ids' => 'Choose at least one subject.']);
        }
        foreach ($subjects as $s) {
            if (! $s->fitsLevel($level)) {
                throw ValidationException::withMessages(['subject_ids' => "{$s->name} ({$s->form_year}) is not a {$level} subject."]);
            }
        }

        return $subjects;
    }

    /**
     * Set the student's level and make the chosen subjects their classes:
     * each subject's class is (re)activated, every other class ends
     * (Completed), and assignments are brought up to date. Issues no invoice.
     *
     * @param  iterable<Subject>  $subjects
     *
     * @throws ValidationException when a subject has no class yet
     */
    public function moveToLevel(Student $student, string $level, iterable $subjects): Student
    {
        return DB::transaction(function () use ($student, $level, $subjects) {
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $student->level = $level;
            $student->save();

            // Courses for the chosen subjects (one that exists, published first).
            $courseIds = [];
            foreach ($subjects as $subject) {
                $course = Course::where('subject_id', $subject->id)
                    ->orderByRaw("CASE WHEN status = 'published' THEN 0 ELSE 1 END")
                    ->latest('id')
                    ->first();
                if (! $course) {
                    throw ValidationException::withMessages(['subject_ids' => "{$subject->name} ({$level}) has no class yet. Please contact us."]);
                }
                $courseIds[] = $course->id;
            }

            Enrollment::where('student_id', $student->id)
                ->whereNotIn('course_id', $courseIds)
                ->whereIn('status', [EnrollmentStatus::Active->value, EnrollmentStatus::Dropped->value, EnrollmentStatus::Enrolled->value])
                ->update(['status' => EnrollmentStatus::Completed->value]);
            foreach ($courseIds as $courseId) {
                $e = Enrollment::firstOrNew(['student_id' => $student->id, 'course_id' => $courseId]);
                if (! $e->exists) {
                    $e->enrolled_at = now();
                    $e->progress_pct = 0;
                    $e->completed_lessons = 0;
                }
                $e->status = EnrollmentStatus::Active;
                $e->save();
            }
            $student->unsetRelations();
            $student->syncGlobalAndCourseAssignments();

            return $student;
        });
    }

    /**
     * Active subjects with a class, taught at $level (one per subject name).
     *
     * @return Collection<int, Subject>
     */
    public function subjectsFor(string $level): Collection
    {
        return Subject::where('is_active', true)
            ->whereHas('courses')
            ->orderByRaw("CASE WHEN LOWER(COALESCE(category, 'core')) = 'core' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get()
            ->filter(fn (Subject $s) => trim((string) $s->form_year) !== '' && $s->fitsLevel($level))
            ->unique(fn (Subject $s) => mb_strtolower((string) $s->name))
            ->values();
    }
}
