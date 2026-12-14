<?php

namespace App\Services\Admin;

use App\Models\Teacher;
use App\Models\TeacherClassClaim;
use App\Support\AmountInWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The monthly teacher claim form (PDF) that admin downloads: one teacher,
 * one month, APPROVED claims only, the month taken from the class date
 * (14 Dec 2026, Sisi).
 */
class TeacherClaimFormService
{
    /**
     * The teacher's approved claims for classes held in that month, oldest first.
     *
     * @return Collection<int, TeacherClassClaim>
     */
    public function claims(Teacher $teacher, Carbon $month): Collection
    {
        return TeacherClassClaim::with(['course.subject', 'liveClass'])
            ->where('teacher_id', $teacher->id)
            ->where('status', 'approved')
            // class_date may carry a time, so end at the next month's first day
            // (whereBetween with the last date would drop classes on the 31st).
            ->where('class_date', '>=', $month->copy()->startOfMonth()->toDateString())
            ->where('class_date', '<', $month->copy()->startOfMonth()->addMonth()->toDateString())
            ->orderBy('class_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Every teacher and month that has at least one approved claim, newest
     * month first: the choices in admin's "Download claim form".
     *
     * @return list<array{teacher_id: int, teacher: string, code: string, month: string, label: string, count: int, total: float}>
     */
    public function availableForms(): array
    {
        $rows = TeacherClassClaim::with('teacher.user')
            ->where('status', 'approved')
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
            'claims' => $claims,
            'period' => $month->format('F Y'),
            'periodFrom' => $month->copy()->startOfMonth(),
            'periodTo' => $month->copy()->endOfMonth(),
            'formNumber' => $this->formNumber($teacher, $month),
            'issuedAt' => now(),
            'preparedBy' => auth()->user()?->name,
            'total' => $total,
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
        ];

        $pdf = Pdf::loadView('pdf.teacher-claim-form', $data)
            ->setPaper('a4', 'portrait')
            // Embed only the glyphs used: ~1.4 MB -> well under 200 KB.
            ->setOption('isFontSubsettingEnabled', true);

        // dompdf can't do CSS counter(pages), so draw "Page X of Y" once the
        // page count is known.
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 95, $canvas->get_height() - 35, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.42, 0.45, 0.5]);

        return $pdf;
    }

    private function logoDataUri(): ?string
    {
        $path = resource_path('pdf/logo-horizontal-900.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }
}
