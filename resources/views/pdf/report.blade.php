<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 32pt; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111; }
    h1 { font-size: 15pt; margin: 0; }
    p { margin: 3pt 0; }
    table { width: 100%; border-collapse: collapse; margin-top: 12pt; }
    th { text-align: left; border-bottom: 1.5pt solid #111; padding: 4pt; }
    td { border-bottom: .5pt solid #ccc; padding: 4pt; }
    .num { text-align: right; }
    .strong td { font-weight: bold; }
</style>
</head>
<body>
<h1>{{ $report['title'] }}</h1>
<p>{{ $shop['business_name'] }}, {{ \Illuminate\Support\Carbon::parse($from)->format('d M Y') }} to {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}. Amounts in PKR.</p>
@php($show = fn ($c, $v) => match (true) { $v === null => '', $c['type'] === 'money' => number_format((float) $v, 2), $c['type'] === 'number' => number_format((float) $v), $c['type'] === 'decimal' => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'), default => $v })
<table>
    <thead><tr>@foreach ($report['columns'] as $c)<th class="{{ $c['type'] === 'text' ? '' : 'num' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($report['rows'] as $row)
        <tr class="{{ ($row['strong'] ?? false) ? 'strong' : '' }}">@foreach ($report['columns'] as $c)<td class="{{ $c['type'] === 'text' ? '' : 'num' }}">{{ $show($c, $row[$c['key']] ?? null) }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($report['columns']) }}">Nothing recorded in this period.</td></tr>
    @endforelse
    @if ($report['totals'])<tr class="strong">@foreach ($report['columns'] as $c)<td class="{{ $c['type'] === 'text' ? '' : 'num' }}">{{ $show($c, $report['totals'][$c['key']] ?? null) }}</td>@endforeach</tr>@endif
    </tbody>
</table>
@if ($report['note'])<p>{{ $report['note'] }}</p>@endif
</body>
</html>
