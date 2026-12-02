@extends('layouts.admin')
@section('title', 'Lembretes de renovação')
@section('content')
<div class="blockhead"><h2>Lembretes de renovação</h2><span class="small muted">A única mensagem que o sistema envia pelo WhatsApp por iniciativa própria. Todo o resto só sai como resposta ao cliente.</span></div>

<form class="card" method="post" action="{{ route('admin.renewals.settings') }}">@csrf
  <h3 class="mt0">Configuração</h3>
  <div class="form">
    <label class="inline-check full"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($cfg['ativo'])> Enviar lembretes de renovação pelo WhatsApp</label>
    <div class="field"><label>Dias de antecedência</label><input name="dias" value="{{ old('dias', implode(', ', $cfg['dias'])) }}" placeholder="30, 15, 2, 1"></div>
    <div class="field"><label>A partir de (hora do cliente)</label><select name="hora">@for ($h = 6; $h <= 20; $h++)<option value="{{ $h }}" @selected($cfg['hora'] === $h)>{{ $h }}h</option>@endfor</select></div>
    <div class="field"><label>Modelo de utilidade aprovado na Meta</label><input name="modelo" value="{{ old('modelo', $cfg['modelo']) }}" placeholder="ex.: lembrete_renovacao"></div>
    <div class="field"><label>Idioma do modelo</label><input name="idioma" value="{{ old('idioma', $cfg['idioma']) }}" placeholder="pt_BR"></div>
    <div class="field"><label>Mensal: sem lembretes de 15+ dias até X dias após o pagamento</label><input name="silencio_apos_pagamento" type="number" min="0" max="31" value="{{ old('silencio_apos_pagamento', $cfg['silencio_apos_pagamento']) }}"></div>
  </div>
  <p class="small muted mt0">O horário segue o fuso do cliente (pelo DDD do número) e nada é enviado depois das 21h. Só no dia exato de cada nível — se um dia for perdido, ele não é enviado depois.
    Antes de cada envio o sistema confere a assinatura e os pagamentos no Asaas (sem criar cobrança). Pagamento confirmado cancela os lembretes restantes.
    Fora da janela de 24 h da Meta só é possível enviar com o modelo aprovado — sem ele, o lembrete fica registrado como "não enviado".</p>
  <p class="small muted mt0">Parâmetros do modelo, nesta ordem: <b>@{{1}}</b> plano · <b>@{{2}}</b> vencimento · <b>@{{3}}</b> dias restantes · <b>@{{4}}</b> valor · <b>@{{5}}</b> link de pagamento.</p>
  <div class="formacts"><button class="btn primary" type="submit">Salvar</button></div>
</form>

<div class="card small">
  <h3 class="mt0">Mensagem (dentro da janela de 24 h)</h3>
  <pre class="small" style="white-space:pre-wrap;font-family:inherit;margin:0">{{ $example }}</pre>
  <form method="post" action="{{ route('admin.renewals.run') }}" style="margin-top:10px">@csrf<button class="btn" type="submit">Verificar e enviar agora</button>
    <span class="small muted">Executa a mesma rotina de hora em hora (respeita horário, repetição e Asaas).</span></form>
</div>

<div class="blockhead"><h3>Histórico</h3>
  <span class="small">@foreach (['' => 'Todos', 'enviado' => 'Enviados', 'falha' => 'Falhas', 'cancelado' => 'Cancelados', 'ignorado' => 'Não enviados'] as $k => $l)
    <a href="{{ route('admin.renewals', $k ? ['status' => $k] : []) }}" class="{{ $status === $k ? 'b' : '' }}">{{ $l }}@if($k) ({{ $counts[$k] ?? 0 }})@endif</a>@if(! $loop->last) · @endif @endforeach</span></div>
<div class="table-wrap"><table class="t small"><thead><tr><th>Atualizado</th><th>Cliente</th><th>Lembrete</th><th>Situação</th><th class="n">Tentativas</th><th>Motivo / erro</th></tr></thead><tbody>
@forelse ($logs as $l)
  <tr><td>{{ $l->updated_at?->format('d/m/Y H:i') }}</td><td>{{ $accounts[$l->account_id] ?? '—' }}</td><td>{{ $l->detail }}</td>
    <td><span class="pill {{ ['enviado' => 'ok', 'falha' => 'bad', 'cancelado' => '', 'ignorado' => 'warn', 'pendente' => 'warn'][$l->status] ?? '' }}">{{ ['enviado' => 'enviado', 'falha' => 'falha', 'cancelado' => 'cancelado (pago)', 'ignorado' => 'não enviado', 'pendente' => 'enviando'][$l->status] ?? $l->status }}</span></td>
    <td class="n">{{ $l->attempts }}</td><td>{{ $l->error }}</td></tr>
@empty
  <tr><td colspan="6" class="muted">Nenhum lembrete registrado ainda.</td></tr>
@endforelse
</tbody></table></div>
@endsection
