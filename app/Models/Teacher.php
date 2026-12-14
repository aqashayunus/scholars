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
 * @property string|null $institution School / institution, shown with the qualification
 * @property string|null $teaching_levels Comma-separated, from TEACHING_LEVELS (or free text from an import)
 */
class Teacher extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'qualification', 'institution', 'experience_years', 'bio', 'teaching_levels',
        'teaching_style', 'rating', 'total_students', 'photo', 'specialization',
        'bank_name', 'bank_account_number', 'bank_account_holder',
        'signature_path', 'signature_updated_at',
    ];

    /** The drawn claim signature is a private file: never send its path to the browser. */
    protected $hidden = ['signature_path'];

    protected $casts = [
        'signature_updated_at' => 'datetime',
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

    /** The teaching levels a teacher can pick: the same as on the Apply to Teach form. */
    public const TEACHING_LEVELS = ['Primary School (Year 4–6)', 'Lower Secondary (Form 1–3)', 'Upper Secondary (Form 4–5)'];

    /** @return array<int, string> */
    public function teachingLevelList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->teaching_levels))));
    }

    /** "B.Ed (TESL) — UPSI": the qualification with the institution, or null when neither is filled in. */
    public function publicQualification(): ?string
    {
        $text = trim(implode(' — ', array_filter([trim((string) $this->qualification), trim((string) $this->institution)])));

        return $text === '' ? null : $text;
    }

    /**
     * Subjects taught, without the level suffix ("Mathematics - Form 4" ->
     * "Mathematics"), unique and sorted.
     *
     * @return array<int, string>
     */
    public function publicSubjectNames(): array
    {
        // Subjects admin assigned; until then, the ones the teacher lists in their profile.
        $names = $this->subjects->isNotEmpty()
            ? $this->subjects->map(fn ($s) => (string) $s->name)
            : collect(preg_split('/\s*[,;\/]\s*/u', (string) $this->specialization) ?: []);

        return $names
            ->map(fn ($n) => trim((string) preg_replace('/\s*[-–]\s*(Form|Year)\s*\d.*$/u', '', str_replace('*', '', $n))))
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
        // The levels the teacher chose in their profile count too.
        $own = strtolower((string) $this->teaching_levels);
        if (str_contains($own, 'primary') || str_contains($own, 'year')) {
            $levels['primary'] = true;
        }
        if (str_contains($own, 'secondary') || str_contains($own, 'form') || str_contains($own, 'spm')) {
            $levels['secondary'] = true;
        }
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
