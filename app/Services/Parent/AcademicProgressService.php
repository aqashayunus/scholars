<?php

namespace App\Services\Parent;

use App\Models\Student;
use App\Services\AttendanceService;
use App\Services\CourseProgressService;
use App\Services\Student\ClassScheduleService;
use Illuminate\Support\Collection;

class AcademicProgressService
{
    /**
     * Compute this-month attendance stats for a given Student.
     * Returns ['total', 'attended', 'absent', 'late', 'pct']
     */
    public function getAttendanceStats(Student $student): array
    {
        return app(AttendanceService::class)->getStudentAttendanceStats($student);
    }

    /**
     * Return per-subject progress for a student from their enrollments.
     * [['subject'=>'Mathematics','emoji'=>'🧮','color'=>'blue','pct'=>78], ...]
     * 'pct' is null for a subject without quizzes: there is nothing to measure yet.
     */
    public function getChildProgress(Student $student): array
    {
        $colorMap = [
            'Mathematics' => 'blue',
            'Science' => 'emerald',
            'English' => 'purple',
            'Bahasa Melayu' => 'amber',
            'Physics' => 'indigo',
            'Chemistry' => 'teal',
            'Biology' => 'green',
            'Sejarah' => 'rose',
            'Geography' => 'orange',
            'Prinsip Perakaunan' => 'emerald',
            'Sains Komputer' => 'blue',
            'Ekonomi' => 'amber',
            'Perniagaan' => 'slate',
        ];

        // One query for all of this student's quiz results across every
        // enrolled course, grouped by course_id, instead of one query per
        // enrollment inside the loop below.
        $quizzesByCourseId = $student->quizResults()
            ->with('quiz:id,course_id')
            ->get()
            ->groupBy(fn ($sq) => $sq->quiz->course_id);

        $enrollments = $student->enrollments;
        $withQuizzes = app(CourseProgressService::class)->coursesWithQuizzes($enrollments->pluck('course_id'));

        $progress = [];
        foreach ($enrollments as $en) {
            $rawName = $en->course->subject->name ?? 'N/A';
            $displayName = $en->course->subject->display_name ?? $rawName;
            $color = $colorMap[$rawName] ?? 'blue';
            $pct = $withQuizzes->has($en->course_id) ? (int) ($en->progress_pct ?? 0) : null;

            // Check if student has taken quizzes in this course
            $quizzes = $quizzesByCourseId->get($en->course_id, collect());
            // The score is in marks (8 of 10), so turn it into a percentage before averaging.
            $quizAvg = $quizzes->isNotEmpty()
                ? (int) round($quizzes->avg(fn ($sq) => $sq->total_questions > 0 ? $sq->score / $sq->total_questions * 100 : 0))
                : null;

            $progress[] = [
                'subject' => $displayName,
                'emoji' => '',
                'color' => $color,
                'pct' => $pct,
                'quiz_avg' => $quizAvg,
                'completed_lessons' => (int) ($en->completed_lessons ?? 0),
            ];
        }

        return $progress;
    }

    /**
     * Average over the subjects that have quizzes (same rule as CourseProgressService::overall()),
     * or null when none has.
     *
     * @param  array<int, array<string, mixed>>  $childProgress  from getChildProgress()
     */
    public function overallProgress(array $childProgress): ?int
    {
        $measured = array_filter(array_column($childProgress, 'pct'), fn ($pct) => $pct !== null);

        return $measured === [] ? null : (int) round(array_sum($measured) / count($measured));
    }

    /**
     * Subjects that need attention: only flag if quizzes indicate struggle
     * (< 70%) or active progress is lagging (< 70% after starting).
     */
    public function needsAttention(array $childProgress): array
    {
        return array_filter($childProgress, function ($s) {
            if ($s['quiz_avg'] !== null) {
                return $s['quiz_avg'] < 70;
            }

            return $s['pct'] !== null && $s['pct'] > 0 && $s['pct'] < 70;
        });
    }

    /**
     * Get upcoming live classes for a student's enrolled courses.
     */
    public function getUpcomingClasses(Student $student, int $limit = 5): Collection
    {
        return ClassScheduleService::getStudentLiveClassesQuery($student)
            ->with('course.subject', 'teacher.user', 'course.teacher.user')
            ->activeOrUpcoming()
            ->orderBy('scheduled_at')
            ->take($limit)
            ->get();
    }

    /**
     * Get past / completed live classes for a student (with attendance status).
     */
    public function getPastClasses(Student $student, int $limit = 10): Collection
    {
        return ClassScheduleService::getStudentLiveClassesQuery($student)
            ->with(['course.subject', 'teacher.user', 'course.teacher.user', 'attendances' => fn ($q) => $q->where('student_id', $student->id)])
            ->completedOrPast()
            ->orderByDesc('scheduled_at')
            ->take($limit)
            ->get();
    }
}
