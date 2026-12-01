<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 30mm 15mm 20mm 15mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1e293b; line-height: 1.45; }
        header { position: fixed; top: -22mm; left: 0; right: 0; height: 16mm; border-bottom: 1.5px solid #312e81; }
        header table { width: 100%; }
        header .institution { font-size: 12px; font-weight: bold; color: #1e1b4b; }
        header .project { font-size: 9px; color: #475569; }
        header .meta { text-align: right; font-size: 8.5px; color: #64748b; }
        footer { position: fixed; bottom: -14mm; left: 0; right: 0; height: 9mm; border-top: 1px solid #e2e8f0; font-size: 8px; color: #94a3b8; }
        footer table { width: 100%; }
        h1 { font-size: 17px; color: #1e1b4b; margin: 0 0 4px 0; }
        h2 { font-size: 11.5px; color: #312e81; margin: 16px 0 6px 0; padding-bottom: 3px; border-bottom: 1px solid #e0e7ff; }
        .subtitle { color: #64748b; font-size: 9px; margin-bottom: 10px; }
        .filters td { padding: 0 10px 0 0; font-size: 8.5px; }
        .filter-label { color: #64748b; }
        .filter-value { font-weight: bold; color: #334155; }
        .kpis { width: 100%; border-collapse: separate; border-spacing: 5px; margin: 6px -5px 4px -5px; }
        .kpi { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 6px 8px; width: 25%; vertical-align: top; }
        .kpi .label { font-size: 7.5px; color: #64748b; text-transform: uppercase; letter-spacing: 0.4px; }
        .kpi .value { font-size: 13px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 2px; }
        table.data th { background: #eef2ff; color: #312e81; font-size: 8px; text-align: left; padding: 4px 5px; border-bottom: 1px solid #c7d2fe; }
        table.data td { padding: 3.5px 5px; border-bottom: 1px solid #f1f5f9; font-size: 8.5px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #fafafa; }
        .empty { color: #94a3b8; font-style: italic; padding: 4px 0; }
        table.bars { width: 100%; border-collapse: collapse; }
        table.bars td { padding: 3px 4px; vertical-align: middle; font-size: 8.5px; }
        .bar-label { width: 26%; color: #334155; }
        .bar-value { width: 10%; text-align: right; font-weight: bold; }
        .track { position: relative; height: 10px; background: #f1f5f9; border-radius: 2px; }
        .fill { position: absolute; left: 0; top: 0; height: 10px; border-radius: 2px; }
        .fill.ok { background: #4f46e5; }
        .fill.below { background: #f59e0b; }
        .reference { position: absolute; top: -2px; height: 14px; border-left: 1.5px dashed #0f172a; }
        .secondary { position: absolute; top: -2px; height: 14px; width: 3px; background: #0f766e; }
        .note { font-size: 7.5px; color: #64748b; margin-top: 3px; }
        ul { margin: 2px 0 0 0; padding-left: 14px; }
        li { margin-bottom: 3px; }
        .callout { border-left: 3px solid #4f46e5; background: #f5f7ff; padding: 5px 8px; font-size: 8.5px; color: #3730a3; margin-bottom: 5px; }
        .callout.fallback { border-left-color: #d97706; background: #fffbeb; color: #92400e; }
        .callout.rule_based { border-left-color: #64748b; background: #f8fafc; color: #334155; }
        .priority { display: inline-block; font-size: 7px; font-weight: bold; padding: 1px 4px; border-radius: 2px; color: #fff; margin-right: 4px; }
        .priority.High { background: #dc2626; }
        .priority.Medium { background: #d97706; }
        .priority.Low { background: #059669; }
        .small { font-size: 8px; color: #475569; }
        .keep-together { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
    </style>
</head>
<body>
<header>
    <table>
        <tr>
            <td>
                <div class="institution">{{ $report['institution'] }}</div>
                <div class="project">{{ $report['project'] }}</div>
            </td>
            <td class="meta">Generated {{ $report['generated_at'] }}</td>
        </tr>
    </table>
</header>

<footer>
    <table>
        <tr>
            <td>{{ $report['project'] }} · For academic use · Figures computed from the imported dataset</td>
        </tr>
    </table>
</footer>

<main>
    <h1>{{ $report['title'] }}</h1>
    <div class="subtitle">
        <table class="filters">
            <tr>
                @foreach ($report['filters'] as $filter)
                    <td><span class="filter-label">{{ $filter['label'] }}:</span> <span class="filter-value">{{ $filter['value'] }}</span></td>
                @endforeach
            </tr>
        </table>
    </div>

    @if ($report['kpis'] !== [])
        <table class="kpis">
            @foreach (array_chunk($report['kpis'], 4) as $row)
                <tr>
                    @foreach ($row as $kpi)
                        <td class="kpi">
                            <div class="label">{{ $kpi['label'] }}</div>
                            <div class="value">{{ $kpi['value'] }}</div>
                        </td>
                    @endforeach
                    @for ($i = count($row); $i < 4; $i++)
                        <td></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endif

    @if ($report['findings'] !== [])
        <h2>Key findings</h2>
        <ul>
            @foreach ($report['findings'] as $finding)
                <li>{{ $finding }}</li>
            @endforeach
        </ul>
    @endif

    @foreach ($report['sections'] as $section)
        <div class="section {{ $section['type'] !== 'table' || count($section['rows']) <= 14 ? 'keep-together' : '' }}">
            <h2>{{ $section['title'] }}</h2>

            @if ($section['type'] === 'table')
                @if ($section['rows'] === [])
                    <div class="empty">No records for the selected scope.</div>
                @else
                    <table class="data">
                        <thead>
                            <tr>
                                @foreach ($section['columns'] as $column)
                                    <th>{{ $column }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($section['rows'] as $row)
                                <tr>
                                    @foreach ($row as $cell)
                                        <td>{{ $cell }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            @elseif ($section['type'] === 'bars')
                @if ($section['items'] === [])
                    <div class="empty">No data for the selected scope.</div>
                @else
                    <table class="bars">
                        @foreach ($section['items'] as $item)
                            @php($value = max(0, min(100, (float) ($item['value'] ?? 0))))
                            <tr>
                                <td class="bar-label">{{ $item['label'] }}</td>
                                <td>
                                    <div class="track">
                                        <div class="fill {{ $value >= $section['reference'] ? 'ok' : 'below' }}" style="width: {{ $value }}%;"></div>
                                        <div class="reference" style="left: {{ $section['reference'] }}%;"></div>
                                        @if (($item['secondary'] ?? null) !== null)
                                            <div class="secondary" style="left: {{ max(0, min(99, (float) $item['secondary'])) }}%;"></div>
                                        @endif
                                    </div>
                                </td>
                                <td class="bar-value">{{ number_format($value, 1) }}%</td>
                            </tr>
                        @endforeach
                    </table>
                    <div class="note">Dashed line: {{ rtrim(rtrim(number_format($section['reference'], 2, '.', ''), '0'), '.') }}% benchmark. Indigo bars are at or above it; amber bars are below it.@if ($section['note']) {{ $section['note'] }}@endif</div>
                @endif
            @elseif ($section['type'] === 'text')
                @foreach ($section['paragraphs'] as $paragraph)
                    <p>{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
            @endif
        </div>
    @endforeach

    @if ($report['recommendations'] !== null)
        <h2>Recommendations</h2>
        <div class="callout {{ $report['recommendations']['source'] }}">{{ $report['recommendations']['label'] }}</div>
        @if ($report['recommendations']['items'] === [])
            <div class="empty">No recommendations for the selected scope.</div>
        @else
            <ol>
                @foreach ($report['recommendations']['items'] as $item)
                    <li>
                        @if ($item['priority'])
                            <span class="priority {{ $item['priority'] }}">{{ $item['priority'] }}</span>
                        @endif
                        {{ $item['text'] }}
                    </li>
                @endforeach
            </ol>
        @endif
    @endif

    <h2>Methodology</h2>
    <ul class="small">
        @foreach ($report['methodology'] as $note)
            <li>{{ $note }}</li>
        @endforeach
    </ul>

    <h2>Limitations</h2>
    <ul class="small">
        @foreach ($report['limitations'] as $limitation)
            <li>{{ $limitation }}</li>
        @endforeach
    </ul>
</main>
</body>
</html>
