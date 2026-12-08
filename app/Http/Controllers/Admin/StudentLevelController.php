<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Auth\StudentRegistrationController;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Subject;
use App\Models\UserNotification;
use App\Services\RenewalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Admin > Student Relationship & Linkages > Academic Level > Change (8 Dec 2026).
 *
 * A student asks to move level mid-year (e.g. Form 3 -> Form 4). Admin picks
 * the new Form / Year and the subjects; the student's level is set, those
 * subjects' classes become their classes and every other class ends. Unlike
 * the yearly Continue, no invoice is issued.
 */
class StudentLevelController extends Controller
{
    public function __construct(private RenewalService $renewals) {}

    /** Levels, the subjects taught at each, and what the student takes now. */
    public function show(Student $student): JsonResponse
    {
        // Subjects of the student's active classes, to pre-tick the same ones at the new level.
        $current = Subject::whereIn('id', Course::whereIn('id', Enrollment::where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->select('course_id'))->select('subject_id'))
            ->orderBy('name')
            ->pluck('name')
            ->unique()->values()->all();
        $subjects = [];
        foreach (StudentRegistrationController::REGISTRABLE_LEVELS as $level) {
            $subjects[$level] = $this->renewals->subjectsFor($level)
                ->map(fn (Subject $s) => ['id' => $s->id, 'name' => (string) $s->name, 'form_year' => (string) $s->form_year])
                ->values()->all();
        }

        return response()->json([
            'level' => $student->level,
            'levels' => StudentRegistrationController::REGISTRABLE_LEVELS,
            'subjects' => $subjects,
            'current_subjects' => $current,
        ]);
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'level' => ['required', 'string'],
            'subject_ids' => ['required', 'array', 'min:1'],
            'subject_ids.*' => ['integer'],
        ], [
            'subject_ids.required' => 'Choose at least one subject.',
        ]);

        $from = $student->level ?: '—';
        $subjects = $this->renewals->subjectsChosen($data['level'], array_values(array_map('intval', $data['subject_ids'])));
        $student = $this->renewals->moveToLevel($student, $data['level'], $subjects);

        $names = $subjects->pluck('name')->implode(', ');
        Log::info("[ChangeLevel] admin #{$request->user()?->id} moved student #{$student->id} from {$from} to {$student->level}: {$names}");

        try {
            UserNotification::create([
                'user_id' => $student->user_id,
                'type' => 'profile',
                'title' => 'LEVEL UPDATED',
                'message' => "Your level is now {$student->level}. Your classes: {$names}.",
                'read_at' => null,
            ]);
        } catch (\Throwable $e) {
        }

        return response()->json([
            'level' => $student->level,
            'message' => "Moved to {$student->level}. Classes now: {$names}. No invoice was issued.",
        ]);
    }
}
