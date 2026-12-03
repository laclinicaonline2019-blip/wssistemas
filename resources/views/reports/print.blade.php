@php($num = fn ($t) => in_array($t, ['money', 'int', 'pct'], true) ? 'num' : '')
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $report->title }}</title>
<link rel="stylesheet" href="{{ asset('assets/css/document.css') }}?v={{ filemtime(public_path('assets/css/document.css')) }}">
<script src="{{ asset('assets/js/app.js') }}" defer></script>
</head>
<body class="fmt-report" data-autoprint>
<div class="print-toolbar no-print"><button type="button" data-print>Imprimir</button><a class="secondary" href="{{ $back }}">Voltar</a><span>Folha A4 deitada</span></div>
<div class="doc">
    <table class="hdr"><tr>
        <td><div class="clinic">{{ $meta['clinic'] }}</div><div class="muted">{{ $report->title }}</div></td>
        <td class="r muted">{{ \Carbon\CarbonImmutable::parse($meta['from'])->format('d/m/Y') }} a {{ \Carbon\CarbonImmutable::parse($meta['to'])->format('d/m/Y') }}
            @if ($meta['branch'])<br>Unidade: {{ $meta['branch'] }}@endif @if ($meta['doctor'])<br>Médico: {{ $meta['doctor'] }}@endif</td>
    </tr></table>
    @if ($report->summary)<div class="summary">@foreach ($report->summary as $l => $v)<span><strong>{{ $l }}:</strong> {{ $v }}</span>@endforeach</div>@endif
    <table class="report-table">
        <thead><tr>@foreach ($report->columns as $c)<th class="{{ $num($c[1]) }}">{{ $c[0] }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse (array_slice($report->rows, 0, $max) as $row)
            <tr>@foreach ($report->columns as $k => $c)<td class="{{ $num($c[1]) }}">{{ $cell($row[$k] ?? null, $c[1]) }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($report->columns) }}">Nenhum registro no período.</td></tr>
        @endforelse
        @if ($report->totals)<tr class="total">@foreach ($report->columns as $k => $c)<td class="{{ $num($c[1]) }}">{{ $cell($report->totals[$k] ?? null, $c[1]) }}</td>@endforeach</tr>@endif
        </tbody>
    </table>
    @if (count($report->rows) > $max)<p class="muted">Mostrando {{ $max }} de {{ count($report->rows) }} linhas — use a exportação em Excel para o relatório completo.</p>@endif
    @if ($report->note)<p class="muted">{{ $report->note }}</p>@endif
    <p class="muted">Gerado em {{ now('America/Sao_Paulo')->format('d/m/Y H:i') }} por {{ $meta['user'] }} · WS Facilit Saúde</p>
</div>
</body>
</html>
