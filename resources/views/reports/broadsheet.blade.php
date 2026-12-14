<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $class->full_name }} — Broadsheet</title>
    @php
        $n = $subjectNames->count();
        $fs = $n > 16 ? 6.5 : ($n > 11 ? 7.5 : 9);
    @endphp
    <style>
        @page { margin: 22px 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: {{ $fs }}px; color: #1a1a1a; }
        .title { font-size: 15px; font-weight: bold; color: #1F5C4A; }
        .meta { font-size: 9px; color: #555; margin-bottom: 8px; }
        .draft { color: #b45309; font-weight: bold; }
        table.sheet { width: 100%; border-collapse: collapse; }
        table.sheet th, table.sheet td { border: 1px solid #bbb; padding: 3px 2px; text-align: center; }
        table.sheet th { background: #f0f5f3; font-size: {{ $fs }}px; }
        table.sheet td.name { text-align: left; padding-left: 4px; white-space: nowrap; }
        table.sheet tr.avg td { background: #f7f7f7; font-weight: bold; }
        .strong { font-weight: bold; }
        .fail { color: #B91C1C; font-weight: bold; }
        .footer { margin-top: 8px; font-size: 8px; color: #777; }
    </style>
</head>
<body>
    <div class="title">{{ $school->name }} — Class Broadsheet</div>
    <div class="meta">
        {{ $class->full_name }} &middot; {{ $term->name }} ({{ $term->academicSession->name }})
        @if(!$approved) &middot; <span class="draft">DRAFT — results not yet published</span> @endif
    </div>

    <table class="sheet">
        <thead>
            <tr>
                <th style="width: 18px;">S/N</th>
                <th style="text-align: left;">Student</th>
                @foreach($subjectNames as $name)
                    <th>{{ $name }}</th>
                @endforeach
                <th>Total</th>
                <th>Avg</th>
                <th>Pos.</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td class="name">{{ $row['name'] }}</td>
                    @foreach($row['scores'] as $cell)
                        <td class="{{ $cell['fail'] ? 'fail' : '' }}">{{ $cell['value'] === null ? '—' : $cell['value'] }}</td>
                    @endforeach
                    <td class="strong">{{ $row['grand_total'] ?? '—' }}</td>
                    <td>{{ $row['average'] ?? '—' }}</td>
                    <td class="strong">{{ $row['position'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 5 + $n }}">This class has no students yet.</td></tr>
            @endforelse
            @if($rows->isNotEmpty())
                <tr class="avg">
                    <td></td>
                    <td class="name">Class average</td>
                    @foreach($subjectAverages as $avg)
                        <td>{{ $avg ?? '—' }}</td>
                    @endforeach
                    <td colspan="3"></td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="footer"><span class="fail">Red</span> = failed that subject (grade F). &middot; Generated on {{ now()->format('d M Y') }} — {{ $school->name }}</div>
</body>
</html>
