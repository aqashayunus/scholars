<?php

namespace App\Services\Student;

use App\Models\AttendanceCorrectionRequest;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Services\AttendanceService;
use App\Services\StudentAccessRestrictionService;
use Illuminate\Http\Request;

class ClassScheduleService
{
    /**
     * Query builder for all live classes a student is eligible to see and
     * join: the classes of courses the student is enrolled in.
     *
     * Used wherever a single source of truth for "this student's classes"
     * is needed outside this service's own view-model builders (e.g.
     * AttendanceService's stats and join-tracking).
     */
    public static function getStudentLiveClassesQuery(Student $student)
    {
        // Only classes of courses the student is enrolled in. There used to be a
        // second rule giving every class of any course whose subject had the
        // same NAME (any level), so a Year 4 "Bahasa Melayu" student could see
        // and join the Form 5 "Bahasa Melayu" class.
        return LiveClass::whereHas('course.enrollments', function ($eq) use ($student) {
            $eq->where('student_id', $student->id)->whereNotIn('status', Enrollment::ENDED);
        });
    }

    /**
     * Builds the full view-model for the student's Classes/Timetable page.
     */
    public function classesData(Student $student): array
    {
        $liveClasses = LiveClass::whereHas('course', function ($q) use ($student) {
            $q->whereHas('enrollments', fn ($q2) => $q2->where('student_id', $student->id)->whereNotIn('status', Enrollment::ENDED));
        })
            ->with('course.subject', 'teacher.user', 'course.teacher.user')
            ->orderBy('scheduled_at')
            ->get();

        $now = now();
        $weekDays = collect();
        for ($i = 0; $i < 7; $i++) {
            $day = $now->copy()->addDays($i);
            $weekDays->push([
                'date' => $day,
                'label' => $day->format('D'),
                'full' => $day->format('l'),
                'dateStr' => $day->format('d M'),
                'isToday' => $day->isToday(),
                'classes' => $liveClasses->filter(fn ($lc) => $lc->scheduled_at->format('Y-m-d') === $day->format('Y-m-d')
                )->values(),
            ]);
        }

        $upcomingClasses = $liveClasses->filter(fn ($lc) => $lc->scheduled_at->gte($now))->values();
        $pastClasses = $liveClasses->filter(fn ($lc) => $lc->scheduled_at->lt($now))->sortByDesc('scheduled_at')->values();

        // Student's recorded attendances for live classes
        $attendanceMap = StudentAttendance::where('student_id', $student->id)
            ->pluck('status', 'live_class_id');

        // Dynamic Month Attendance Analytics from unified helper
        $attendanceStats = $this->attendanceStats($student);

        // The past-class cards show the student's latest attendance
        // correction request per class (the view crashed without this).
        $correctionRequests = AttendanceCorrectionRequest::where('student_id', $student->id)
            ->whereIn('live_class_id', $pastClasses->pluck('id'))
            ->latest('id')
            ->get();

        return [
            'weekDays' => $weekDays,
            'upcomingClasses' => $upcomingClasses,
            'pastClasses' => $pastClasses,
            'liveClasses' => $liveClasses,
            'attendanceStats' => $attendanceStats,
            'attendanceMap' => $attendanceMap,
            'correctionRequests' => $correctionRequests,
        ];
    }

    /**
     * This month's attendance for the student's dashboard, classes and
     * progress pages. It is the same calculation the parent portal and the
     * teacher use (AttendanceService), so a child's rate is one number
     * everywhere: cancelled classes don't count, and a class the teacher
     * hasn't marked yet is "pending", not missed.
     *
     * @return array<string, int>
     */
    public function attendanceStats(Student $student): array
    {
        return app(AttendanceService::class)->getStudentAttendanceStats($student);
    }

    /**
     * Checks billing restriction + enrollment, then delegates the actual
     * join-attempt recording to AttendanceService. Returns a plain result
     * array (success/error/message/...) — the controller is the only place
     * that turns this into an HTTP response (redirect vs JSON, status code).
     */
    public function authorizeAndJoin(
        Student $student,
        LiveClass $liveClass,
        ?Request $request,
        StudentAccessRestrictionService $restrictionService,
        AttendanceService $attendanceService
    ): array {
        if ($restrictionService->isStudentRestricted($student)) {
            return [
                'success' => false,
                'error' => 'payment_restricted',
                'message' => 'Your academic access is temporarily on hold due to an overdue payment balance. Please settle your invoice to access live classes.',
                'details' => $restrictionService->getRestrictionDetails($student),
            ];
        }

        $isEnrolled = self::getStudentLiveClassesQuery($student)
            ->where('live_classes.id', $liveClass->id)
            ->exists();

        if (! $isEnrolled) {
            return [
                'success' => false,
                'error' => 'not_enrolled',
                'message' => 'You are not enrolled in this live class.',
            ];
        }

        $result = $attendanceService->recordStudentJoin($student, $liveClass, $request);

        if (! $result['success']) {
            return $result;
        }

        $meetingUrl = $result['meeting_url'] ?: $liveClass->meeting_url;

        if (empty($meetingUrl)) {
            return [
                'success' => false,
                'error' => 'missing_url',
                'message' => 'The instructor has not provided a live meeting link for this session yet.',
            ];
        }

        return [
            'success' => true,
            'redirect_url' => $meetingUrl,
            'is_rejoin' => $result['is_rejoin'] ?? false,
        ];
    }

    /**
     * Validates enrollment, then delegates to AttendanceService to create
     * the correction request record.
     */
    public function submitCorrectionRequest(
        Student $student,
        LiveClass $liveClass,
        string $reason,
        string $requestedStatus,
        AttendanceService $attendanceService
    ): array {
        $isEnrolled = self::getStudentLiveClassesQuery($student)
            ->where('live_classes.id', $liveClass->id)
            ->exists();

        if (! $isEnrolled) {
            return ['success' => false, 'message' => 'You are not enrolled in this class.'];
        }

        $req = $attendanceService->submitCorrectionRequest($student, $liveClass, $reason, $requestedStatus);

        return [
            'success' => true,
            'message' => 'Attendance correction request submitted for teacher review.',
            'request' => $req,
        ];
    }
}
