<?php

namespace App\Models;

use App\Enums\LiveClassStatus;
use App\Observers\LiveClassGoogleObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[ObservedBy([LiveClassGoogleObserver::class])]
class LiveClass extends Model
{
    /**
     * Classes a teacher teaches: the ones assigned to them (teacher_id, e.g.
     * a relief teacher or the Google Calendar co-host), plus their own
     * courses' classes that have no teacher assigned. A class assigned to
     * another teacher is that teacher's only.
     *
     * @param  Builder<LiveClass>  $query
     * @param  iterable<int>|Collection<int, int>  $courseIds  the teacher's own course ids
     * @return Builder<LiveClass>
     */
    public function scopeTaughtBy(Builder $query, Teacher $teacher, iterable $courseIds): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('teacher_id', $teacher->id)
            ->orWhere(fn (Builder $q) => $q->whereNull('teacher_id')->whereIn('course_id', $courseIds)));
    }

    protected $fillable = [
        'course_id',
        'teacher_id',
        'education_level',
        'target_age',
        'topic',
        'subtopic',
        'title',
        'scheduled_at',
        'duration_minutes',
        'meeting_url',
        'status',
        'is_rescheduled',
        'original_scheduled_at',
        'reschedule_reason',
        'rescheduled_by',
        'google_event_id',
        'google_synced_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'google_synced_at' => 'datetime',
        'original_scheduled_at' => 'datetime',
        'duration_minutes' => 'integer',
        'is_rescheduled' => 'boolean',
    ];

    protected static function booted()
    {
        static::saving(function ($liveClass) {
            $liveClass->status = $liveClass->computed_status;
        });
    }

    public function getComputedStatusAttribute(): string
    {
        // Manual overrides ('live' via updateMeetingUrl; 'cancelled') must
        // survive the saving() hook's recomputation below, or the next save
        // silently discards them back to a time-based value.
        $current = $this->attributes['status'] ?? null;
        if ($current === 'cancelled') {
            return 'cancelled';
        }
        if ($current === 'live') {
            return 'live';
        }

        if (! $this->scheduled_at) {
            return 'upcoming';
        }
        $start = $this->scheduled_at instanceof Carbon ? $this->scheduled_at : Carbon::parse($this->scheduled_at);
        $minutes = (int) ($this->duration_minutes ?: 60);
        $end = $start->copy()->addMinutes($minutes);
        $now = now();

        if ($now->lt($start)) {
            return 'upcoming';
        } elseif ($now->between($start, $end)) {
            return 'live';
        } else {
            return 'completed';
        }
    }

    /**
     * Status is computed live from scheduled_at/duration (see
     * getComputedStatusAttribute()), not a simple stored value — this
     * accessor wraps that raw string in the LiveClassStatus enum so callers
     * get the same type-safe comparison behavior as every other status
     * field. The underlying DB column still stores the raw string (written
     * by the saving() hook below via computed_status), since MySQL's native
     * enum column needs a string, not a PHP enum instance.
     */
    public function getStatusAttribute($value): LiveClassStatus
    {
        if (! $this->scheduled_at) {
            return LiveClassStatus::tryFrom($value ?? 'upcoming') ?? LiveClassStatus::Upcoming;
        }

        return LiveClassStatus::from($this->computed_status);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Teacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /**
     * Who teaches this class, for students and parents: the teacher assigned
     * to it (e.g. a relief teacher), else the course's teacher. Same rule as
     * the timetable. Eager load 'teacher.user' and 'course.teacher.user'.
     */
    public function teacherName(): ?string
    {
        return $this->teacher?->user->name ?? $this->course?->teacher?->user->name;
    }

    public function rescheduler()
    {
        return $this->belongsTo(User::class, 'rescheduled_by');
    }

    public function attendances()
    {
        return $this->hasMany(StudentAttendance::class);
    }

    public function attendanceEvents()
    {
        return $this->hasMany(AttendanceEvent::class);
    }

    public function attendanceCorrectionRequests()
    {
        return $this->hasMany(AttendanceCorrectionRequest::class);
    }

    public function getAssignedTeacherAttribute()
    {
        return $this->teacher ?? $this->course?->teacher;
    }

    /**
     * Scope a query to only include classes that are currently live or upcoming.
     */
    public function scopeActiveOrUpcoming($query)
    {
        $now = now();
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $endExpr = $isSqlite
            ? "datetime(scheduled_at, '+' || COALESCE(duration_minutes, 60) || ' minutes')"
            : 'DATE_ADD(scheduled_at, INTERVAL COALESCE(duration_minutes, 60) MINUTE)';

        return $query->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($now, $endExpr) {
                $q->where('status', 'live')
                    ->orWhere('scheduled_at', '>=', $now)
                    ->orWhereRaw("{$endExpr} >= ?", [$now]);
            });
    }

    /**
     * Scope a query to only include classes that are completed or whose scheduled duration has passed.
     */
    public function scopeCompletedOrPast($query)
    {
        $now = now();
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $endExpr = $isSqlite
            ? "datetime(scheduled_at, '+' || COALESCE(duration_minutes, 60) || ' minutes')"
            : 'DATE_ADD(scheduled_at, INTERVAL COALESCE(duration_minutes, 60) MINUTE)';

        return $query->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($now, $endExpr) {
                $q->where('status', 'completed')
                    ->orWhere(function ($sub) use ($now, $endExpr) {
                        $sub->where('status', '!=', 'live')
                            ->whereRaw("{$endExpr} < ?", [$now]);
                    });
            });
    }

    public function isOngoingOrUpcoming(): bool
    {
        if ($this->status === LiveClassStatus::Cancelled) {
            return false;
        }
        if ($this->status === LiveClassStatus::Live) {
            return true;
        }
        if (! $this->scheduled_at) {
            return true;
        }
        $end = $this->scheduled_at->copy()->addMinutes($this->duration_minutes ?: 60);

        return $end->gte(now());
    }

    public function isPastOrCompleted(): bool
    {
        if ($this->status === LiveClassStatus::Completed) {
            return true;
        }
        if ($this->status === LiveClassStatus::Live) {
            return false;
        }
        if (! $this->scheduled_at) {
            return false;
        }
        $end = $this->scheduled_at->copy()->addMinutes($this->duration_minutes ?: 60);

        return $end->lt(now());
    }
}
