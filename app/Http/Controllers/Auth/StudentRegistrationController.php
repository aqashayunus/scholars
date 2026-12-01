<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Rules\RealEmailAddress;
use App\Rules\ValidMyKad;
use App\Services\Email\EmailAutomationService;
use App\Services\InvoiceService;
use App\Support\MyKad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StudentRegistrationController extends Controller
{
    /** Levels a student can self-register for (matches levelsForType() in the form). */
    public const REGISTRABLE_LEVELS = [
        'Year 4', 'Year 5', 'Year 6',
        'Form 1', 'Form 2', 'Form 3', 'Form 4', 'Form 5',
    ];

    /**
     * Show the student registration form.
     */
    public function create(Request $request)
    {
        $subjects = Subject::where('is_active', true)
            ->where('education_type', '!=', 'kindergarten')
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        $feeStructures = FeeStructure::with('subjects')
            ->availableForRegistration()
            ->whereNull('student_id')
            ->orderBy('amount', 'desc')
            ->get();

        $bundleElectiveDiscountPct = (float) Setting::get('billing.bundle_elective_discount_pct', 25);
        $invoiceDueDays = (int) Setting::get('billing.invoice_due_days', 7);

        $selectedSubject = $request->query('subject', '');
        $selectedProgramme = $request->query('programme', 'secondary');

        $malaysianStates = [
            'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan',
            'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Sabah',
            'Sarawak', 'Selangor', 'Terengganu',
            'W.P. Kuala Lumpur', 'W.P. Labuan', 'W.P. Putrajaya',
        ];

        return view('auth.register-student', compact(
            'subjects',
            'feeStructures',
            'bundleElectiveDiscountPct',
            'invoiceDueDays',
            'selectedSubject',
            'selectedProgramme',
            'malaysianStates'
        ));
    }

    /**
     * Handle student registration submission.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'ic_number' => ['required', 'string', 'regex:/^[0-9]{6}-[0-9]{2}-[0-9]{4}$/', new ValidMyKad],
            'email' => ['required', 'email', 'max:255', 'unique:users,email', new RealEmailAddress],
            'phone' => ['required', 'string', 'min:8', 'max:50', 'regex:/^[0-9\s\-\+\(\)]+$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).+$/'],
            'nationality' => ['required', 'string', 'max:50'],
            'state' => ['required', 'string', 'max:50'],
            'programme' => ['required', 'string', 'max:50'],
            // One Form / Year per registration. The next year is a renewal,
            // not a second level on the same account.
            'level' => ['nullable', 'string', Rule::in(self::REGISTRABLE_LEVELS)],
            'levels' => ['nullable', 'array', 'max:1'],
            'levels.*' => ['string', Rule::in(self::REGISTRABLE_LEVELS)],
            'school_name' => ['nullable', 'string', 'max:255'],
            'fee_structure_id' => ['nullable', 'integer', 'exists:fee_structures,id'],
            'subjects' => ['nullable', 'array'],
            'subjects.*' => ['string', 'max:255'],
        ], [
            'name.required' => 'Please enter your full name.',
            'name.min' => 'Full name must be at least 2 characters.',
            'ic_number.required' => 'Please enter your MyKad / IC number.',
            'ic_number.regex' => 'IC number must be in the format XXXXXX-XX-XXXX (e.g. 990101-10-1234).',
            'email.required' => 'Please enter a valid email address.',
            'email.email' => 'Please provide a valid email format (e.g. name@example.com).',
            'email.unique' => 'This email address is already registered. Please log in or use another email address.',
            'phone.required' => 'Please provide your phone number.',
            'phone.min' => 'Please enter a valid phone number with at least 8 digits.',
            'phone.regex' => 'The phone number contains invalid characters. Use digits, +, or -.',
            'nationality.required' => 'Please select your nationality.',
            'state.required' => 'Please select your state.',
            'password.required' => 'Please create a password.',
            'password.min' => 'Password must be at least 8 characters.',
            'password.confirmed' => 'Passwords do not match. Please re-enter.',
            'password.regex' => 'Password must contain at least one uppercase letter, one number, and one special character.',
            'programme.required' => 'Please select an education level.',
            'level.in' => 'Please choose one Form / Year.',
            'levels.max' => 'You can register for one Form / Year only. You can renew for the next year later.',
            'levels.*.in' => 'Please choose one Form / Year.',
        ]);

        // Resolve the single level ("level" field, or the legacy one-item "levels[]").
        $level = $validated['level'] ?? (! empty($validated['levels']) ? $validated['levels'][0] : null);
        if (! $level) {
            return back()->withInput()->withErrors([
                'level' => 'Please choose your Form / Year.',
            ]);
        }
        $validated['level'] = $level;
        $validated['levels'] = [$level];

        // Subjects named for another Form / Year (e.g. "Bahasa Melayu - Form 5"
        // from a Form 4 student) would otherwise be enrolled by the name fallback.
        foreach ($validated['subjects'] ?? [] as $subjectName) {
            if (preg_match('/\b(Form [1-5]|Year [1-6])\b/', $subjectName, $m) && $m[1] !== $level) {
                return back()->withInput()->withErrors([
                    'subjects' => "\"{$subjectName}\" is not for {$level}. Please choose subjects for your Form / Year only.",
                ]);
            }
        }

        // Normalise IC and check uniqueness (students and users: one IC, one person)
        $icHash = Student::hashIc($validated['ic_number']);
        if (MyKad::isTaken($validated['ic_number'])) {
            return back()->withInput()->withErrors([
                'ic_number' => 'This IC number is already registered. Please log in, or contact us if this is a mistake.',
            ]);
        }

        $selectedSubjectNames = ! empty($validated['subjects']) ? $validated['subjects'] : [];
        $feeStructureId = ! empty($validated['fee_structure_id']) ? (int) $validated['fee_structure_id'] : null;

        // Derive DOB and gender from IC
        $dob = Student::dobFromIc($validated['ic_number']);
        $gender = Student::genderFromIc($validated['ic_number']);

        try {
            $student = DB::transaction(function () use ($validated, $selectedSubjectNames, $feeStructureId, $icHash, $dob, $gender) {
                // 1. Create User account
                $user = new User([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'phone' => $validated['phone'],
                    'password' => Hash::make($validated['password']),
                ]);
                $user->role = 'student';
                $user->email_verified_at = null; // self-registered: must click the verification link
                $user->save();

                // 2. Create Student profile
                $student = Student::create([
                    'user_id' => $user->id,
                    'ic_number_hash' => $icHash,
                    'ic_masked' => Student::maskedIc($validated['ic_number']),
                    'ic_number' => MyKad::format($validated['ic_number']),
                    'gender' => $gender,
                    'nationality' => $validated['nationality'],
                    'state' => $validated['state'],
                    'date_of_birth' => $dob,
                    'level' => $validated['level'] ?? 'Form 5',
                    'school_name' => $validated['school_name'] ?? null,
                    'total_points' => 0,
                    'streak_days' => 1,
                ]);

                // 3. Enroll student in selected subjects
                if (! empty($selectedSubjectNames)) {
                    self::enrollInSubjects($student, $selectedSubjectNames, $validated['level'] ?? null, $feeStructureId);
                }

                // Auto-login
                Auth::login($user);

                return $student;
            });

            // Email the verification link (the student portal stays locked until it is clicked)
            $request->user()?->requireEmailVerification(); // logged in just above

            // Trigger automated email communication (sent synchronously for immediate greeting delivery)
            try {
                EmailAutomationService::trigger(
                    'registration_received',
                    [
                        'user' => $student->user,
                        'student' => $student,
                        'parent_name' => $student->user->name,
                        'student_name' => $student->user->name,
                    ],
                    "student_reg_{$student->id}",
                    true
                );
            } catch (\Throwable $emailErr) {
                Log::warning('[StudentRegistration] Email trigger failed: '.$emailErr->getMessage());
            }

            // Flash masked IC for success page
            session()->flash('reg_ic_masked', Student::maskedIc($validated['ic_number']));

            return redirect()->route('register.student.success', ['id' => $student->id]);
        } catch (\Exception $e) {
            if (app()->environment('testing')) {
                throw $e;
            }
            report($e);

            return redirect()->back()
                ->withInput()
                ->withErrors(['general' => 'Registration failed due to a technical issue. Please try again.']);
        }
    }

    /**
     * Show the success page after student registration.
     */
    public function success(Request $request)
    {
        $id = $request->query('id');
        $student = Student::find($id)?->load('user');

        if (! $student || ! auth()->check() || auth()->id() !== $student->user_id) {
            return redirect()->route('student.dashboard');
        }

        $maskedIc = session('reg_ic_masked');

        return view('auth.register-success-student', compact('student', 'maskedIc'));
    }

    /**
     * Enroll a student in courses corresponding to the given subject names.
     */
    public static function enrollInSubjects(Student $student, array $subjectNames, ?string $level = null, ?int $feeStructureId = null): void
    {
        $defaultTeacher = Teacher::first();

        // Determine education type and stage from level or student
        $effectiveLevel = $level ?: ($student->level ?? null);
        $levels = $effectiveLevel ? array_values(array_filter(array_map('trim', explode(',', $effectiveLevel)))) : [];
        $educationType = null;
        $isLowerSecondary = false;
        $isUpperSecondary = false;

        if ($effectiveLevel) {
            if (str_contains($effectiveLevel, 'Year') || str_contains($effectiveLevel, 'Tahun')) {
                $educationType = 'primary';
            } elseif (str_contains($effectiveLevel, 'Form') || str_contains($effectiveLevel, 'Tingkatan')) {
                $educationType = 'secondary';
                foreach ($levels as $lvl) {
                    if (in_array($lvl, ['Form 1', 'Form 2', 'Form 3'])) {
                        $isLowerSecondary = true;
                    }
                    if (in_array($lvl, ['Form 4', 'Form 5'])) {
                        $isUpperSecondary = true;
                    }
                }
            } elseif (str_contains($effectiveLevel, 'Kindergarten') || str_contains($effectiveLevel, 'Tadika') || str_contains($effectiveLevel, 'Preschool')) {
                $educationType = 'kindergarten';
            }
        }

        foreach ($subjectNames as $subjectName) {
            $subjectName = trim($subjectName);
            if (empty($subjectName)) {
                continue;
            }

            $concatHyphen = DB::connection()->getDriverName() === 'sqlite'
                ? "name || ' - ' || form_year"
                : "CONCAT(name, ' - ', form_year)";
            $concatExpr = DB::connection()->getDriverName() === 'sqlite'
                ? "name || ' (' || form_year || ')'"
                : "CONCAT(name, ' (', form_year, ')')";

            // Match by name, slug, or formatted "Name - Form Year" / "Name (Form Year)"
            $baseQuery = Subject::where('is_active', true)
                ->where(function ($q) use ($subjectName, $concatHyphen, $concatExpr) {
                    $q->where('name', $subjectName)
                        ->orWhere('slug', Str::slug($subjectName))
                        ->orWhere(DB::raw($concatHyphen), $subjectName)
                        ->orWhere(DB::raw($concatExpr), $subjectName);
                });

            // Priority 1: Match on form_year in the student's selected levels (e.g. Form 4, Form 5)
            $subject = null;
            if (! empty($levels)) {
                $exactQuery = (clone $baseQuery)->whereIn('form_year', $levels);
                if ($educationType) {
                    $exactQuery->where('education_type', $educationType);
                }
                $subject = $exactQuery->first();
            }

            // Priority 2: Shared band or stage (e.g. Form 4–5 or Upper Secondary) if no exact form_year matched
            if (! $subject && $effectiveLevel) {
                $stageQuery = clone $baseQuery;
                $stageQuery->where(function ($q) use ($isLowerSecondary, $isUpperSecondary) {
                    if ($isLowerSecondary) {
                        $q->where('form_year', 'Form 1–3')->orWhere('stage', 'Lower Secondary');
                    } elseif ($isUpperSecondary) {
                        $q->where('form_year', 'Form 4–5')->orWhere('stage', 'Upper Secondary');
                    }
                });
                if ($educationType) {
                    $stageQuery->where('education_type', $educationType);
                }
                $subject = $stageQuery->first();
            }

            // Priority 3: Fallback by education_type if specified
            if (! $subject && $educationType) {
                $subject = (clone $baseQuery)->where('education_type', $educationType)->first();
            }

            // Priority 4: Fallback across all active subjects
            if (! $subject) {
                $subject = (clone $baseQuery)->first();
            }

            // Never enrol into another Form / Year: the stage and name fallbacks
            // above take the first match, which put a Form 3 student into
            // Form 1 subjects. Skip instead, and leave a trace for admin.
            // Only for concrete levels ("Form 3", "Year 5"); labels like "SPM" keep the old behaviour.
            $concreteLevels = array_values(array_filter($levels, fn (string $l): bool => preg_match('/^(Form|Year) \d$/', $l) === 1));
            if ($subject && $concreteLevels !== []) {
                $fits = collect($concreteLevels)->contains(fn ($lvl) => $subject->fitsLevel($lvl));
                if (! $fits) {
                    Log::warning("[enrollInSubjects] Skipped \"{$subjectName}\" for student #{$student->id}: matched subject #{$subject->id} is {$subject->form_year}, student is ".implode(', ', $levels).'.');

                    continue;
                }
            }

            if (! $subject) {
                $defaultLevel = ! empty($levels) ? $levels[0] : ($effectiveLevel ?: 'Form 5');
                $subject = Subject::create([
                    'name' => $subjectName,
                    'slug' => Str::slug($subjectName.' '.$defaultLevel) ?: 'subj-'.Str::random(5),
                    'education_type' => $educationType ?: 'secondary',
                    'stage' => $isLowerSecondary ? 'Lower Secondary' : 'Upper Secondary',
                    'form_year' => $defaultLevel,
                    'category' => 'Core',
                    'is_active' => true,
                ]);
            }

            $course = null;
            if ($subject && $subject->form_year) {
                $course = Course::where('subject_id', $subject->id)
                    ->where(function ($q) use ($subject) {
                        $q->where('level', $subject->form_year)
                            ->orWhere('title', 'like', "%{$subject->form_year}%");
                    })
                    ->first();
            }
            if (! $course && ! empty($levels)) {
                $course = Course::where('subject_id', $subject->id)
                    ->where(function ($q) use ($levels) {
                        foreach ($levels as $idx => $lvl) {
                            if ($idx === 0) {
                                $q->where('level', $lvl)->orWhere('title', 'like', "%{$lvl}%");
                            } else {
                                $q->orWhere('level', $lvl)->orWhere('title', 'like', "%{$lvl}%");
                            }
                        }
                    })
                    ->first();
            }
            if (! $course) {
                $course = Course::where('subject_id', $subject->id)->latest('id')->first();
            }
            if (! $course) {
                $course = Course::create([
                    'subject_id' => $subject->id,
                    // teacher_id is nullable — previously fell back to a
                    // hardcoded 1 when no teacher existed yet, which crashed
                    // with a FK violation in any environment where teacher
                    // id 1 doesn't exist (fresh DB, or that teacher deleted).
                    'teacher_id' => $defaultTeacher?->id,
                    'title' => $subject->display_name ?: $subject->name,
                    'description' => 'Comprehensive learning course for '.($subject->display_name ?: $subject->name),
                    'level' => $subject->form_year ?: ($levels[0] ?? ($effectiveLevel ?: 'SPM')),
                    'status' => 'published',
                    'total_lessons' => 12,
                ]);
            }

            $enrollment = Enrollment::firstOrNew(['student_id' => $student->id, 'course_id' => $course->id]);
            if (! $enrollment->exists) {
                $enrollment->status = 'active';
                $enrollment->enrolled_at = now();
                $enrollment->progress_pct = 0;
                $enrollment->completed_lessons = 0;
                $enrollment->save();
            }

            // Auto-assign the subject's diagnostic test if one is configured
            if ($subject->diagnostic_assignment_id) {
                StudentAssignment::firstOrCreate(
                    ['student_id' => $student->id, 'assignment_id' => $subject->diagnostic_assignment_id],
                    ['status' => 'pending']
                );
            }
        }

        // Automatically link all global diagnostic tasks + course assignments to the student
        $student->syncGlobalAndCourseAssignments();

        // Automatically generate tuition fee invoice for the enrolled subjects,
        // except during a free trial (Financials > Gateway & Bank Settings).
        if (InvoiceService::autoInvoicingPaused()) {
            Log::info("Auto-invoice skipped for student #{$student->id}: free trial until ".InvoiceService::freeTrialUntil()?->toDateString().'.');

            return;
        }
        try {
            app(InvoiceService::class)->generateForStudent($student, $feeStructureId);
        } catch (\Exception $e) {
            Log::info("Auto-invoice note for student #{$student->id}: ".$e->getMessage());
        }
    }
}
