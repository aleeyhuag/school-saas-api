<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $student->full_name }} — Report Card</title>
    @php
        $accent = '#C2410C';
        $soft = '#FFF7ED';
        $softColor = $soft;
        $cardTitle = 'Progress Report';
        $remarks = collect($gradeKey)->pluck('remark', 'grade');
    @endphp
    <style>
        @include('reports._card-base')
        .grade-pill { font-weight: bold; color: {{ $accent }}; font-size: 12px; text-align: center; }
        .attendance-box { border: 1px solid #ccc; background: {{ $soft }}; padding: 7px 10px; margin-bottom: 12px; }
        .attendance-box .label { font-size: 9px; color: #555; text-transform: uppercase; }
        .attendance-box .value { font-size: 15px; font-weight: bold; color: {{ $accent }}; }
        @include('reports._card-fit')
    </style>
</head>
<body>
    @include('reports._card-top')

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 32%;">Subject</th>
                <th class="num" style="width: 60px;">Grade</th>
                <th>Comment</th>
            </tr>
        </thead>
        <tbody>
            @forelse($result['subjects'] as $s)
                @php $failed = \App\Services\ReportTraitService::isFailGrade($s['grade'] ?? null); @endphp
                <tr>
                    <td>{{ $s['subject_name'] }}</td>
                    <td class="grade-pill{{ $failed ? ' fail' : '' }}">{{ $s['grade'] ?? '—' }}</td>
                    <td>{{ !empty($s['teacher_comment']) ? $s['teacher_comment'] : ($remarks->get($s['grade'] ?? '') ?? '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No results entered for this term yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('reports._traits-table')

    <table style="width: 100%; margin-bottom: 10px;">
        <tr>
            <td class="attendance-box" style="width: 32%;">
                <div class="label">Attendance</div>
                <div class="value">{{ $attendance['attendance_percentage'] ?? '—' }}{{ ($attendance['attendance_percentage'] ?? null) !== null ? '%' : '' }}</div>
            </td>
            <td></td>
        </tr>
    </table>

    @if(!empty($principalComment))
        <div class="remark-box">
            <div class="label">Principal's Remark</div>
            <div class="text">{{ $principalComment }}</div>
        </div>
    @endif

    @php $closingDate = $term->closing_date ?? $term->end_date; @endphp
    <table class="dates-table">
        <tr>
            <td class="info-label">School closes</td>
            <td><strong>{{ $closingDate ? $closingDate->format('l, d F Y') : '—' }}</strong></td>
            <td class="info-label">Next term begins</td>
            <td><strong>{{ $term->next_term_begins ? $term->next_term_begins->format('l, d F Y') : 'To be announced' }}</strong></td>
        </tr>
    </table>

    @include('reports._signature-block')

    <div class="footer">Generated on {{ now()->format('d M Y') }} — {{ $school->name }}</div>
</body>
</html>
