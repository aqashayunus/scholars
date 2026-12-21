<?php

namespace App\Services\Teacher;

use App\Models\Assignment;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Quiz;
use App\Models\StudentAssignment;
use App\Models\StudentAttendance;
use App\Models\StudentQuiz;
use App\Models\Teacher;
use App\Models\TeacherEarning;
use App\Models\TeachingGig;
use App\Services\AttendanceService;
use Illuminate\Support\Collection;

class OverviewService
{
    /** Load the Teacher record for the logged-in user. */
    public function getTeacher(bool $withEnrollments = true): Teacher
    {
        $with = ['courses.subject'];
        if ($withEnrollments) {
            $with[] = 'courses.enrollments.student.user';
            $with[] = 'courses.assignments.results.student.user';
            $with[] = 'courses.quizzes.results.student.user';
        }

        return Teacher::where('user_id', auth()->id())
            ->with($with)
            ->firstOrFail();
    }

    /**
     * Compute this-month attendance stats for all students across the given course IDs.
     * Returns ['total_sessions', 'attended', 'absent', 'late', 'pct']
     */
    public function getAttendanceStats(Collection $courseIds): array
    {
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();

        $records = StudentAttendance::whereHas('liveClass', fn ($q) => $q->whereIn('course_id', $courseIds)
            ->whereBetween('scheduled_at', [$start, $end])
        )->get();

        $total = $records->where('status', '!=', StudentAttendance::STATUS_PENDING)->count();
        $attended = $records->whereIn('status', ['attended', 'late'])->count();
        $absent = $records->where('status', 'absent')->count();
        $late = $records->where('status', 'late')->count();
        $pct = app(AttendanceService::class)->rate($records); // null: nothing marked yet

        return compact('total', 'attended', 'absent', 'late', 'pct');
    }

