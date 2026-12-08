<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    use HasFactory;

    protected $fillable = ['student_id', 'course_id', 'progress_pct', 'completed_lessons', 'enrolled_at'];

    protected $casts = ['enrolled_at' => 'datetime', 'status' => EnrollmentStatus::class];

    /**
     * Statuses that no longer give the class: Completed (the class ended, e.g. after
     * a level change or a new school year) and Dropped (the family is paused).
     *
     * @var list<string>
     */
    public const ENDED = ['completed', 'dropped'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
