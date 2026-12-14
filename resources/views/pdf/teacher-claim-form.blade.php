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
    @page { margin: 16mm 15mm 20mm 15mm; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; color: #1f2937; line-height: 1.35; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }

    .footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7pt; color: #6b7280; border-top: 0.6pt solid #d1d5db; padding-top: 2mm; }

    .company-name { font-size: 11pt; font-weight: bold; color: {{ $navy }}; letter-spacing: 0.3pt; }
    .company-line { font-size: 7.8pt; color: #4b5563; }
    .rule-navy { height: 2.2pt; background: {{ $navy }}; margin-top: 4mm; }
    .rule-gold { height: 0.9pt; background: {{ $gold }}; margin-top: 0.8mm; }

    .title { font-size: 15pt; font-weight: bold; color: {{ $navy }}; letter-spacing: 1pt; }
    .subtitle { font-size: 8pt; color: {{ $gold }}; letter-spacing: 1.6pt; font-weight: bold; }

    .meta td { padding: 1.3mm 2.5mm; font-size: 8pt; border-bottom: 0.5pt solid #e5e7eb; }
    .meta td.k { color: #6b7280; width: 40%; }
    .meta td.v { font-weight: bold; color: #111827; text-align: right; }

    .panel-head { background: {{ $navy }}; color: #fff; font-weight: bold; font-size: 8pt; letter-spacing: 0.8pt; padding: 1.8mm 2.5mm; text-transform: uppercase; }
    .panel td.k { color: #6b7280; padding: 1.4mm 2.5mm; width: 34%; white-space: nowrap; border-bottom: 0.5pt solid #eef0f3; }
    .panel td.v { color: #111827; padding: 1.4mm 2.5mm; border-bottom: 0.5pt solid #eef0f3; font-weight: bold; }
    .panel { border: 0.6pt solid #d1d5db; }

    .items th { background: {{ $navy }}; color: #fff; font-size: 7.6pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4pt; padding: 2mm 2mm; text-align: left; }
    .items td { padding: 1.3mm 2mm; border-bottom: 0.5pt solid #e5e7eb; font-size: 8pt; line-height: 1.25; }
    .items tr.alt td { background: #f5f7fb; }
    .items .num { text-align: right; white-space: nowrap; }
    .items .c { text-align: center; }
    .muted { color: #6b7280; font-size: 7.4pt; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 7.6pt; }

    .totals td { padding: 1.7mm 2.5mm; font-size: 8.2pt; border-bottom: 0.5pt solid #e5e7eb; }
    .totals td.k { color: #4b5563; }
    .totals td.v { text-align: right; font-weight: bold; }
    .totals tr.grand td { background: {{ $navy }}; color: #fff; font-size: 9.6pt; font-weight: bold; border-bottom: none; }
    .totals tr.grand td.v { color: #fff; }

    .words { border-left: 2.2pt solid {{ $gold }}; background: #fbf7ef; padding: 2.5mm 3mm; font-size: 8pt; }
    .words .lbl { color: {{ $gold }}; font-size: 7pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; }

    .section-title { font-size: 8.4pt; font-weight: bold; color: {{ $navy }}; letter-spacing: 1pt; text-transform: uppercase; border-bottom: 0.8pt solid {{ $gold }}; padding-bottom: 1mm; margin-bottom: 2mm; }
    .declaration { font-size: 8pt; color: #374151; text-align: justify; }
    .sign-box td { padding: 0 3mm 0 0; }
    .sign-line { border-bottom: 0.6pt solid #374151; height: 13mm; }
    .sign-cap { font-size: 7.4pt; color: #6b7280; padding-top: 1mm; }
    .sign-field { font-size: 7.6pt; color: #374151; padding-top: 1.6mm; }
    .office { border: 0.6pt solid #d1d5db; background: #fafafa; }
    .office-head { background: #eef1f6; color: {{ $navy }}; font-weight: bold; font-size: 7.8pt; letter-spacing: 0.8pt; padding: 1.6mm 2.5mm; text-transform: uppercase; border-bottom: 0.6pt solid #d1d5db; }
    .keep { page-break-inside: avoid; }
</style>
</head>
<body>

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
        <td style="width:46%; vertical-align:middle;">
            @if($logo)
                <img src="{{ $logo }}" alt="{{ $company['name'] }}" style="width:72mm;">
            @else
                <div class="company-name">{{ $company['name'] }}</div>
            @endif
        </td>
        <td style="width:54%; text-align:right; vertical-align:middle;">
            <div class="company-name">{{ strtoupper($company['name']) }}</div>
            <div class="company-line">Tuition &amp; Learning Centre by Olympia Education</div>
            <div class="company-line">{{ $company['address'] }}</div>
            <div class="company-line">Tel: {{ $company['phone'] }} &nbsp;&middot;&nbsp; Email: {{ $company['email'] }}</div>
        </td>
    </tr>
</table>
<div class="rule-navy"></div>
<div class="rule-gold"></div>

{{-- ── Title + form details ── --}}
<table style="margin-top:4mm;">
    <tr>
        <td style="width:55%; vertical-align:bottom;">
            <div class="subtitle">TEACHER PAYMENT</div>
            <div class="title">CLASS FEE CLAIM FORM</div>
            <div class="muted" style="margin-top:1mm;">Monthly statement of approved class fee claims</div>
        </td>
        <td style="width:45%;">
            <table class="meta">
                <tr><td class="k">Form No.</td><td class="v mono">{{ $formNumber }}</td></tr>
                <tr><td class="k">Claim Period</td><td class="v">{{ $period }}</td></tr>
                <tr><td class="k">Classes Held</td><td class="v">{{ $periodFrom->format('d M Y') }} &ndash; {{ $periodTo->format('d M Y') }}</td></tr>
                <tr><td class="k">Date Issued</td><td class="v">{{ $issuedAt->format('d M Y') }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- ── Claimant + payment details ── --}}
<table style="margin-top:4mm;">
    <tr>
        <td style="width:50%; padding-right:2.5mm;">
            <table class="panel">
                <tr><td colspan="2" class="panel-head">Claimant Details</td></tr>
                <tr><td class="k">Teacher Name</td><td class="v">{{ $teacher->user?->name ?? $dash }}</td></tr>
                <tr><td class="k">Teacher Code</td><td class="v mono">{{ $teacher->code }}</td></tr>
                <tr><td class="k">Email</td><td class="v" style="font-weight:normal;">{{ $teacher->user?->email ?? $dash }}</td></tr>
                <tr><td class="k">Phone</td><td class="v" style="font-weight:normal;">{{ $teacher->user?->phone ?: $dash }}</td></tr>
            </table>
        </td>
        <td style="width:50%; padding-left:2.5mm;">
            <table class="panel">
                <tr><td colspan="2" class="panel-head">Payment Details</td></tr>
                <tr><td class="k">Bank</td><td class="v">{{ $bank['name'] ?: $dash }}</td></tr>
                <tr><td class="k">Account No.</td><td class="v mono">{{ $bank['number'] ?: $dash }}</td></tr>
                <tr><td class="k">Account Holder</td><td class="v">{{ $bank['holder'] ?: $dash }}</td></tr>
                <tr><td class="k">Payment Method</td><td class="v" style="font-weight:normal;">Bank Transfer</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- ── Claim lines ── --}}
<div class="section-title" style="margin-top:5mm;">Claim Details</div>
<table class="items">
    <thead>
        <tr>
            <th class="c" style="width:6%;">No.</th>
            <th style="width:13%;">Class Date</th>
            <th style="width:17%;">Claim Ref.</th>
            <th>Course / Class</th>
            <th class="c" style="width:10%;">Duration</th>
            <th class="num" style="width:14%;">Amount (RM)</th>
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
                <td style="white-space:nowrap;">{{ $claim->class_date?->format('d M Y') ?? $dash }}<br><span class="muted">{{ $claim->class_date?->format('l') }}</span></td>
                <td class="mono">{{ $claim->claim_number }}</td>
                <td>
                    <strong>{{ $claim->class_title ?: ($claim->liveClass?->title ?? 'Class Session') }}</strong><br>
                    <span class="muted">{{ trim(($code ? $code.' · ' : '').$subject, ' ·') ?: $dash }}</span>
                </td>
                <td class="c">{{ trim($duration($claim->duration_minutes ?: 60)) }}</td>
                <td class="num">{{ number_format((float) $claim->amount, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- ── Totals ── --}}
<table class="keep" style="margin-top:4mm;">
    <tr>
        <td style="width:55%; padding-right:5mm; vertical-align:bottom;">
            <div class="words">
                <div class="lbl">Amount in Words</div>
                <div style="margin-top:0.8mm; font-weight:bold; color:#111827;">{{ $totalInWords }}</div>
            </div>
        </td>
        <td style="width:45%;">
            <table class="totals">
                <tr><td class="k">Number of Classes</td><td class="v">{{ $claims->count() }}</td></tr>
                <tr><td class="k">Total Teaching Time</td><td class="v">{{ $hours }}h {{ str_pad((string) $mins, 2, '0', STR_PAD_LEFT) }}m</td></tr>
                <tr><td class="k">Rate</td><td class="v" style="font-weight:normal;">RM {{ number_format($rate, 2) }} per class</td></tr>
                <tr class="grand"><td class="k" style="color:#fff;">TOTAL PAYABLE</td><td class="v">RM {{ number_format($total, 2) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- ── Declaration + signatures ── --}}
<div class="keep" style="margin-top:8mm;">
    <div class="section-title">Claimant Declaration</div>
    <p class="declaration">
        I hereby declare that the classes listed above were conducted by me on the dates stated, that this claim has not been
        submitted before, and that the information given in this form is true and correct. I understand that any false
        claim may result in the claim being withdrawn and further action being taken by {{ $company['name'] }}.
    </p>
    <table class="sign-box" style="margin-top:3mm; width:60%;">
        <tr>
            <td style="width:100%;">
                <div class="sign-line"></div>
                <div class="sign-cap">Claimant's Signature</div>
                <div class="sign-field">Name: <strong>{{ $teacher->user?->name ?? '' }}</strong></div>
                <div class="sign-field">Date: ______________________</div>
            </td>
        </tr>
    </table>
</div>

<div class="keep office" style="margin-top:7mm;">
    <div class="office-head">For Office Use Only</div>
    <table style="margin:3mm 0 3mm 0;">
        <tr>
            @foreach(['Prepared by', 'Verified by', 'Approved by'] as $role)
                <td style="width:33.3%; padding:0 3mm;">
                    <div class="sign-line" style="height:11mm;"></div>
                    <div class="sign-cap">{{ $role }}</div>
                    <div class="sign-field">Name: {!! $role === 'Prepared by' && $preparedBy ? '<strong>'.e($preparedBy).'</strong>' : '____________________' !!}</div>
                    <div class="sign-field">Date: ____________________</div>
                </td>
            @endforeach
        </tr>
    </table>
    <table style="border-top:0.6pt solid #d1d5db;">
        <tr>
            <td style="padding:2mm 3mm; font-size:7.6pt; width:50%;">Payment Reference: ____________________________</td>
            <td style="padding:2mm 3mm; font-size:7.6pt; width:50%;">Date Paid: ____________________________</td>
        </tr>
    </table>
</div>

</body>
</html>
