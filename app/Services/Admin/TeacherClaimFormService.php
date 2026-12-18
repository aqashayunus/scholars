<?php

namespace App\Services\Admin;

use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\TeacherClassClaim;
use App\Support\AmountInWords;
use App\Support\ClaimSignature;
use App\Support\MyKad;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

/**
 * The monthly teacher claim form (PDF) that admin downloads: one teacher,
 * one month, approved and paid claims (paid ones stay so the form can be
 * downloaded again after payment), the month taken from the class date
 * (14 Dec 2026, Sisi).
 */
class TeacherClaimFormService
{
    /** The densest layout tried to fit the form on one page (pdf.teacher-claim-form, fit-0 … fit-3). */
    private const MAX_FIT = 3;

    /** Claim statuses that go on the form. */
    public const STATUSES = ['approved', 'paid'];

    /**
     * The teacher's approved and paid claims for classes held in that month,
     * oldest first.
     *
     * @return Collection<int, TeacherClassClaim>
     */
    public function claims(Teacher $teacher, Carbon $month): Collection
    {
        return TeacherClassClaim::with(['course.subject', 'liveClass'])
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', self::STATUSES)
            // class_date may carry a time, so end at the next month's first day
            // (whereBetween with the last date would drop classes on the 31st).
            ->where('class_date', '>=', $month->copy()->startOfMonth()->toDateString())
            ->where('class_date', '<', $month->copy()->startOfMonth()->addMonth()->toDateString())
            ->orderBy('class_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Every teacher and month that has at least one approved or paid claim,
     * newest month first: the choices in admin's "Download claim form".
     *
     * @return list<array{teacher_id: int, teacher: string, code: string, month: string, label: string, count: int, total: float}>
     */
    public function availableForms(): array
    {
        $rows = TeacherClassClaim::with('teacher.user')
            ->whereIn('status', self::STATUSES)
            ->whereNotNull('class_date')
            ->get()
            ->groupBy(fn (TeacherClassClaim $c) => $c->teacher_id.'|'.$c->class_date->format('Y-m'));

        $forms = [];
        foreach ($rows as $group) {
            /** @var TeacherClassClaim $first */
            $first = $group->first();
            $teacher = $first->teacher;
            if (! $teacher) {
                continue;
            }
            $forms[] = [
                'teacher_id' => $teacher->id,
                'teacher' => (string) ($teacher->user->name ?? 'Teacher #'.$teacher->id),
                'code' => $teacher->code,
                'month' => $first->class_date->format('Y-m'),
                'label' => $first->class_date->format('F Y'),
                'count' => $group->count(),
                'total' => (float) $group->sum('amount'),
            ];
        }

        usort($forms, fn ($a, $b) => [$b['month'], $a['teacher']] <=> [$a['month'], $b['teacher']]);

        return $forms;
    }

    /** "TCF-202612-OST-003": one form number per teacher and month, the same on every download. */
    public function formNumber(Teacher $teacher, Carbon $month): string
    {
        return 'TCF-'.$month->format('Ym').'-'.$teacher->code;
    }

    public function filename(Teacher $teacher, Carbon $month): string
    {
        return 'Claim-Form_'.$teacher->code.'_'.$month->format('Y-m').'.pdf';
    }

    /**
     * @param  Collection<int, TeacherClassClaim>  $claims
     */
    public function pdf(Teacher $teacher, Carbon $month, Collection $claims): \Barryvdh\DomPDF\PDF
    {
        $teacher->loadMissing('user');
        $total = (float) $claims->sum('amount');
        $minutes = (int) $claims->sum(fn (TeacherClassClaim $c) => $c->duration_minutes ?: 60);
        $latest = $claims->last();

        $data = [
            'company' => config('company'),
            'logo' => $this->logoDataUri(),
            'teacher' => $teacher,
            'teacherIc' => $this->teacherIc($teacher),
            'claims' => $claims,
            'period' => $month->format('F Y'),
            'periodFrom' => $month->copy()->startOfMonth(),
            'periodTo' => $month->copy()->endOfMonth(),
            'formNumber' => $this->formNumber($teacher, $month),
            'issuedAt' => now(),
            'total' => $total,
            'paidTotal' => (float) $claims->where('status', 'paid')->sum('amount'),
            'totalInWords' => AmountInWords::ringgit($total),
            'totalMinutes' => $minutes,
            // The bank on the latest claim is what the teacher had on file when
            // claiming; fall back to their profile.
            'bank' => [
                'name' => $latest?->bank_name ?: $teacher->bank_name,
                'number' => $latest?->bank_account_number ?: $teacher->bank_account_number,
                'holder' => $latest?->bank_account_holder ?: $teacher->bank_account_holder,
            ],
            'rate' => TeacherClassClaim::RATE_PER_CLASS,
            'signature' => $this->signature($claims),
        ];

        // One page (18 Dec 2026, Sisi): when the claims don't fit, render again
        // a step denser (fit-1 … fit-3 in the view). A very long month can
        // still need a second page.
        foreach (range(0, self::MAX_FIT) as $fit) {
            $pdf = Pdf::loadView('pdf.teacher-claim-form', $data + ['fit' => $fit])
                ->setPaper('a4', 'portrait')
                // Embed only the glyphs used: ~1.4 MB -> well under 200 KB.
                ->setOption('isFontSubsettingEnabled', true);
            $pdf->render();

            if ($pdf->getDomPDF()->getCanvas()->get_page_count() === 1) {
                break;
            }
        }

        // dompdf can't do CSS counter(pages), so draw "Page X of Y" once the
        // page count is known.
        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('Times');
        $canvas->page_text($canvas->get_width() - 92, $canvas->get_height() - 35, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.42, 0.45, 0.5]);

        return $pdf;
    }

    /**
     * The teacher's IC for the form: from their teacher application (where
     * teachers give it), else the encrypted IC on their user account, else
     * the masked IC or passport. Null when nothing is on file.
     */
    public function teacherIc(Teacher $teacher): ?string
    {
        $user = $teacher->user;
        $application = TeacherApplication::query()
            ->whereNotNull('ic_number')->where('ic_number', '!=', '')
            ->where(function ($q) use ($teacher, $user) {
                $q->where('user_id', $teacher->user_id);
                if ($user?->email) {
                    $q->orWhereRaw('LOWER(email) = ?', [strtolower($user->email)]);
                }
            })
            ->latest('id')
            ->first();
        if ($application) {
            return $this->formatIc((string) $application->ic_number);
        }
        if (! $user) {
            return null;
        }

        $raw = $user->getRawOriginal('ic_number');
        if (is_string($raw) && $raw !== '') {
            try {
                return $this->formatIc(Crypt::decryptString($raw));
            } catch (DecryptException) {
                // fall through to the masked IC
            }
        }
        if ($user->ic_masked) {
            return (string) $user->ic_masked;
        }

        return $user->passport_number ? 'Passport '.$user->passport_number : null;
    }

    /**
     * The teacher's digital signature for the form: the one on the most
     * recently signed claim of the month, with when it was signed. Null when
     * none of the month's claims were signed (claims from before 14 Dec 2026).
     *
     * @param  Collection<int, TeacherClassClaim>  $claims
     * @return array{image: string, signed_at: Carbon, signed: int}|null
     */
    private function signature(Collection $claims): ?array
    {
        $signed = $claims->filter(fn (TeacherClassClaim $c) => $c->signed_at && $c->signature_path);
        /** @var TeacherClassClaim|null $latest */
        $latest = $signed->sortBy('signed_at')->last();
        $image = $latest ? ClaimSignature::dataUri($latest->signature_path) : null;
        if (! $latest || ! $image) {
            return null;
        }

        return ['image' => $image, 'signed_at' => Carbon::parse($latest->signed_at), 'signed' => $signed->count()];
    }

    /** "900101145678" -> "900101-14-5678"; anything else (e.g. a passport) as given. */
    private function formatIc(string $ic): string
    {
        return strlen(MyKad::digits($ic)) === 12 ? MyKad::format($ic) : trim($ic);
    }

    private function logoDataUri(): ?string
    {
        $path = resource_path('pdf/logo-horizontal-900.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }
}
