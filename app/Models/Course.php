<?php

namespace App\Models;

use App\Support\RefNumber;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property-read Subject|null $subject
 * @property int|null $ref_no Calendar code number, OS-012 → 12 (App\Support\RefNumber)
 */
class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'subject_id', 'teacher_id', 'title', 'description',
        'level', 'price', 'status', 'total_lessons', 'schedule', 'thumbnail',
        'ref_no',
    ];

    protected static function booted(): void
    {
        // The Calendar code is automatic but the admin may type their own
        // number; a typed number moves the counter past it.
        static::saving(function (Course $course) {
            if (empty($course->ref_no)) {
                // Left blank: a new course gets the next number, an existing one keeps its own.
                $course->ref_no = $course->exists ? $course->getOriginal('ref_no') : RefNumber::next('courses');
            } elseif ($course->isDirty('ref_no')) {
                RefNumber::claim('courses', (int) $course->ref_no);
            }
        });
    }

    /**
     * The code the admin types in a Google Calendar event title, e.g.
     * "[OS-012] Mathematics Form 1", so the Calendar sync knows the course.
     * From ref_no (courses numbered from 1), not the database id.
     */
    public function getSyncCodeAttribute(): string
    {
        return sprintf('OS-%03d', $this->ref_no);
    }

    /** The course whose Calendar code number is $refNo ("OS-012" → 12). */
    public static function findByRefNo(int $refNo): ?self
    {
        return static::where('ref_no', $refNo)->first();
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function assignments()
    {
        return $this->hasMany(Assignment::class);
    }

    public function quizzes()
    {
        return $this->hasMany(Quiz::class);
    }

    public function liveClasses()
    {
        return $this->hasMany(LiveClass::class);
    }

    public function learningMaterials()
    {
        return $this->hasMany(LearningMaterial::class);
    }

    public function enrolledStudents()
    {
        return $this->hasManyThrough(Student::class, Enrollment::class, 'course_id', 'id', 'id', 'student_id');
    }
}
