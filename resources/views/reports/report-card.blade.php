<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $student->full_name }} — Report Card</title>
    <style>
        /* Dompdf renders a subset of CSS — keep this simple: no flexbox,
           no CSS grid, table-based layout throughout. */
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1a1a1a; }
        .header { width: 100%; margin-bottom: 16px; border-bottom: 2px solid #1F5C4A; padding-bottom: 10px; }
        .header td { vertical-align: middle; }
        .school-name { font-size: 20px; font-weight: bold; color: #1F5C4A; }
        .school-meta { font-size: 10px; color: #555; }
        .logo { max-height: 60px; }
        .title { text-align: center; font-size: 14px; font-weight: bold; margin: 10px 0; text-transform: uppercase; letter-spacing: 1px; }

        .info-table { width: 100%; margin-bottom: 14px; }
        .info-table td { padding: 2px 0; font-size: 11px; }
        .info-label { color: #555; width: 110px; }

        table.scores { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.scores th, table.scores td { border: 1px solid #ccc; padding: 5px 6px; font-size: 10px; text-align: left; }
        table.scores th { background: #f0f5f3; text-transform: uppercase; font-size: 9px; color: #444; }
        table.scores td.num { text-align: center; }

        .summary-table { width: 100%; margin-top: 6px; margin-bottom: 14px; }
        .summary-box { border: 1px solid #ccc; padding: 8px 10px; width: 32%; }
        .summary-box .label { font-size: 9px; color: #555; text-transform: uppercase; }
        .summary-box .value { font-size: 16px; font-weight: bold; color: #1F5C4A; }

        .draft-banner { text-align: center; color: #b45309; background: #fef3c7; padding: 6px; margin-bottom: 12px; font-size: 10px; font-weight: bold; }

        .remark-box { border: 1px solid #ccc; padding: 8px 10px; margin-bottom: 10px; }
        .remark-box .label { font-size: 9px; color: #555; text-transform: uppercase; margin-bottom: 3px; }
        .remark-box .text { font-size: 11px; line-height: 1.45; }
        .dates-table { width: 100%; margin-bottom: 6px; }
        .dates-table td { padding: 3px 0; font-size: 11px; }
        .footer { margin-top: 30px; font-size: 9px; color: #777; text-align: center; }
        @include('reports._card-fit')
    </style>
</head>
<body>
    @if(!$isApproved ?? false)
        <div class="draft-banner">DRAFT — this term's results have not yet been approved/published</div>
    @endif

    <table class="header">
        <tr>
            <td style="width: 70px;">
                @if($schoolLogoDataUri)
                    <img src="{{ $schoolLogoDataUri }}" class="logo">
                @endif
            </td>
            <td>
                <div class="school-name">{{ $school->name }}</div>
                <div class="school-meta">
                    {{ $school->address }}
                    @if($school->phone) &middot; {{ $school->phone }} @endif
                    @if($school->email) &middot; {{ $school->email }} @endif
                </div>
            </td>
            @if(!empty($studentPhoto))
                <td style="width: 64px; text-align: right;">@include('reports._student-photo')</td>
            @endif
        </tr>
    </table>

    <div class="title">Student Report Card</div>

    <table class="info-table">
        <tr>
            <td class="info-label">Student Name</td>
            <td><strong>{{ $student->full_name }}</strong></td>
            <td class="info-label">Admission No.</td>
            <td>{{ $student->admission_number }}</td>
        </tr>
        <tr>
            <td class="info-label">Class</td>
            <td>{{ $student->schoolClass->full_name }}</td>
            <td class="info-label">Term</td>
            <td>{{ $term->name }} — {{ $term->academicSession->name }}</td>
        </tr>
    </table>

    @php $components = app(\App\Services\ResultService::class)->componentsFor((int) $student->school_id); @endphp
    <table class="scores">
        <thead>
            <tr>
                <th>Subject</th>
                @foreach($components as $component)
                    <th class="num">{{ $component['label'] }}<br><span style="font-weight: normal; font-size: 8px;">/{{ $component['weight'] }}</span></th>
                @endforeach
                <th class="num">Total</th>
                <th class="num">Grade</th>
                <th class="num">Position</th>
                <th>Teacher's Comment</th>
            </tr>
        </thead>
        <tbody>
            @forelse($result['subjects'] as $s)
                @php $failed = \App\Services\ReportTraitService::isFailGrade($s['grade'] ?? null); @endphp
                <tr>
                    <td>{{ $s['subject_name'] }}</td>
                    @foreach($components as $component)
                        <td class="num">{{ ($s[$component['key']]['score'] ?? null) === null ? '—' : $s[$component['key']]['weighted'] }}</td>
                    @endforeach
                    <td class="num{{ $failed ? ' fail' : '' }}"><strong>{{ $s['total_score'] }}</strong></td>
                    <td class="num{{ $failed ? ' fail' : '' }}">{{ $s['grade'] ?? '—' }}</td>
                    <td class="num">{{ $s['position_in_subject'] ?? '—' }} / {{ $s['class_size'] ?? '—' }}</td>
                    <td>{{ $s['teacher_comment'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 5 + count($components) }}">No scores entered for this term yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="summary-table">
        <tr>
            <td class="summary-box">
                <div class="label">Grand Total</div>
                <div class="value">{{ $result['grand_total'] ?? '—' }}</div>
            </td>
            <td style="width: 10px;"></td>
            <td class="summary-box">
                <div class="label">Class Position</div>
                <div class="value">{{ $result['overall_position'] ?? '—' }} / {{ $result['class_size'] ?? '—' }}</div>
            </td>
            <td style="width: 10px;"></td>
            <td class="summary-box">
                <div class="label">Attendance</div>
                <div class="value">
                    {{ $attendance['attendance_percentage'] ?? '—' }}{{ $attendance['attendance_percentage'] !== null ? '%' : '' }}
                </div>
            </td>
        </tr>
    </table>

    @include('reports._traits-table')

    @if(!empty($principalComment))
        <div class="remark-box">
            <div class="label">Principal's Remark</div>
            <div class="text">{{ $principalComment }}</div>
        </div>
    @endif

    @php
        // "School closes" is the date the principal set; if none was set, the term's own end date.
        $closingDate = $term->closing_date ?? $term->end_date;
    @endphp
    <table class="dates-table">
        <tr>
            <td class="info-label">School closes</td>
            <td><strong>{{ $closingDate ? $closingDate->format('l, d F Y') : '—' }}</strong></td>
            <td class="info-label">Next term begins</td>
            <td><strong>{{ $term->next_term_begins ? $term->next_term_begins->format('l, d F Y') : 'To be announced' }}</strong></td>
        </tr>
    </table>

    @include('reports._signature-block')

    <div class="footer">
        Generated on {{ now()->format('d M Y') }} — {{ $school->name }}
    </div>
</body>
</html>
