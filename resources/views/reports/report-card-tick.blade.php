<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $student->full_name }} — Report Card</title>
    @php
        $accent = '#1E3A8A';
        $soft = '#EEF2FF';
        $cardTitle = 'Student Report Card';
        $components = app(\App\Services\ResultService::class)->componentsFor((int) $student->school_id);
        $remarks = collect($gradeKey)->pluck('remark', 'grade');
    @endphp
    <style>
        @include('reports._card-base')
        table.grid td.tick { text-align: center; font-size: 12px; color: {{ $accent }}; font-weight: bold; padding-top: 0; padding-bottom: 0; }
        .summary-table { width: 100%; margin-bottom: 12px; }
        .summary-box { border: 1px solid #ccc; padding: 7px 10px; width: 32%; background: {{ $soft }}; }
        .summary-box .label { font-size: 9px; color: #555; text-transform: uppercase; }
        .summary-box .value { font-size: 15px; font-weight: bold; color: {{ $accent }}; }
        .sign-table { width: 100%; margin-top: 14px; }
        .sign-table td { width: 45%; border-top: 1px solid #888; padding-top: 3px; font-size: 9px; color: #555; text-align: center; }
        @include('reports._card-fit')
    </style>
</head>
<body>
    @include('reports._card-top')

    <table class="grid">
        <thead>
            <tr>
                <th>Subject</th>
                @foreach($components as $component)
                    <th class="num">{{ $component['label'] }}<br><span style="font-weight: normal; font-size: 8px;">/{{ $component['weight'] }}</span></th>
                @endforeach
                <th class="num">Total<br><span style="font-weight: normal; font-size: 8px;">/100</span></th>
                <th class="num">Grade</th>
                <th>Remark</th>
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
                    <td class="{{ $failed ? 'fail' : '' }}">{{ $remarks->get($s['grade'] ?? '') ?? ($s['teacher_comment'] ?? '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 4 + count($components) }}">No scores entered for this term yet.</td></tr>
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
                <div class="value">{{ $attendance['attendance_percentage'] ?? '—' }}{{ ($attendance['attendance_percentage'] ?? null) !== null ? '%' : '' }}</div>
            </td>
        </tr>
    </table>

    @if(!empty($traitGroups))
        <div class="section-title">Skills &amp; Behaviour</div>
        <table style="width: 100%; margin-bottom: 4px;">
            <tr>
                @foreach($traitGroups as $heading => $items)
                    <td style="width: 49%; vertical-align: top;">
                        <table class="grid" style="margin-bottom: 0;">
                            <thead>
                                <tr>
                                    <th>{{ $heading }}</th>
                                    @foreach($ratingScale as $value => $label)
                                        <th class="num" style="width: 16px;">{{ $value }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($items as $item)
                                    <tr>
                                        <td>{{ $item['name'] }}</td>
                                        @foreach($ratingScale as $value => $label)
                                            <td class="num tick">{{ $item['rating'] === $value ? '✓' : '' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                    @if(!$loop->last)<td style="width: 2%;"></td>@endif
                @endforeach
            </tr>
        </table>
        <div class="key">
            Rating key:
            @foreach($ratingScale as $value => $label){{ $value }} = {{ $label }}@if(!$loop->last) &middot; @endif @endforeach
        </div>
    @endif

    @if(!empty($gradeKey))
        <div class="key">
            Grading key:
            @foreach($gradeKey as $g){{ $g['grade'] }} ({{ rtrim(rtrim(number_format($g['min'], 1), '0'), '.') }}–{{ rtrim(rtrim(number_format($g['max'], 1), '0'), '.') }}) {{ $g['remark'] }}@if(!$loop->last) &middot; @endif @endforeach
        </div>
    @endif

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

    <table class="sign-table">
        <tr>
            <td style="border-top: 0;"></td>
            <td style="width: 10%; border-top: 0;"></td>
            <td style="border-top: 0; vertical-align: bottom;">@include('reports._signature-image')</td>
        </tr>
        <tr>
            <td>Class Teacher's signature</td>
            <td style="width: 10%; border-top: 0;"></td>
            <td>Principal's signature</td>
        </tr>
    </table>

    <div class="footer">Generated on {{ now()->format('d M Y') }} — {{ $school->name }}</div>
</body>
</html>
