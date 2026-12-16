<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherClassClaim extends Model
{
    use HasFactory;

    /** Fixed fee per completed class (8 Dec 2026, Sisi). */
    public const RATE_PER_CLASS = 30.00;

    /** Payout receipts show bank details, so they stay off the public disk. */
    public const PAYMENT_PROOF_DISK = 'local';

    protected $fillable = [
        'claim_number',
        'teacher_id',
        'live_class_id',
        'course_id',
        'subject_name',
        'class_title',
        'class_date',
        'duration_minutes',
        'rate_per_class',
        'amount',
        'teacher_notes',
        'proof_attachment_path',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'signature_path',
        'signed_at',
        'signed_ip',
        'status',
        'admin_notes',
        'approved_by',
        'approved_at',
        'paid_at',
        'payment_method',
        'payment_reference',
        'payment_proof_path',
    ];

    protected $casts = [
        'class_date' => 'date',
        'duration_minutes' => 'integer',
        'rate_per_class' => 'decimal:2',
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
        'signed_at' => 'datetime',
    ];

    /** Private file paths and the signer's IP stay out of JSON sent to pages. */
    protected $hidden = ['signature_path', 'signed_ip', 'payment_proof_path'];

    /**
     * What the teacher agrees to when signing a claim (14 Dec 2026, Sisi).
     * Shown above the Submit button and recorded with signed_at.
     */
    public const DECLARATION = 'I declare that I conducted this class on the date stated, that I have not claimed it before, '
        .'and that the information in this claim is true and correct. I understand that a false claim may be withdrawn '
        .'and further action taken. I sign this claim with my saved signature.';

    /** @return BelongsTo<Teacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /** @return BelongsTo<LiveClass, $this> */
    public function liveClass(): BelongsTo
    {
        return $this->belongsTo(LiveClass::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public static function generateClaimNumber(): string
    {
        $prefix = 'CLM-'.date('Ym').'-';
        $latest = static::where('claim_number', 'LIKE', $prefix.'%')
            ->orderByDesc('id')
            ->first();

        if ($latest && preg_match('/'.preg_quote($prefix, '/').'(\d+)/', $latest->claim_number, $matches)) {
            $num = intval($matches[1]) + 1;
        } else {
            $num = 1;
        }

        return $prefix.str_pad((string) $num, 4, '0', STR_PAD_LEFT);
    }
}
