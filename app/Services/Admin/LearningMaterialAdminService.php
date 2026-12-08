<?php

namespace App\Services\Admin;

use App\Models\LearningMaterial;
use App\Models\Subject;
use Illuminate\Support\Facades\Storage;

/**
 * Admin > Curriculum & Classes > Learning Materials (8 Dec 2026): every file a
 * teacher uploaded, with who uploaded it, for which class, and the file details.
 * Read-only; the file opens through the existing materials.download route,
 * which already lets admins download any material.
 */
class LearningMaterialAdminService
{
    /**
     * @return array{rows: list<array<string, mixed>>, total: int, thisWeek: int, teacherCount: int, missingFiles: int}
     */
    public function listing(): array
    {
        $materials = LearningMaterial::with(['teacher.user', 'course', 'subject', 'topicItem'])
            ->latest('id')
            ->get();

        // The class's subject (Course::subject is untyped, so load subjects by id).
        $subjects = Subject::whereIn('id', $materials->pluck('course.subject_id')->filter()->unique()->values())
            ->get()->keyBy('id');

        $disk = Storage::disk('public');
        $rows = [];
        foreach ($materials as $m) {
            $course = $m->course;
            $subject = ($course ? $subjects->get($course->subject_id) : null) ?? $m->subject;
            $hasFile = $m->file_path && $disk->exists($m->file_path);
            $teacherUser = $m->teacher ? $m->teacher->user : null;

            $rows[] = [
                'id' => $m->id,
                'title' => (string) $m->title,
                'type' => (string) ($m->type ?: 'Material'),
                'topic' => (string) ($m->topicItem->title ?? ($m->topic ?: 'General')),
                'description' => (string) ($m->description ?? ''),
                'teacher' => (string) ($teacherUser->name ?? 'Unknown teacher'),
                'teacher_email' => (string) ($teacherUser->email ?? ''),
                'course' => (string) ($course->title ?? '—'),
                'subject' => (string) ($subject ? ($subject->display_name ?? $subject->name) : '—'),
                'level' => (string) (($subject ? $subject->form_year : null) ?: ($course->level ?? '')),
                'file_name' => (string) ($m->file_name ?: basename((string) $m->file_path)),
                'file_type' => strtoupper((string) ($m->file_type ?: pathinfo((string) $m->file_path, PATHINFO_EXTENSION))),
                'file_size' => $m->file_size ? $m->formatted_size : '—',
                'has_file' => $hasFile,
                'visibility' => (string) ($m->visibility ?: 'all'),
                'status' => (string) ($m->status ?: 'Published'),
                'uploaded_at' => $m->created_at,
                'edited_at' => $m->updated_at && $m->created_at && $m->updated_at->gt($m->created_at->copy()->addMinute()) ? $m->updated_at : null,
                'download_url' => route('materials.download', $m->id),
            ];
        }

        return [
            'rows' => $rows,
            'total' => count($rows),
            'thisWeek' => $materials->filter(fn (LearningMaterial $m) => $m->created_at && $m->created_at->gte(now()->subDays(7)))->count(),
            'teacherCount' => $materials->pluck('teacher_id')->filter()->unique()->count(),
            'missingFiles' => count(array_filter($rows, fn (array $r) => ! $r['has_file'])),
        ];
    }
}
