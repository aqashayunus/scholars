@php
    /** @var \App\Models\Teacher $teacher */
    /** @var \Illuminate\Support\Collection<int, \App\Models\TeacherClassClaim> $claims */
    $navy = '#1d3866';
    $gold = '#b8862f';
    $hours = intdiv($totalMinutes, 60);
    $mins = $totalMinutes % 60;
    $duration = fn (int $m) => ($m >= 60 ? intdiv($m, 60).'h' : '').($m % 60 ? ' '.($m % 60).'m' : '');
    $dash = '—';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Teacher Claim Form {{ $formNumber }}</title>
<style>
    /* Fits on one page (18 Dec 2026, Sisi): tight spacing, one line per claim. */
    @page { margin: 11mm 13mm 15mm 13mm; }
    * { box-sizing: border-box; }
    /* Times throughout for a formal document (14 Dec 2026, Sisi). */
    body { font-family: 'Times', 'Times New Roman', serif; font-size: 9.5pt; color: #1f2937; line-height: 1.25; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }

    .footer { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 8pt; color: #6b7280; border-top: 0.6pt solid #d1d5db; padding-top: 2mm; font-style: italic; }

    .company-name { font-size: 12pt; font-weight: bold; color: {{ $navy }}; letter-spacing: 0.6pt; }
    .company-line { font-size: 8pt; color: #4b5563; line-height: 1.2; }
    .rule-navy { height: 2pt; background: {{ $navy }}; margin-top: 2.5mm; }
    .rule-gold { height: 0.9pt; background: {{ $gold }}; margin-top: 0.8mm; }

    .title { font-size: 16pt; font-weight: bold; color: {{ $navy }}; letter-spacing: 1.2pt; }
    .subtitle { font-size: 9pt; color: {{ $gold }}; letter-spacing: 2pt; font-weight: bold; }

    .meta td { padding: 0.7mm 2.5mm; font-size: 9pt; border-bottom: 0.5pt solid #e5e7eb; }
    .meta td.k { color: #6b7280; width: 40%; }
    .meta td.v { font-weight: bold; color: #111827; text-align: right; }

    .panel-head { background: {{ $navy }}; color: #fff; font-weight: bold; font-size: 8.5pt; letter-spacing: 1.2pt; padding: 1.1mm 2.5mm; text-transform: uppercase; }
    .panel td.k { color: #6b7280; padding: 0.7mm 2.5mm; width: 34%; white-space: nowrap; border-bottom: 0.5pt solid #eef0f3; font-size: 9pt; }
    .panel td.v { color: #111827; padding: 0.7mm 2.5mm; border-bottom: 0.5pt solid #eef0f3; font-weight: bold; font-size: 9pt; }
    .panel { border: 0.6pt solid #d1d5db; }

    .items th { background: {{ $navy }}; color: #fff; font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; padding: 1.3mm 2mm; text-align: left; white-space: nowrap; }
    .items td { padding: 1mm 2mm; border-bottom: 0.5pt solid #e5e7eb; font-size: 9pt; line-height: 1.15; }
    /* Long months: TeacherClaimFormService renders again a step denser
       (fit-1 … fit-3) until the form fits on one page. */
    .fit-1 .items td { padding: 0.55mm 2mm; font-size: 8.4pt; }
    .fit-2 .items td, .fit-3 .items td { padding: 0.25mm 1.6mm; font-size: 7.8pt; line-height: 1.1; }
    .fit-2 .panel td.k, .fit-2 .panel td.v, .fit-3 .panel td.k, .fit-3 .panel td.v,
    .fit-2 .meta td, .fit-3 .meta td, .fit-2 .totals td, .fit-3 .totals td { padding-top: 0.4mm; padding-bottom: 0.4mm; }
    .fit-3 .items td { padding: 0.1mm 1.4mm; font-size: 7.3pt; }
    .fit-3 .items th { padding: 0.8mm 1.4mm; }
    .fit-3 .sign-line { height: 9mm; }
    .fit-3 .lead-in { display: none; }
    .fit-3 .declaration { font-size: 8pt; line-height: 1.15; }
    .fit-3 .sign-field { padding-top: 0.6mm; }
    .fit-3 .rule-navy { margin-top: 1.5mm; }
    .fit-3 .section-title { margin-bottom: 1mm; }
    .fit-3 .words { padding: 1.2mm 3mm; }
    .items tr.alt td { background: #f5f7fb; }
    .items .num { text-align: right; white-space: nowrap; }
    .items td.nw { white-space: nowrap; }
    .items .c { text-align: center; }
    .muted { color: #6b7280; font-size: 8.6pt; font-style: italic; }
    .code { letter-spacing: 0.3pt; }

    .totals td { padding: 0.8mm 2.5mm; font-size: 9pt; border-bottom: 0.5pt solid #e5e7eb; }
    .totals td.k { color: #4b5563; white-space: nowrap; }
    .totals td.v { text-align: right; font-weight: bold; white-space: nowrap; }
    .totals tr.grand td { background: {{ $navy }}; color: #fff; font-size: 10.5pt; font-weight: bold; border-bottom: none; }
    .totals tr.grand td.v { color: #fff; }

    .words { border-left: 2.2pt solid {{ $gold }}; background: #fbf7ef; padding: 2mm 3mm; font-size: 9pt; }
    .words .lbl { color: {{ $gold }}; font-size: 8pt; font-weight: bold; letter-spacing: 1.4pt; text-transform: uppercase; }

    .section-title { font-size: 9.5pt; font-weight: bold; color: {{ $navy }}; letter-spacing: 1.4pt; text-transform: uppercase; border-bottom: 0.8pt solid {{ $gold }}; padding-bottom: 0.8mm; margin-bottom: 1.5mm; }
    .declaration { font-size: 8.8pt; color: #374151; text-align: justify; margin: 0; }
    .sign-box td { padding: 0 3mm 0 0; }
    .sign-line { border-bottom: 0.6pt solid #374151; height: 11mm; position: relative; }
    .sign-cap { font-size: 8.6pt; color: #6b7280; padding-top: 1mm; font-style: italic; }
    .sign-field { font-size: 8.8pt; color: #374151; padding-top: 1.2mm; }
    .office { border: 0.6pt solid #d1d5db; background: #fafafa; }
    .office-head { background: #eef1f6; color: {{ $navy }}; font-weight: bold; font-size: 9pt; letter-spacing: 1.2pt; padding: 1.6mm 2.5mm; text-transform: uppercase; border-bottom: 0.6pt solid #d1d5db; }
    .status-paid { color: #166534; font-weight: bold; }
    .keep { page-break-inside: avoid; }
    .sign-spacer { height: 62mm; page-break-inside: avoid; }
    .sign-block { position: absolute; left: 0; right: 0; bottom: 2mm; }
    .fit-3 .sign-spacer { height: 54mm; }
</style>
</head>
<body class="fit-{{ $fit ?? 0 }}">

<div class="footer">
    <table>
        <tr>
            <td>{{ $company['name'] }} &middot; Teacher Claim Form {{ $formNumber }} &middot; Computer-generated on {{ $issuedAt->format('d M Y, g:i A') }}</td>
            <td style="width:22mm;">{{-- "Page X of Y" is drawn here by TeacherClaimFormService --}}</td>
        </tr>
    </table>
</div>

{{-- ── Letterhead ── --}}
<table>
    <tr>
        <td style="width:36%; vertical-align:middle;">
            @if($logo)
                <img src="{{ $logo }}" alt="{{ $company['name'] }}" style="width:50mm;">
            @else
                <div class="company-name">{{ $company['name'] }}</div>
            @endif
        </td>
        <td style="width:64%; text-align:right; vertical-align:middle;">
            <div class="company-name">{{ strtoupper($company['name']) }}</div>
            <div class="company-line">Tuition &amp; Learning Centre by Olympia Education</div>
            @php
                $legalName = trim((string) ($company['legal_name'] ?? ''));
                $regNo = trim((string) ($company['registration_no'] ?? ''));
                // "Name Sdn Bhd (SSM Reg. No. X)", or just "SSM Reg. No. X" / the name alone.
                $registered = match (true) {
                    $legalName !== '' && $regNo !== '' => $legalName.' (SSM Reg. No. '.$regNo.')',
                    $regNo !== '' => 'SSM Reg. No. '.$regNo,
                    default => $legalName,
                };
            @endphp
            @if($registered !== '')
                <div class="company-line" style="color:#111827;">{{ $registered }}</div>
            @endif
            <div class="company-line">{{ $company['address'] }}</div>
            <div class="company-line">Tel: {{ $company['phone'] }} &nbsp;&middot;&nbsp; Email: {{ $company['email'] }}</div>
        </td>
    </tr>
</table>
<div class="rule-navy"></div>
<div class="rule-gold"></div>

{{-- ── Title + form details ── --}}
<table style="margin-top:2.5mm;">
    <tr>
        <td style="width:55%; vertical-align:bottom;">
            <div class="subtitle">TEACHER PAYMENT</div>
            <div class="title">CLASS FEE CLAIM FORM</div>
            <div class="muted lead-in" style="margin-top:1mm;">Monthly statement of approved and paid class fee claims</div>
        </td>
        <td style="width:45%;">
            <table class="meta">
                <tr><td class="k">Form No.</td><td class="v code">{{ $formNumber }}</td></tr>
                <tr><td class="k">Claim Period</td><td class="v">{{ $period }}</td></tr>
                <tr><td class="k">Classes Held</td><td class="v">{{ $periodFrom->format('d M Y') }} &ndash; {{ $periodTo->format('d M Y') }}</td></tr>
                <tr><td class="k">Date Issued</td><td class="v">{{ $issuedAt->format('d M Y') }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- ── Claimant + payment details ── --}}
<table style="margin-top:3mm;">
    <tr>
        <td style="width:50%; padding-right:2.5mm;">
            <table class="panel">
                <tr><td colspan="2" class="panel-head">Claimant Details</td></tr>
                <tr><td class="k">Teacher Name</td><td class="v">{{ $teacher->user?->name ?? $dash }}</td></tr>
                <tr><td class="k">IC No.</td><td class="v code">{{ $teacherIc ?: $dash }}</td></tr>
                <tr><td class="k">Teacher Code</td><td class="v code">{{ $teacher->code }}</td></tr>
                <tr><td class="k">Contact</td><td class="v" style="font-weight:normal;">{{ collect([$teacher->user?->email, $teacher->user?->phone])->filter()->implode(' · ') ?: $dash }}</td></tr>
            </table>
        </td>
        <td style="width:50%; padding-left:2.5mm;">
            <table class="panel">
                <tr><td colspan="2" class="panel-head">Payment Details &middot; Bank Transfer</td></tr>
                <tr><td class="k">Bank</td><td class="v">{{ $bank['name'] ?: $dash }}</td></tr>
                <tr><td class="k">Account No.</td><td class="v code">{{ $bank['number'] ?: $dash }}</td></tr>
                <tr><td class="k">Account Holder</td><td class="v">{{ $bank['holder'] ?: $dash }}</td></tr>
                <tr><td class="k">Paid / Total</td><td class="v" style="font-weight:normal;">{{ $claims->where('status', 'paid')->count() }} of {{ $claims->count() }} {{ \Illuminate\Support\Str::plural('claim', $claims->count()) }} paid</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- ── Claim lines ── --}}
<div class="section-title" style="margin-top:3.5mm;">Claim Details</div>
<table class="items">
    <thead>
        <tr>
            <th class="c" style="width:5%;">No.</th>
            <th style="width:16%;">Class Date</th>
            <th style="width:14%;">Claim Ref.</th>
            <th>Course / Class</th>
            <th class="c" style="width:8%;">Time</th>
            <th style="width:17%;">Status</th>
            <th class="num" style="width:8%;">RM</th>
        </tr>
    </thead>
    <tbody>
        @foreach($claims as $i => $claim)
            @php
                $code = $claim->course?->sync_code;
                $subject = $claim->subject_name ?: ($claim->course?->subject?->name ?? '');
            @endphp
            <tr class="{{ $loop->even ? 'alt' : '' }}">
                <td class="c">{{ $loop->iteration }}</td>
                <td style="white-space:nowrap;">{{ $claim->class_date?->format('D, d M Y') ?? $dash }}</td>
                <td class="code" style="white-space:nowrap;">{{ $claim->claim_number }}</td>
                <td>
                    @php
                        $title = $claim->class_title ?: ($claim->liveClass?->title ?? 'Class Session');
                        // The subject only when the title doesn't already name it
                        $detail = trim(($code ? $code.' · ' : '').($subject !== '' && ! str_contains($title, $subject) ? $subject : ''), ' ·');
                    @endphp
                    <strong>{{ $title }}</strong>@if($detail !== '')<span class="muted"> &middot; {{ $detail }}</span>@endif
                </td>
                <td class="c nw">{{ trim($duration($claim->duration_minutes ?: 60)) }}</td>
                <td class="nw">
                    @if($claim->status === 'paid')
                        <span class="status-paid">Paid</span>@if($claim->paid_at)<span class="muted"> {{ $claim->paid_at->format('d M Y') }}</span>@endif
                    @else
                        Approved
                    @endif
                </td>
                <td class="num">{{ number_format((float) $claim->amount, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- ── Totals ── --}}
<table class="keep" style="margin-top:3mm;">
    <tr>
        <td style="width:52%; padding-right:5mm; vertical-align:bottom;">
            <div class="words">
                <div class="lbl">{{ $paidTotal > 0 ? 'Total Claimed in Words' : 'Amount in Words' }}</div>
                <div style="margin-top:0.8mm; font-weight:bold; color:#111827;">{{ $totalInWords }}</div>
                <div class="muted" style="margin-top:0.8mm;">Rate: RM {{ number_format($rate, 2) }} per class</div>
            </div>
        </td>
        <td style="width:48%;">
            <table class="totals">
                <tr><td class="k">Classes &middot; Teaching Time</td><td class="v">{{ $claims->count() }} &middot; {{ $hours }}h {{ str_pad((string) $mins, 2, '0', STR_PAD_LEFT) }}m</td></tr>
                @if($paidTotal > 0)
                    {{-- Some claims are already paid: show what's left to pay. --}}
                    <tr><td class="k">Total Claimed</td><td class="v">RM {{ number_format($total, 2) }}</td></tr>
                    <tr><td class="k">Less: Already Paid</td><td class="v" style="font-weight:normal;">(RM {{ number_format($paidTotal, 2) }})</td></tr>
                    <tr class="grand"><td class="k" style="color:#fff;">BALANCE PAYABLE</td><td class="v">RM {{ number_format($total - $paidTotal, 2) }}</td></tr>
                @else
                    <tr class="grand"><td class="k" style="color:#fff;">TOTAL PAYABLE</td><td class="v">RM {{ number_format($total, 2) }}</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

{{-- ── Declaration + signatures: claimant, verified by and approved by on one line, at the
     bottom of the page (18 Dec 2026, Sisi). dompdf can't push a block down, so the block is
     placed at the bottom and an empty space of the same height keeps the claims above it
     (and makes the form move to a denser step, or a second page, when they don't fit). --}}
<div class="sign-spacer"></div>
<div class="sign-block">
    <div class="section-title">Claimant Declaration</div>
    <p class="declaration">
        I hereby declare that the classes listed above were conducted by me on the dates stated, that this claim has not been
        submitted before, and that the information given in this form is true and correct. I understand that any false
        claim may result in the claim being withdrawn and further action being taken by {{ $company['name'] }}.
    </p>

    <table class="sign-box" style="margin-top:1.5mm;">
        <tr>
            <td style="width:33.3%; padding-right:4mm;">
                <div class="sign-line">
                    @if($signature)
                        {{-- Drawn once by the teacher in Scholars and applied when each claim was submitted --}}
                        <img src="{{ $signature['image'] }}" alt="Signature" style="position:absolute; left:1mm; bottom:0.5mm; height:10.5mm; max-width:52mm;">
                    @endif
                </div>
                <div class="sign-cap">Claimant{{ $signature ? ' · digitally signed' : '' }}</div>
                <div class="sign-field">Name: <strong>{{ $teacher->user?->name ?? '' }}</strong></div>
                <div class="sign-field">Date: {!! $signature ? '<strong>'.e($signature['signed_at']->format('d M Y, g:i A')).'</strong>' : '____________________' !!}</div>
                @if($signature && $signature['signed'] < $claims->count())
                    <div class="muted">({{ $signature['signed'] }} of {{ $claims->count() }} claims signed digitally)</div>
                @endif
            </td>
            @foreach(['Verified by', 'Approved by'] as $role)
                <td style="width:33.3%; padding:0 2mm 0 4mm;">
                    <div class="sign-line"></div>
                    <div class="sign-cap">{{ $role }}</div>
                    <div class="sign-field">Name: ____________________</div>
                    <div class="sign-field">Date: ____________________</div>
                </td>
            @endforeach
        </tr>
    </table>

    <table class="office" style="margin-top:2.5mm;">
        <tr>
            <td style="padding:1.5mm 3mm; font-size:8.8pt; width:50%;"><strong style="color:{{ $navy }};">Office use</strong> &middot; Payment Reference: ____________________</td>
            <td style="padding:1.5mm 3mm; font-size:8.8pt; width:50%;">Date Paid: ____________________</td>
        </tr>
    </table>
</div>

</body>
</html>
