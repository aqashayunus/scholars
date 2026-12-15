<?php

namespace App\Models;

use App\Enums\StudentStatus;
use App\Support\MyKad;
use App\Support\RefNumber;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @property string|null $ic_masked Masked IC, e.g. "******-**-1234"
 * @property string|null $ic_number Full IC, encrypted at rest (since 2026-11-30; older rows have only the hash)
 * @property int|null $parent_ref_no Parent reference number, OS-P215 → 215 (App\Support\RefNumber)
 */
class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    /**
     * Email verification (2026-12-01) is only for people who sign themselves
     * up: accounts made by admin, by a parent (child accounts) or by imports
     * count as verified unless email_verified_at is set explicitly (null or a date).
     * Self-registration calls requireEmailVerification() right after creating the user.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (! array_key_exists('email_verified_at', $user->getAttributes())) {
                $user->email_verified_at = now();
            }
        });

        // Parents get their own running number (OS-P001…) when they become a parent.
        static::saving(function (User $user) {
            if ($user->role === 'parent' && $user->parent_ref_no === null) {
                $user->parent_ref_no = RefNumber::next('parents');
            }
        });
    }

    /**
     * For now (2026-12-04) only teachers verify by emailed link. Student and parent
     * emails are checked on the registration form instead (RealEmailAddress).
     */
    public function hasVerifiedEmail(): bool
    {
        return $this->role !== 'teacher' || parent::hasVerifiedEmail();
    }

    /** Mark this self-registered account as unverified and email the verification link. */
    public function requireEmailVerification(bool $send = true): void
    {
        $this->forceFill(['email_verified_at' => null])->save();

        if ($send && ! $this->hasVerifiedEmail()) {
            try {
                $this->sendEmailVerificationNotification();
            } catch (Throwable $e) {
                // They can press "Resend" on the verify page; don't fail the registration.
                Log::warning("Verification email to user #{$this->id} failed: ".$e->getMessage());
            }
        }
    }

    protected $fillable = [
        'name', 'email', 'password', 'phone', 'avatar', 'ic_number_hash', 'ic_masked', 'ic_number',
        'nationality_type', 'passport_number', 'address_line_1', 'address_line_2',
        'postcode', 'city', 'state', 'country',
    ];

    /**
     * Interact with the user's name: always store and format as uppercase.
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? mb_strtoupper($value, 'UTF-8') : $value,
            set: fn ($value) => $value ? mb_strtoupper(trim($value), 'UTF-8') : $value,
        );
    }

    // ──────────────────────────────────────────────────
    // IC (MyKad) Helpers
    // ──────────────────────────────────────────────────

    /**
     * Normalise a Malaysian IC string to 12 digits (strip dashes/spaces).
     */
    public static function normaliseIc(string $ic): string
    {
        return preg_replace('/[^0-9]/', '', $ic);
    }

    /**
     * Hash an IC number for secure storage (SHA-256).
     */
    public static function hashIc(string $ic): string
    {
        return hash('sha256', self::normaliseIc($ic));
    }

    /**
     * Store a hashed IC number on this user.
     */
    public function setIcNumber(string $ic): void
    {
        $this->ic_number_hash = self::hashIc($ic);
        $this->ic_masked = Student::maskedIc($ic);
        $this->ic_number = MyKad::format($ic);
    }

    /**
     * Check if the given IC matches the stored hash.
     */
    public function matchesIc(string $ic): bool
    {
        return $this->ic_number_hash && hash_equals($this->ic_number_hash, self::hashIc($ic));
    }

    protected $hidden = [
        'password', 'remember_token', 'ic_number',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'ic_number' => 'encrypted',
        ];
    }

    /**
     * Scope: users explicitly deactivated by admin (is_active = false).
     */
    public function scopeDeactivated($query)
    {
        return $query->where('is_active', false);
    }

    /**
     * Whether this user's account has been admin-deactivated.
     */
    public function isDeactivated(): bool
    {
        return $this->is_active === false;
    }

    /**
     * Comprehensive check whether this account is active.
     * Takes into account users.is_active, student.status, and teacher.application_status.
     */
    public function isAccountActive(): bool
    {
        if ($this->is_active === false) {
            return false;
        }

        if ($this->role === 'student' && $this->studentProfile && $this->studentProfile->status === StudentStatus::Inactive) {
            return false;
        }

        if ($this->role === 'teacher' && $this->teacherProfile && in_array($this->teacherProfile->application_status, ['inactive', 'deactivated'])) {
            return false;
        }

        return true;
    }

    /**
     * Comprehensive check whether this account is inactive or deactivated.
     */
    public function isAccountInactive(): bool
    {
        return ! $this->isAccountActive();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    public function isParent(): bool
    {
        return $this->role === 'parent';
    }

    public function hasRole(string|array ...$roles): bool
    {
        $flattened = collect($roles)->flatten()->all();

        return in_array($this->role, $flattened);
    }

    public function getDashboardRoute(): string
    {
        return match ($this->role) {
            'admin' => 'admin.dashboard',
            'teacher' => 'teacher.dashboard',
            'parent' => 'parent.dashboard',
            default => 'student.dashboard',
        };
    }

    /** A parent's reference code, e.g. "OS-P215", from parent_ref_no (see Teacher::codeFor). */
    public static function parentCodeFor(int $refNo): string
    {
        return sprintf('OS-P%03d', $refNo);
    }

    public function getParentCodeAttribute(): string
    {
        return self::parentCodeFor((int) $this->parent_ref_no);
    }

    public function teacherProfile()
    {
        return $this->hasOne(Teacher::class);
    }

    public function student()
    {
        return $this->hasOne(Student::class);
    }  // alias for studentProfile

    public function studentProfile()
    {
        return $this->hasOne(Student::class);
    }

    /** Legacy: children linked via parent_user_id — kept for backward compatibility */
    public function children()
    {
        return $this->hasMany(Student::class, 'parent_user_id');
    }

    /**
     * Pivot-based: students linked via the parent_student pivot, APPROVED
     * links only. A 'pending' request (waiting for the existing guardian)
     * or a 'denied' one gives no access: this relation gates graded-file
     * downloads, chat monitoring and billing. Link requests themselves are
     * handled on the pivot table directly (ParentLinkRequestController).
     */
    public function studentChildren()
    {
        return $this->belongsToMany(Student::class, 'parent_student', 'parent_user_id', 'student_id')
            ->withPivot('relationship', 'is_primary', 'status')
            ->wherePivot('status', 'active')
            ->withTimestamps();
    }

    /**
     * Authorized children for billing: students linked via parent_student pivot
     * (regardless of is_primary). Used by billing controllers to scope invoice access.
     */
    public function authorizedChildren()
    {
        return $this->studentChildren();
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function blogPosts()
    {
        return $this->hasMany(BlogPost::class);
    }
}
