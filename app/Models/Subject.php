<?php

namespace App\Models;

use App\Support\RefNumber;
use App\Support\SubjectDescription;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use HasFactory;

    /**
     * A new subject with no code gets the next running code, KPM-001,
     * KPM-002… (App\Support\RefNumber, counter "subjects"), skipping any
     * code already taken. The admin can type any code instead; a typed
     * KPM-<number> moves the counter past it. Existing codes such as
     * KPM-P4-ENG are kept as they are.
     */
    protected static function booted(): void
    {
        static::saving(function (Subject $subject) {
            $code = trim((string) $subject->code);

            if ($code === '') {
                $subject->code = $subject->exists ? $subject->getOriginal('code') : self::nextAutoCode();

                return;
            }

            $subject->code = $code;
            if ($subject->isDirty('code') && preg_match('/^KPM-0*(\d+)$/i', $code, $m)) {
                RefNumber::claim('subjects', (int) $m[1]);
            }
        });
    }

    public static function nextAutoCode(): string
    {
        do {
            $code = self::autoCode(RefNumber::next('subjects'));
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /** The code the Add Subject form is pre-filled with (not used up until saved). */
    public static function peekAutoCode(): string
    {
        $n = RefNumber::peek('subjects');
        while (static::where('code', self::autoCode($n))->exists()) {
            $n++;
        }

        return self::autoCode($n);
    }

    public static function autoCode(int $n): string
    {
        return sprintf('KPM-%03d', $n);
    }

    protected $fillable = [
        'name',
        'slug',
        'education_type', // kindergarten, primary, secondary
        'stage',          // Preschool, Primary, Lower Secondary, Upper Secondary
        'form_year',      // Preschool, Year 1–6, Form 1–3, Form 4, Form 5, Form 4–5
        'category',       // Core, Elective, Early Development, Skill & Applied, STEM Elective, Humanities Elective, Commerce Elective
        'stream_package', // STEM Pure Science, Commerce & Accounting, Humanities & Arts, STEM Computing, General
        'code',           // KPM curriculum code
        'description',
        'icon',
        'level',          // Legacy/badge field e.g. KSSR, KSSM, SPM, Tadika
        'color',
        'order',
        'is_active',
        'monthly_fee',                 // Admin-configurable monthly fee for this subject (authoritative pricing source)
        'diagnostic_assignment_id',    // FK → assignments.id: the one diagnostic test for this subject
        'diagnostic_duration_minutes', // Admin-configurable test duration (default 20 min)
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order' => 'integer',
        'monthly_fee' => 'decimal:2',
        'diagnostic_assignment_id' => 'integer',
        'diagnostic_duration_minutes' => 'integer',
    ];

    protected $appends = [
        'display_name',
    ];

    // ── Relationships ────────────────────────────────────────────────────────
    public function courses()
    {
        return $this->hasMany(Course::class);
    }

    /**
     * The diagnostic test assignment attached to this subject.
     */
    public function diagnosticTest()
    {
        return $this->belongsTo(Assignment::class, 'diagnostic_assignment_id');
    }

    /**
     * Invoice line items that have this subject (historical records).
     */
    public function invoiceItems()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * Fee structure packages that include this subject.
     */
    public function feeStructures()
    {
        return $this->belongsToMany(FeeStructure::class, 'fee_structure_subjects')
            ->withPivot(['is_required', 'sort_order'])
            ->withTimestamps();
    }

    /**
     * Returns the current monthly fee, or 0 if not configured.
     */
    public function getCurrentFeeAttribute(): float
    {
        return (float) ($this->monthly_fee ?? 0);
    }

    /** @return BelongsToMany<Teacher, $this> */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(Teacher::class, 'teacher_subject');
    }

    /**
     * The teacher a new class of this subject gets by default: the first
     * active teacher assigned to the subject, or null. Never a teacher of
     * another subject.
     */
    public function defaultTeacher(): ?Teacher
    {
        return $this->teachers()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->where(fn ($q) => $q->whereNull('teachers.application_status')
                ->orWhereNotIn('teachers.application_status', Teacher::HIDDEN_STATUSES))
            ->orderBy('teachers.id')
            ->first();
    }

    /** @return HasMany<SubjectTopic, $this> */
    public function topics(): HasMany
    {
        return $this->hasMany(SubjectTopic::class)->orderBy('chapter_number', 'asc');
    }

    public function learningMaterials()
    {
        return $this->hasMany(LearningMaterial::class);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────
    /**
     * Whether this subject has a diagnostic test attached.
     */
    public function hasDiagnosticTest(): bool
    {
        return ! is_null($this->diagnostic_assignment_id);
    }

    /**
     * Effective duration (minutes) — uses subject override, then assignment's time_limit, then 20 min default.
     */
    public function getDiagnosticDurationAttribute(): int
    {
        if ($this->diagnostic_duration_minutes) {
            return $this->diagnostic_duration_minutes;
        }
        if ($this->diagnosticTest && $this->diagnosticTest->time_limit_minutes) {
            return $this->diagnosticTest->time_limit_minutes;
        }

        return 20;
    }

    // ── Query Scopes ─────────────────────────────────────────────────────────
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Subjects that do NOT yet have a diagnostic test assigned.
     */
    public function scopeMissingDiagnostic($query)
    {
        return $query->whereNull('diagnostic_assignment_id');
    }

    /**
     * Subjects that have a diagnostic test assigned.
     */
    public function scopeWithDiagnostic($query)
    {
        return $query->whereNotNull('diagnostic_assignment_id');
    }

    public function scopeKindergarten($query)
    {
        return $query->where('education_type', 'kindergarten');
    }

    public function scopePrimary($query)
    {
        return $query->where('education_type', 'primary');
    }

    public function scopeSecondary($query)
    {
        return $query->where('education_type', 'secondary');
    }

    public function scopeLowerSecondary($query)
    {
        return $query->where('education_type', 'secondary')
            ->where(function ($q) {
                $q->where('stage', 'Lower Secondary')
                    ->orWhere('form_year', 'like', '%Form 1%')
                    ->orWhere('form_year', 'like', '%Form 2%')
                    ->orWhere('form_year', 'like', '%Form 3%')
                    ->orWhere('form_year', 'Form 1–3');
            });
    }

    public function scopeUpperSecondary($query)
    {
        return $query->where('education_type', 'secondary')
            ->where(function ($q) {
                $q->where('stage', 'Upper Secondary')
                    ->orWhere('form_year', 'like', '%Form 4%')
                    ->orWhere('form_year', 'like', '%Form 5%')
                    ->orWhere('form_year', 'Form 4–5');
            });
    }

    public function scopeCore($query)
    {
        return $query->where('category', 'Core');
    }

    public function scopeElective($query)
    {
        return $query->where(function ($q) {
            $q->where('category', 'Elective')
                ->orWhere('category', 'like', '%Elective%');
        });
    }

    public function scopeActiveOffered($query)
    {
        return $query->where('is_active', true)
            ->where('education_type', '!=', 'kindergarten')
            ->whereIn('form_year', [
                'Year 4', 'Year 5', 'Year 6',
                'Form 1', 'Form 2', 'Form 3',
                'Form 4', 'Form 5',
            ]);
    }

    public function scopeByFormYear($query, $formYear)
    {
        return $query->where('form_year', $formYear);
    }

    // ── Accessors & Helpers ──────────────────────────────────────────────────
    public function getDisplayNameAttribute(): string
    {
        $name = (string) ($this->name ?? '');

        return ($this->form_year && $name !== '') ? "{$name} - {$this->form_year}" : $name;
    }

    public function getFullTitleAttribute(): string
    {
        return $this->display_name;
    }

    public function getCurriculumBadgeAttribute(): string
    {
        if ($this->education_type === 'kindergarten') {
            return 'KSPK Prasekolah';
        }
        if ($this->education_type === 'primary') {
            return 'KSSR '.($this->form_year ?? 'Primary');
        }
        if ($this->stage === 'Lower Secondary' || in_array($this->form_year, ['Form 1', 'Form 2', 'Form 3', 'Form 1–3'])) {
            return 'KSSM '.($this->form_year ?? 'Form 1–3');
        }

        return 'KSSM SPM ('.($this->category === 'Core' ? 'Teras' : 'Elektif').')';
    }

    /**
     * Whether this subject belongs to the given level: no form_year, the same
     * one, or a band that covers it ("Form 4–5").
     */
    public function fitsLevel(string $level): bool
    {
        $year = trim((string) $this->form_year);
        if ($year === '' || $year === $level) {
            return true;
        }
        if (preg_match('/^(Form|Year)\s*(\d)\s*[–-]\s*(\d)$/u', $year, $band)
            && preg_match('/^(Form|Year)\s*(\d)$/', $level, $lv)
            && $band[1] === $lv[1]) {
            return (int) $lv[2] >= (int) $band[2] && (int) $lv[2] <= (int) $band[3];
        }

        return false;
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    // ── Public website ───────────────────────────────────────────────────────

    /** Per-subject monthly price for this subject's level (config/pricing.php), or null. */
    public function perSubjectPrice(): ?int
    {
        $year = (string) $this->form_year;
        $index = match (true) {
            str_starts_with($year, 'Year') => 0,
            in_array($year, ['Form 1', 'Form 2', 'Form 3'], true) => 1,
            in_array($year, ['Form 4', 'Form 5'], true) => 2,
            default => null,
        };

        return $index === null ? null : (config('pricing.per_subject')[$index]['price'] ?? null);
    }

    /**
     * What the public subject pop-up shows: real data only. Loads teachers.user
     * when it is not loaded yet.
     *
     * @return array<string, mixed>
     */
    public function publicPreview(): array
    {
        $this->loadMissing('teachers.user');

        $teachers = [];
        foreach ($this->teachers as $t) {
            if ($t->isListedPublicly()) {
                $teachers[] = ['name' => (string) $t->user?->name, 'url' => route('teacher.show', $t->id)];
            }
        }

        return [
            'name' => (string) $this->name,
            'title' => $this->display_name,
            'level' => (string) $this->form_year,
            'track' => str_starts_with((string) $this->form_year, 'Year') ? 'Primary' : 'Secondary',
            'description' => SubjectDescription::summary($this->description),
            'details' => SubjectDescription::details($this->description),
            'price' => $this->perSubjectPrice(),
            'teachers' => $teachers,
            'url' => $this->slug ? route('subject.show', $this) : route('subjects'),
        ];
    }
}