    /**
     * Build the student data array from real DB data for the students page.
     */
    public function buildStudentData(Teacher $teacher): array
    {
        $studentsData = [];
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();

        $courseIds = $teacher->courses->pluck('id');
        $studentIds = $teacher->courses->flatMap(fn ($c) => $c->enrollments->pluck('student_id'))->unique();

        // Attendance this month, batched per (student_id, course_id) instead of
        // one query per student per course.
        $attByKey = StudentAttendance::whereIn('student_id', $studentIds)
            ->whereHas('liveClass', fn ($q) => $q->whereIn('course_id', $courseIds)->whereBetween('scheduled_at', [$start, $end]))
            ->with('liveClass:id,course_id')
            ->get()
            ->groupBy(fn ($a) => $a->student_id.':'.$a->liveClass->course_id);

        // Task records, batched per (student_id, course_id).
        $tasksByKey = StudentAssignment::whereIn('student_id', $studentIds)
            ->whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with('assignment:id,course_id')
            ->get()
            ->groupBy(fn ($sa) => $sa->student_id.':'.$sa->assignment->course_id);

        // Latest quiz result per (student_id, course_id) — fetch all, ordered
        // newest-first, and keep only the first occurrence of each key.
        $latestQuizByKey = StudentQuiz::whereIn('student_id', $studentIds)
            ->whereHas('quiz', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with('quiz:id,course_id')
            ->latest('completed_at')
            ->get()
            ->unique(fn ($sq) => $sq->student_id.':'.$sq->quiz->course_id)
            ->keyBy(fn ($sq) => $sq->student_id.':'.$sq->quiz->course_id);

        $attendance = app(AttendanceService::class);

        // Progress comes from quizzes (CourseProgressService), so a class without one has none to show.
        $coursesWithProgress = Quiz::whereIn('course_id', $courseIds)->has('questions')->distinct()->pluck('course_id')->flip();

        foreach ($teacher->courses as $course) {
            foreach ($course->enrollments as $enrollment) {
                $student = $enrollment->student;
                $sUser = $student->user;
                $sid = $student->id;

                $courseInfo = ['level' => $course->level, 'subject' => $course->subject->name ?? 'General'];

                if (isset($studentsData[$sid])) {
                    $studentsData[$sid]['courses'][] = $courseInfo;

                    continue;
                }

                $key = $sid.':'.$course->id;

                // Real attendance this month. Null when nothing has been marked yet:
                // that is not 0%, and must not flag the student.
                $attRecords = $attByKey->get($key, collect());
                $attTotal = $attRecords->where('status', '!=', StudentAttendance::STATUS_PENDING)->count();
                $attAttended = $attRecords->whereIn('status', ['attended', 'late'])->count();
                $attPct = $attendance->rate($attRecords);

                // Null when the class has no quizzes: that is not 0%, and must not flag the student.
                $progressPct = $coursesWithProgress->has($course->id) ? (int) ($enrollment->progress_pct ?? 0) : null;

                // Real pending tasks
                $taskRecords = $tasksByKey->get($key, collect());
                $totalTasks = $taskRecords->count();
                $pendingTasks = $taskRecords->where('status', 'pending')->count();

                // Latest quiz score
                $latestQuiz = $latestQuizByKey->get($key);
                $latestScore = $latestQuiz ? $latestQuiz->percent.'%' : '–';
                $latestDate = $latestQuiz ? $latestQuiz->completed_at->format('d M Y') : '–';

                // Determine status
                $category = 'good';
                $status = 'Good';
                if (($attPct !== null && $attPct < 80) || ($progressPct !== null && $progressPct < 60)) {
                    $category = 'attention';
                    $status = 'Needs Attention';
                }
                if ($progressPct !== null && $progressPct < 55) {
                    $category = 'intervention';
                    $status = 'Intervention';
                }
                if ($pendingTasks > 2) {
                    $category = 'catchup';
                    $status = 'Needs Attention';
                }

                // Why the student is flagged, in the words the Monitoring page shows.
                $issues = array_filter([
                    $attPct !== null && $attPct < 80 ? 'Attendance below 80%' : null,
                    $progressPct !== null && $progressPct < 60 ? 'Quiz progress below 60%' : null,
                    $pendingTasks > 2 ? $pendingTasks.' tasks not handed in' : null,
                ]);

                $studentsData[$sid] = [
                    'id' => 'S24'.str_pad($sid, 3, '0', STR_PAD_LEFT),
                    'name' => $sUser->name,
                    'initials' => collect(explode(' ', trim((string) $sUser->name)))->filter()->take(2)
                        ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->join(''),
                    'class' => $course->level,
                    'subject' => $courseInfo['subject'],
                    'courses' => [$courseInfo],
                    'attendance' => $attPct,
                    'attendance_text' => $attPct === null ? 'No attendance yet' : $attPct.'%',
                    // The records behind the attendance percentage (this month) and the task counts.
                    'total_classes' => $attTotal,
                    'attended_count' => $attAttended,
                    'absent_count' => $attRecords->where('status', 'absent')->count(),
                    'total_tasks' => $totalTasks,
                    'completed_tasks' => $totalTasks - $pendingTasks,
                    'pending_tasks' => $pendingTasks,
                    'progress' => $progressPct,
                    'progress_text' => $progressPct === null ? 'No quizzes yet' : $progressPct.'%',
                    'pendingTasks' => $pendingTasks > 0 ? "{$pendingTasks} Pending" : '0 Pending',
                    'latestAssessment' => $latestScore,
                    'latestDate' => $latestDate,
                    'status' => $status,
                    'category' => $category,
                    'issue' => $issues ? implode(', ', $issues) : null,
                    'catchup' => $pendingTasks > 0 ? 'Pending Tasks' : 'None',
                    'intervention' => $category === 'intervention' ? 'Active Support' : 'None',
                    'note' => 'Progress tracked from enrollment data.',
                ];
            }
        }

        return array_values($studentsData);
    }

    public function dashboardData(): array
    {
        $teacher = $this->getTeacher();

        $courses = $teacher->courses;
        $courseIds = $courses->pluck('id');
        // A student in several of the teacher's classes counts once.
        $totalStudents = $courses->flatMap(fn ($c) => $c->enrollments->pluck('student_id'))->unique()->count();

        $todaysClasses = LiveClass::where(function ($q) use ($courseIds, $teacher) {
            $q->taughtBy($teacher, $courseIds);
        })
            ->whereDate('scheduled_at', today())
            ->with('course.subject')
            ->orderBy('scheduled_at')
            ->get();

        $dashboardClasses = $this->dashboardClassItems($todaysClasses, $courseIds->all());

        $upcomingClass = LiveClass::where(function ($q) use ($courseIds, $teacher) {
            $q->taughtBy($teacher, $courseIds);
        })
            ->where('scheduled_at', '>', now())
            ->with('course.subject')
            ->orderBy('scheduled_at')
            ->first();

        $attStats = $this->getAttendanceStats($courseIds);

        $pendingReviews = StudentAssignment::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds)
        )
            ->where('status', 'submitted')
            ->with('assignment.course.subject', 'student.user')
            ->orderByDesc('submitted_at')
            ->take(5)
            ->get();
        $pendingReviewCount = StudentAssignment::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds)
        )->where('status', 'submitted')->count();

        $catchUpStudents = StudentAttendance::where('status', 'absent')
            ->whereHas('liveClass', fn ($q) => $q->whereIn('course_id', $courseIds)
                ->whereBetween('scheduled_at', [now()->startOfMonth(), now()])
            )
            ->with('student.user', 'liveClass.course.subject')
            ->orderByDesc('created_at')
            ->take(5)
            ->get();

        $allStudents = $this->buildStudentData($teacher);
        $attentionStudents = array_filter($allStudents, fn ($s) => $s['category'] !== 'good');

        $performanceBySubject = $courses->map(fn ($c) => [
            'subject' => $c->subject->name ?? 'N/A',
            'avg' => (int) round($c->enrollments->avg('progress_pct') ?? 0),
        ]);

        $openGigsCount = TeachingGig::where('status', 'open')->count();
        $claimedGigs = TeachingGig::where('assigned_teacher_id', $teacher->id)
            ->whereIn('status', ['claimed', 'checked_in'])
            ->orderBy('scheduled_at')
            ->get();

        $recentEarnings = TeacherEarning::where('teacher_id', $teacher->id)
            ->orderByDesc('id')
            ->take(5)
            ->get();

        $announcements = [
            ['date' => now()->subDays(1)->format('d M'), 'text' => 'Olympian Scholars Dispatch: High-demand SPM substitute slots available.'],
            ['date' => now()->subDays(3)->format('d M'), 'text' => 'Monthly Olympian Scholars tutor schedules updated.'],
            ['date' => now()->subDays(5)->format('d M'), 'text' => 'Tutor Verification status: Active & Verified under Olympian Scholars.'],
        ];

        return compact(
            'teacher', 'courses', 'totalStudents', 'todaysClasses', 'dashboardClasses',
            'upcomingClass', 'openGigsCount', 'claimedGigs', 'recentEarnings',
            'attStats', 'pendingReviews', 'pendingReviewCount',
            'catchUpStudents', 'attentionStudents', 'performanceBySubject', 'announcements'
        );
    }

    /**
     * Rows for the dashboard's "Today's Classes" card: today's classes that
     * are not cancelled and have not ended, with the times the card's timer
     * needs. Join opens 15 minutes before the start. For a class on someone
     * else's course (relief / Google Calendar co-host) the button goes straight
     * to the Meet link, since the course workspace is the owner's.
     *
     * @param  Collection<int, LiveClass>  $classes
     * @param  array<int, int>  $ownCourseIds
     * @return list<array<string, mixed>>
     */
    private function dashboardClassItems($classes, array $ownCourseIds): array
    {
        $now = now();
        $items = [];

        foreach ($classes as $class) {
            if ($class->getRawOriginal('status') === 'cancelled') {
                continue;
            }
            $start = $class->scheduled_at;
            $end = $start->copy()->addMinutes((int) ($class->duration_minutes ?: 60));
            if ($now->gte($end)) {
                continue;
            }
            $joinFrom = $start->copy()->subMinutes(15);
            $isLive = $now->gte($start);
            $isStartingSoon = ! $isLive && $now->gte($joinFrom);
            $ownCourse = in_array((int) $class->course_id, array_map('intval', $ownCourseIds), true);

            $items[] = [
                'title' => $class->title,
                'subtitle' => trim(($class->course->subject->name ?? $class->course->title ?? 'Class').' · '.$start->format('g:i A').' – '.$end->format('g:i A')),
                'schedule_text' => $start->format('g:i A'),
                'badge_text' => null,
                'can_join' => $isLive || $isStartingSoon,
                'is_live' => $isLive,
                'is_starting_soon' => $isStartingSoon,
                'join_window_ms' => $joinFrom->getTimestampMs(),
                'start_ms' => $start->getTimestampMs(),
                'end_ms' => $end->getTimestampMs(),
                'course_id' => $ownCourse ? $class->course_id : null,
                'meeting_url' => $class->meeting_url ?: route('teacher.classes'),
            ];
        }

        return $items;
    }

    public function classesData(): array
    {
        $teacher = $this->getTeacher();

        $courseIds = $teacher->courses->pluck('id');
        $attStats = $this->getAttendanceStats($courseIds);

        $upcomingClasses = LiveClass::where(function ($q) use ($courseIds, $teacher) {
            $q->taughtBy($teacher, $courseIds);
        })
            ->where('scheduled_at', '>=', now())
            ->with('course.subject')
            ->orderBy('scheduled_at')
            ->take(10)
            ->get();

        $pastClasses = LiveClass::where(function ($q) use ($courseIds, $teacher) {
            $q->taughtBy($teacher, $courseIds);
        })
            ->where('scheduled_at', '<', now())
            ->with('course.subject')
            ->orderByDesc('scheduled_at')
            ->take(10)
            ->get();

        return compact('teacher', 'attStats', 'upcomingClasses', 'pastClasses');
    }

    public function manageClassData(int $id): array
    {
        $teacher = $this->getTeacher();

        // Who may open the workspace (8 Dec 2026): the Course Catalog teacher,
        // or a teacher assigned to any of its sessions (a relief teacher, the
        // calendar co-host, or a class with no catalog teacher). Before, only
        // the catalog teacher could, so the session's teacher could not mark
        // attendance. A session teacher sees only the sessions they teach.
        $isCourseTeacher = Course::whereKey($id)->where('teacher_id', $teacher->id)->exists();
        $teachesSessions = ! $isCourseTeacher
            && LiveClass::where('course_id', $id)->where('teacher_id', $teacher->id)->exists();

        $course = ($isCourseTeacher || $teachesSessions) ? Course::whereKey($id)->with([
            'subject.topics',
            'learningMaterials',
            'assignments.results',
            'assignments.studentAssignments',
            'enrollments.student.user',
            'liveClasses' => fn ($q) => $q
                ->when(! $isCourseTeacher, fn ($q2) => $q2->where('teacher_id', $teacher->id))
                ->orderBy('scheduled_at', 'asc'),
        ])->first() : null;

        if (! $course) {
            abort(404, 'Class not found or you do not have permission.');
        }

        $now = now();

        // 1. Dynamically identify any active live session currently running for this course:
        // Excludes cancelled or completed sessions; requires valid meeting_url; must be scheduled for today;
        // active window starts 15 minutes before scheduled start time and ends at scheduled end time.
        $liveSession = $course->liveClasses->filter(function ($lc) use ($now) {
            if (in_array($lc->getRawOriginal('status'), ['cancelled', 'completed'])) {
                return false;
            }
            if (empty($lc->meeting_url)) {
                return false;
            }
            if (! $lc->scheduled_at) {
                return false;
            }
            $start = $lc->scheduled_at;
            $duration = (int) ($lc->duration_minutes ?: 60);
            $end = $start->copy()->addMinutes($duration);

            if ($lc->getRawOriginal('status') === 'live') {
                return $start->isToday() && $now->lte($end->copy()->addMinutes(15));
            }

            return $start->isToday() && $now->gte($start->copy()->subMinutes(15)) && $now->lte($end);
        })->sortBy('scheduled_at')->first();

        $isLiveRunning = (bool) $liveSession;

        // 2. Next upcoming live class (fallback to liveSession or next chronologically)
        $nextClass = $liveSession ?? $course->liveClasses->filter(function ($lc) use ($now) {
            if (in_array($lc->getRawOriginal('status'), ['cancelled', 'completed'])) {
                return false;
            }
            if (! $lc->scheduled_at) {
                return false;
            }
            $end = $lc->scheduled_at->copy()->addMinutes($lc->duration_minutes ?: 60);

            return $now->lt($end);
        })->sortBy('scheduled_at')->first() ?? $course->liveClasses->filter(
            fn ($lc) => $lc->getRawOriginal('status') !== 'cancelled'
        )->sortByDesc('scheduled_at')->first();

        // Real attendance stats for this course
        $liveClassIds = $course->liveClasses->pluck('id');
        $attendance = app(AttendanceService::class);
        $attendanceRecords = StudentAttendance::whereIn('live_class_id', $liveClassIds)->get();
        $avgAttendancePct = $attendance->rate($attendanceRecords);

        // Class Progress Average & Below Target Count
        $classAvgProgress = $course->enrollments->count() > 0 ? (int) round($course->enrollments->avg('progress_pct') ?? 0) : 0;
        // Progress comes from quizzes (CourseProgressService): without one, 0% means "not measured".
        $hasProgress = $course->quizzes()->has('questions')->exists();
        $attentionList = $hasProgress
            ? $course->enrollments->filter(fn ($e) => ($e->progress_pct ?? 0) < 60)->sortBy('progress_pct')->values()
            : collect();
        $studentsBelowTarget = $attentionList->count();

        // Each student's own attendance and tasks in this class.
        $attendanceByStudent = $attendanceRecords->groupBy('student_id');
        $rosterStats = $course->enrollments->mapWithKeys(function ($e) use ($course, $attendance, $attendanceByStudent) {
            $results = $course->assignments->map(fn ($a) => [
                'forStudent' => $a->assign_target !== 'selected',
                'result' => $a->studentAssignments->firstWhere('student_id', $e->student_id),
            ])->filter(fn (array $row) => $row['forStudent'] || $row['result'] !== null);

            return [$e->student_id => [
                'attendance' => $attendance->rate($attendanceByStudent->get($e->student_id, collect())),
                'tasks_total' => $results->count(),
                'tasks_done' => $results->filter(fn (array $row) => $row['result'] !== null && $row['result']->isHandedIn())->count(),
            ]];
        });

        // Average marks per topic, from the tasks the teacher has marked.
        $marksByTopic = [];
        foreach ($course->assignments as $assignment) {
            $topic = trim((string) $assignment->topic) ?: 'No topic set';
            $outOf = max(1, (int) ($assignment->total_marks ?: 100));
            foreach ($assignment->studentAssignments->whereNotNull('score') as $result) {
                $marksByTopic[$topic][] = min(100, $result->score / $outOf * 100);
            }
        }
        $topicMarks = collect($marksByTopic)
            ->map(fn (array $marks, string|int $topic) => [
                'topic' => (string) $topic,
                'pct' => (int) round(array_sum($marks) / count($marks)),
                'marked' => count($marks),
            ])
            ->sortBy('pct')->values();

        // Real Subject Topics
        $topics = $course->subject?->topics ?? collect();

        // Eager-load liveClasses with attendances for session tracking
        // Loaded on the sessions already chosen above (a session teacher's own only).
        $course->liveClasses->load('attendances.student.user');

        // The session shown in the Attendance tab (8 Dec 2026):
        // 1. the one the teacher picked in the session switcher (?session_id=,
        //    which used to be ignored, so a past class could never be marked);
        // 2. else the class running now;
        // 3. else one that started in the last 12 hours, so the teacher lands
        //    on the class that just ended rather than the next one;
        // 4. else the next class, then the latest one.
        $pickedId = (int) request()->query('session_id', 0);
        $recentlyEnded = $course->liveClasses->filter(fn ($lc) => $lc->getRawOriginal('status') !== 'cancelled'
            && $lc->scheduled_at->lte($now)
            && $lc->scheduled_at->gte($now->copy()->subHours(12)))
            ->sortByDesc('scheduled_at')->first();

        $activeSession = ($pickedId ? $course->liveClasses->firstWhere('id', $pickedId) : null)
            ?? $liveSession
            ?? $recentlyEnded
            ?? $nextClass
            ?? $course->liveClasses->where('scheduled_at', '<=', now())->sortByDesc('scheduled_at')->first()
            ?? $course->liveClasses->first();

        // Students on the attendance list: those in the class now, plus anyone
        // who already has a record for this session (e.g. a student who has
        // since moved level). Ended or paused students are otherwise left out.
        $sessionStudentIds = $activeSession
            ? $activeSession->attendances->pluck('student_id')->all()
            : [];
        $attendanceEnrollments = $course->enrollments->filter(
            fn ($e) => ! in_array($e->status->value, Enrollment::ENDED, true)
                || in_array($e->student_id, $sessionStudentIds, true)
        )->unique('student_id')->values();

        // Pending and recent correction requests for this course's live classes
        $correctionRequests = AttendanceCorrectionRequest::whereIn('live_class_id', $liveClassIds)
            ->with(['student.user', 'liveClass'])
            ->latest()
            ->get();

        return compact(
            'teacher', 'course', 'nextClass', 'activeSession', 'liveSession', 'isLiveRunning',
            'avgAttendancePct', 'classAvgProgress', 'studentsBelowTarget', 'topics', 'correctionRequests',
            'attendanceEnrollments', 'attentionList', 'hasProgress', 'rosterStats', 'topicMarks'
        );
    }

    public function studentsData(): array
    {
        $teacher = $this->getTeacher();
        $mappedStudents = $this->buildStudentData($teacher);

        return compact('teacher', 'mappedStudents');
    }

    public function monitoringData(): array
    {
        $teacher = $this->getTeacher();

        $courseIds = $teacher->courses->pluck('id');
        $totalStudents = $teacher->courses->sum(fn ($c) => $c->enrollments->count());
        $attStats = $this->getAttendanceStats($courseIds);

        // Per-subject performance
        $performanceBySubject = $teacher->courses->map(function ($c) {
            $totalEnrollments = $c->enrollments->count();
            $taskCount = $c->assignments->count();
            $tasksCompleted = StudentAssignment::whereIn('assignment_id', $c->assignments->pluck('id'))
                ->whereIn('status', ['submitted', 'graded'])
                ->count();
            $totalExpectedTasks = $totalEnrollments * max(1, $taskCount);
            $taskRate = $totalExpectedTasks > 0 ? (int) round(($tasksCompleted / $totalExpectedTasks) * 100) : 0;

            $avgProgress = (int) round($c->enrollments->avg('progress_pct') ?? 0);
            if ($avgProgress === 0 && $taskRate > 0) {
                $avgProgress = $taskRate;
            }

            // Attendance for this course
            $liveClassIds = $c->liveClasses->pluck('id');
            $courseAttPct = app(AttendanceService::class)->rate(StudentAttendance::whereIn('live_class_id', $liveClassIds)->get());

            return [
                'course_id' => $c->id,
                'title' => $c->title,
                'level' => $c->level,
                'subject' => $c->subject->display_name ?? $c->subject->name ?? 'General',
                'avg_progress' => $avgProgress,
                'enrolled' => $totalEnrollments,
                'tasks_count' => $taskCount,
                'att_pct' => $courseAttPct,
            ];
        });

        // All students with real data
        $allStudents = $this->buildStudentData($teacher);

        // Absent students this month
        $catchUpStudents = StudentAttendance::where('status', 'absent')
            ->whereHas('liveClass', fn ($q) => $q->whereIn('course_id', $courseIds)
                ->whereBetween('scheduled_at', [now()->startOfMonth(), now()])
            )
            ->with('student.user', 'liveClass.course.subject')
            ->orderByDesc('created_at')
            ->take(10)
            ->get();

        // Additional stats for monitoring page
        $totalAssessments = Assignment::whereIn('course_id', $courseIds)->count()
            + Quiz::whereIn('course_id', $courseIds)->count();

        $totalSubmissions = StudentAssignment::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->whereIn('status', ['submitted', 'graded'])
            ->count();

        $totalExpectedSubmissions = StudentAssignment::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))->count();
        $tasksCompletedPct = $totalExpectedSubmissions > 0 ? (int) round(($totalSubmissions / $totalExpectedSubmissions) * 100) : null;

        $totalLiveClassesHeld = LiveClass::where(function ($q) use ($courseIds, $teacher) {
            $q->taughtBy($teacher, $courseIds);
        })
            ->where('scheduled_at', '<', now())
            ->where('status', '!=', 'cancelled')
            ->count();

        $attentionStudents = collect($allStudents)->filter(fn ($s) => $s['category'] !== 'good')->values()->all();
        $interventionStudents = collect($allStudents)->filter(fn ($s) => $s['category'] === 'intervention')->values()->all();

        return compact(
            'teacher', 'totalStudents', 'attStats',
            'performanceBySubject', 'allStudents', 'catchUpStudents',
            'totalAssessments', 'tasksCompletedPct', 'totalLiveClassesHeld',
            'attentionStudents', 'interventionStudents'
        );
    }
}
