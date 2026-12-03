@php
    use App\Core\Support\Format;
    $tz = $branch?->timezone ?: 'America/Sao_Paulo';
    $when = $a->starts_at->timezone($tz);
    $p = $a->patient;
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Comprovante de agendamento {{ $a->protocol }}</title>
<link rel="stylesheet" href="{{ asset('assets/css/document.css') }}?v={{ filemtime(public_path('assets/css/document.css')) }}">
<script src="{{ asset('assets/js/app.js') }}" defer></script>
</head>
<body class="fmt-{{ $format }} {{ $format === 'thermal' ? 'w'.$thermalWidth : '' }}" data-autoprint>
<div class="print-toolbar no-print"><button type="button" data-print>Imprimir</button><span>{{ $format === 'thermal' ? 'Bobina '.$thermalWidth.' mm' : 'Folha A4' }}</span></div>
<div class="doc">
    <table class="hdr"><tr>
        <td><div class="clinic">{{ $company->trade_name }}</div>
            <div class="muted">{{ $branch?->fullAddress() }}</div>
            <div class="muted">{{ Format::phone($branch?->phone ?? $company->phone) }}</div></td>
        @if ($format !== 'thermal')<td class="r"><div class="doctor-name">COMPROVANTE DE AGENDAMENTO</div><div class="muted">Protocolo {{ $a->protocol }}</div></td>@endif
    </tr></table>
    @if ($format === 'thermal')<div class="doctor-name">COMPROVANTE DE AGENDAMENTO</div><div class="muted">Protocolo {{ $a->protocol }}</div>@endif
    @if (in_array($a->status, ['cancelled'], true))<div class="stamp-cancelled">CONSULTA CANCELADA</div>@endif

    <table class="kv">
        <tr><td class="k">Paciente</td><td><strong>{{ $p?->displayName() }}</strong></td></tr>
        <tr><td class="k">Data</td><td><strong>{{ $when->translatedFormat('l, d \d\e F \d\e Y') }}</strong></td></tr>
        <tr><td class="k">Horário</td><td><strong>{{ $when->format('H:i') }}</strong>{{ $a->is_overbook ? ' (encaixe)' : '' }}</td></tr>
        <tr><td class="k">Profissional</td><td>{{ $a->doctor?->displayName() }}{{ $a->doctor ? ' · '.$a->doctor->registration() : '' }}</td></tr>
        @if ($a->service)<tr><td class="k">Atendimento</td><td>{{ $a->service->name }}</td></tr>@endif
        @if ($a->room)<tr><td class="k">Sala</td><td>{{ trim($a->room->name.' '.$a->room->number) }}</td></tr>@endif
        <tr><td class="k">Local</td><td>{{ $branch?->name }}</td></tr>
        <tr><td class="k">Pagamento</td><td>{{ $a->payer_type === 'insurance' ? 'Convênio'.($a->insurance?->insurer?->name ? ' — '.$a->insurance->insurer->name : '') : 'Particular'.($a->price_cents ? ' — '.Format::money($a->price_cents) : '') }}</td></tr>
    </table>

    <div class="text">Chegue com 15 minutos de antecedência e traga um documento com foto{{ $a->payer_type === 'insurance' ? ', a carteirinha do convênio' : '' }} e exames anteriores, se tiver. Para cancelar ou remarcar, avise com antecedência.</div>
    @if ($company->setting('print.footer_text'))<div class="muted">{{ $company->setting('print.footer_text') }}</div>@endif
    <div class="muted">Emitido em {{ now()->timezone($tz)->format('d/m/Y H:i') }}</div>
</div>
</body>
</html>
