<?php

namespace App\Services\Teacher;

use App\Models\Course;
use App\Models\LiveClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassClaim;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\ClaimSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClaimService
{
    private function getTeacher(): Teacher
    {
        return Teacher::where('user_id', auth()->id())->with(['courses.subject'])->firstOrFail();
    }

    public function claimsIndexData(): array
    {
        $teacher = $this->getTeacher();

        $claims = TeacherClassClaim::where('teacher_id', $teacher->id)
            ->with(['liveClass', 'course'])
            ->orderByDesc('id')
            ->get();

        $stats = [
            'total_claims' => $claims->count(),
            'total_amount' => $claims->sum('amount'),
            'pending_count' => $claims->where('status', 'pending')->count(),
            'pending_amount' => $claims->where('status', 'pending')->sum('amount'),
            'approved_count' => $claims->where('status', 'approved')->count(),
            'approved_amount' => $claims->where('status', 'approved')->sum('amount'),
            'paid_count' => $claims->where('status', 'paid')->count(),
            'paid_amount' => $claims->where('status', 'paid')->sum('amount'),
            'rejected_count' => $claims->where('status', 'rejected')->count(),
        ];

        $courseIds = $teacher->courses->pluck('id')->toArray();
        // Only classes that have finished (start + duration in the past) and
        // were not cancelled. Before, a class could be claimed once it started.
        $completedClasses = LiveClass::taughtBy($teacher, $courseIds)
            ->where('scheduled_at', '<=', now())
            ->where('status', '!=', 'cancelled')
            ->with('course.subject')
            ->orderByDesc('scheduled_at')
            ->take(60)
            ->get()
            ->filter(fn (LiveClass $lc) => self::hasEnded($lc))
            ->take(40)
            ->values();

        $claimedLiveClassIds = $claims->pluck('live_class_id')->filter()->toArray();

        $assignedSubjects = $teacher->subjects
            ->merge($teacher->courses->pluck('subject'))
            ->filter()
            ->unique('id')
            ->sortBy(fn ($subj) => $subj->display_name ?? $subj->name)
            ->values();

        if ($assignedSubjects->isEmpty()) {
            $assignedSubjects = Subject::active()->orderBy('name')->get();
        }

        return [
            'teacher' => $teacher,
            'claims' => $claims,
            'stats' => $stats,
            'completedClasses' => $completedClasses,
            'claimedLiveClassIds' => $claimedLiveClassIds,
            'assignedSubjects' => $assignedSubjects,
            'ratePerClass' => TeacherClassClaim::RATE_PER_CLASS,
            'signatureDataUri' => ClaimSignature::dataUri($teacher->signature_path),
            'declaration' => TeacherClassClaim::DECLARATION,
        ];
    }

    /** A class counts as completed once its end time has passed. */
    private static function hasEnded(LiveClass $lc): bool
    {
        return $lc->scheduled_at->copy()->addMinutes((int) ($lc->duration_minutes ?: 60))->lte(now());
    }

    /**
     * Rules (8 Dec 2026, Sisi): a claim is only for a completed class the
     * teacher taught; the fee is fixed at RM30 per class; bank details must be
     * on file. Before, teachers could type any amount (preset RM50), make a
     * "manual" claim for any class, or claim another teacher's class, and the
     * class details came from the form rather than the class itself.
     */
    public function storeClaim(Request $request): TeacherClassClaim
    {
        $teacher = $this->getTeacher();

        $validated = $request->validate([
            'live_class_id' => 'required|integer|exists:live_classes,id',
            'teacher_notes' => 'nullable|string|max:2000',
            'proof_attachment' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,pdf',
            'declaration' => 'accepted',
        ], [
            'live_class_id.required' => 'Please choose the completed class you are claiming for.',
            'declaration.accepted' => 'Please tick the declaration to sign your claim.',
        ]);

        // Digital signature (14 Dec 2026, Sisi): drawn once, reused on every claim.
        if (! $teacher->signature_path || ! ClaimSignature::dataUri($teacher->signature_path)) {
            throw ValidationException::withMessages([
                'signature' => 'Please draw your signature before submitting a claim.',
            ]);
        }

        $bankName = trim((string) $teacher->bank_name);
        $bankNumber = trim((string) $teacher->bank_account_number);
        $bankHolder = trim((string) ($teacher->bank_account_holder ?: ($teacher->user->name ?? '')));

        if ($bankName === '' || ! self::validAccountNumber($bankNumber) || $bankHolder === '') {
            throw ValidationException::withMessages([
                'bank' => 'Please set up your bank details (bank name, account number and account holder) before submitting a claim.',
            ]);
        }

        $courseIds = Course::where('teacher_id', $teacher->id)->pluck('id')->all();
        $liveClass = LiveClass::taughtBy($teacher, $courseIds)
            ->whereKey((int) $validated['live_class_id'])
            ->first();

        if (! $liveClass) {
            throw ValidationException::withMessages([
                'live_class_id' => 'You can only claim a class that you taught.',
            ]);
        }

        if ($liveClass->getRawOriginal('status') === 'cancelled' || ! self::hasEnded($liveClass)) {
            throw ValidationException::withMessages([
                'live_class_id' => 'You can only claim a class after it has been completed.',
            ]);
        }

        $proofPath = null;
        if ($request->hasFile('proof_attachment')) {
            $proofPath = $request->file('proof_attachment')->store('claim_proofs', 'public');
        }

        $course = $liveClass->course_id ? Course::find($liveClass->course_id) : null;
        $subject = $course?->subject_id ? Subject::find($course->subject_id) : null;

        $claim = DB::transaction(function () use ($teacher, $liveClass, $course, $subject, $validated, $proofPath, $bankName, $bankNumber, $bankHolder, $request) {
            // Lock the class row so a double-click cannot create two claims.
            LiveClass::whereKey($liveClass->id)->lockForUpdate()->first();

            $alreadyClaimed = TeacherClassClaim::where('live_class_id', $liveClass->id)
                ->whereIn('status', ['pending', 'approved', 'paid'])
                ->exists();
            if ($alreadyClaimed) {
                throw ValidationException::withMessages([
                    'live_class_id' => 'This class has already been claimed or is pending approval.',
                ]);
            }

            return TeacherClassClaim::create([
                'claim_number' => TeacherClassClaim::generateClaimNumber(),
                'teacher_id' => $teacher->id,
                'live_class_id' => $liveClass->id,
                'course_id' => $liveClass->course_id,
                'subject_name' => (string) ($subject ? ($subject->display_name ?? $subject->name) : ($course->title ?? 'Class')),
                'class_title' => (string) ($liveClass->title ?: 'Live Class Session'),
                'class_date' => $liveClass->scheduled_at->toDateString(),
                'duration_minutes' => (int) ($liveClass->duration_minutes ?: 60),
                'rate_per_class' => TeacherClassClaim::RATE_PER_CLASS,
                'amount' => TeacherClassClaim::RATE_PER_CLASS,
                'teacher_notes' => $validated['teacher_notes'] ?? null,
                'proof_attachment_path' => $proofPath,
                'bank_name' => $bankName,
                'bank_account_number' => $bankNumber,
                'bank_account_holder' => $bankHolder,
                'signature_path' => $teacher->signature_path,
                'signed_at' => now(),
                'signed_ip' => $request->ip(),
                'status' => 'pending',
            ]);
        });

        $adminUsers = User::where('role', 'admin')->get();
        $formattedAmount = number_format($claim->amount, 2);
        foreach ($adminUsers as $admin) {
            UserNotification::create([
                'user_id' => $admin->id,
                'type' => 'claim',
                'title' => 'New Teacher Class Claim Received',
                'message' => "Cikgu {$teacher->user->name} has submitted a class fee claim of RM {$formattedAmount} ({$claim->claim_number}) for '{$claim->class_title}' ({$claim->subject_name}).",
            ]);
        }

        return $claim;
    }

    /**
     * Save (or replace) the teacher's drawn claim signature. A new file each
     * time, so claims already signed keep the signature they were signed with.
     */
    public function saveSignature(Request $request): Teacher
    {
        $teacher = $this->getTeacher();
        $request->validate(['signature' => 'required|string|max:500000']);

        $teacher->update([
            'signature_path' => ClaimSignature::store($teacher, (string) $request->input('signature')),
            'signature_updated_at' => now(),
        ]);

        return $teacher;
    }

    /**
     * Minimal bank-details update scoped to the claims feature -- khai-QA-refactor
     * has no general teacher "My Profile" edit page (unlike main), so this exists
     * only to make the bank-details prerequisite for storeClaim() satisfiable.
     */
    public function updateBankDetails(Request $request): Teacher
    {
        $teacher = $this->getTeacher();

        $validated = $request->validate([
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => ['required', 'string', 'max:50', function ($attribute, $value, $fail) {
                if (! self::validAccountNumber((string) $value)) {
                    $fail('The account number must be 6 to 20 digits (spaces and dashes are fine).');
                }
            }],
            'bank_account_holder' => 'required|string|max:255',
        ], [
            'bank_account_holder.required' => 'Please enter the account holder name as it appears at the bank.',
        ]);

        $teacher->update([
            'bank_name' => trim($validated['bank_name']),
            'bank_account_number' => trim($validated['bank_account_number']),
            'bank_account_holder' => trim($validated['bank_account_holder']),
        ]);

        return $teacher;
    }

    /** 6 to 20 digits once spaces and dashes are removed. */
    private static function validAccountNumber(string $number): bool
    {
        $digits = str_replace([' ', '-'], '', trim($number));

        return (bool) preg_match('/^\d{6,20}$/', $digits);
    }
}
