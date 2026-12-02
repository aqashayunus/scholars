<?php

namespace App\Models;

use App\Support\RefNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int|null $ref_no Reference number, OS-T007 → 7 (App\Support\RefNumber)
 */
class Teacher extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'qualification', 'experience_years', 'bio',
        'teaching_style', 'rating', 'total_students', 'photo', 'specialization',
        'bank_name', 'bank_account_number', 'bank_account_holder',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function courses()
    {
        return $this->hasMany(Course::class);
    }

    public function learningMaterials()
    {
        return $this->hasMany(LearningMaterial::class);
    }

    /** @return BelongsToMany<Subject, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'teacher_subject');
    }

    protected static function booted(): void
    {
        static::creating(function (Teacher $teacher) {
            $teacher->ref_no ??= RefNumber::next('teachers');
        });
    }

    /**
     * Reference codes: teacher "OS-T007", student "OS-S042" (Student::codeFor),
     * parent "OS-P215" (User::parentCodeFor); a course is "OS-012". Each kind
     * has its own running number from 1 (ref_no; see App\Support\RefNumber).
     */
    public static function codeFor(int $refNo): string
    {
        return sprintf('OS-T%03d', $refNo);
    }

    public function getCodeAttribute(): string
    {
        return self::codeFor((int) $this->ref_no);
    }

    public function getNameAttribute()
    {
        return $this->user->name;
    }

    public function getEmailAttribute()
    {
        return $this->user->email;
    }

    public function getStarsAttribute(): string
    {
        $full = floor($this->rating);
        $half = ($this->rating - $full) >= 0.5 ? 1 : 0;
        $empty = 5 - $full - $half;

        return str_repeat('★', $full).str_repeat('⯨', $half).str_repeat('☆', $empty);
    }

    // ── Public website (Our Teachers, teacher profile) ───────────────────────

    /** Statuses that are not shown on the public website. */
    public const HIDDEN_STATUSES = ['inactive', 'deactivated', 'pending', 'rejected'];

    /**
     * @param  Builder<Teacher>  $query
     * @return Builder<Teacher>
     */
    public function scopeListedPublicly(Builder $query): Builder
    {
        return $query->whereHas('user')
            ->where(fn ($q) => $q->whereNull('application_status')->orWhereNotIn('application_status', self::HIDDEN_STATUSES));
    }

    public function isListedPublicly(): bool
    {
        return $this->user !== null && ! in_array($this->application_status, self::HIDDEN_STATUSES, true);
    }

    /** The photo the teacher uploaded in their profile, or null. */
    public function photoUrl(): ?string
    {
        $path = $this->photo ?: $this->user?->avatar;

        return $path ? asset('storage/'.$path) : null;
    }

    /**
     * Subjects taught, without the level suffix ("Mathematics - Form 4" ->
     * "Mathematics"), unique and sorted.
     *
     * @return array<int, string>
     */
    public function publicSubjectNames(): array
    {
        return $this->subjects
            ->map(fn ($s) => trim((string) preg_replace('/\s*[-–]\s*(Form|Year)\s*\d.*$/u', '', (string) $s->name)))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Levels taught: "primary" (Year) and/or "secondary" (Form).
     *
     * @return array<int, string>
     */
    public function publicLevels(): array
    {
        $levels = [];
        foreach ($this->subjects as $s) {
            $year = (string) ($s->form_year ?? '');
            $type = strtolower((string) ($s->education_type ?? ''));
            if (str_starts_with($year, 'Year') || $type === 'primary') {
                $levels['primary'] = true;
            }
            if (str_starts_with($year, 'Form') || $type === 'secondary') {
                $levels['secondary'] = true;
            }
        }

        return array_keys($levels);
    }
}
