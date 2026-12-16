<?php

namespace App\Models;

use App\Enums\StudentAssignmentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property bool|null $is_catch_up Not a column: set by Student\AssignmentService::tasksData()
 *                                  when the task was due before the student enrolled.
 */
class StudentAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'assignment_id',
        'status',
        'score',
        'tahap_kepandaian',
        'answers_json',
        'time_taken_seconds',
        'submitted_at',
        'submission_notes',
        'teacher_feedback',
        'file_path',
        'file_name',
        'graded_file_path',
        'graded_file_name',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'answers_json' => 'array',
        'time_taken_seconds' => 'integer',
        'score' => 'integer',
        'status' => StudentAssignmentStatus::class,
    ];

    /** Statuses of work that has been handed in (PendingReview: a teacher still has to mark part of it). */
    public const HANDED_IN = [
        StudentAssignmentStatus::Submitted,
        StudentAssignmentStatus::Graded,
        StudentAssignmentStatus::PendingReview,
    ];

    public function isHandedIn(): bool
    {
        return in_array($this->status, self::HANDED_IN, true);
    }

    public function getTahapBadgeClass(): string
    {
        return match ($this->tahap_kepandaian) {
            'Cemerlang' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Baik' => 'bg-blue-50 text-blue-700 border-blue-200',
            'Sederhana' => 'bg-amber-50 text-amber-700 border-amber-200',
            'Perlu Bimbingan' => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-gray-100 text-gray-700 border-gray-200',
        };
    }

    public function getTahapDescription(): string
    {
        return match ($this->tahap_kepandaian) {
            'Cemerlang' => 'Tahap Penguasaan Tinggi (Kefahaman & Aplikasi Mantap)',
            'Baik' => 'Tahap Penguasaan Sederhana Tinggi (Kefahaman Baik)',
            'Sederhana' => 'Tahap Penguasaan Asas (Memerlukan Pengukuhan Konsep)',
            'Perlu Bimbingan' => 'Tahap Penguasaan Rendah (Memerlukan Bimbingan Intensif)',
            default => 'Belum Diuji',
        };
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function assignment()
    {
        return $this->belongsTo(Assignment::class);
    }

    /** @return HasOne<StudentAssignmentSubmission, $this> */
    public function interactiveSubmission(): HasOne
    {
        return $this->hasOne(StudentAssignmentSubmission::class, 'student_assignment_id');
    }

    public function getFileUrlAttribute(): ?string
    {
        if (! $this->file_path && ! $this->interactiveSubmission?->final_pdf_path) {
            return null;
        }

        return route('student-assignments.download', $this->id);
    }

    public function getGradedFileUrlAttribute(): ?string
    {
        if (! $this->graded_file_path) {
            return null;
        }

        return route('student-assignments.download-graded', $this->id);
    }
}
