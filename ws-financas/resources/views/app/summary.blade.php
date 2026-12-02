@extends('layouts.app')
@section('title', 'Resumo — WS Finanças em Dia')
@section('content')
<form class="blockhead" method="get" action="{{ route('summary') }}">
  <h2>Resumo</h2>
  <span class="inline-form">
    <select name="empresa" aria-label="Entidade" data-autosubmit>@foreach ($companies as $c)<option value="{{ $c->id }}" @selected($company?->id === $c->id)>{{ $c->person_type === 'pf' ? '👤' : '🏢' }} {{ $c->name }}</option>@endforeach</select>
    <select name="periodo" aria-label="Período" data-autosubmit>@foreach (\App\Http\Controllers\SummaryController::PERIODS as $k => $l)<option value="{{ $k }}" @selected($per === $k)>{{ $l }}</option>@endforeach</select>
    <noscript><button class="btn sm" type="submit">Ver</button></noscript>
  </span>
</form>
@php($waLink = $account->feature('whatsapp') ? \App\Services\WhatsApp\OfficialNumber::link('ajuda') : null)
@if ($waLink && \App\Models\WhatsappContact::query()->where('active', true)->whereNotNull('verified_at')->exists())
  <p><a class="btn primary" href="{{ $waLink }}" target="_blank" rel="noopener">{{ icon('message') }} Abrir assistente financeiro no WhatsApp</a>
    <span class="small muted">Lance e consulte pelo celular validado: "100 almoço", "Recebi 3500 de um cliente", "qual meu saldo?"</span></p>
@endif
@if (! $facts)
  <div class="card">Nenhuma entidade ativa.</div>
@else
  @php($f = $facts)
  @php($prev = $f['anterior']['despesas'])
  @php($var = $prev > 0 ? round(($f['despesas'] - $prev) * 100 / $prev) : null)
  <p class="small muted mt0">{{ $f['empresa'] }} · {{ $f['periodo'] }} · cada CPF/CNPJ tem os próprios números — nada é misturado.</p>
  <div class="kpis">
    <div class="kpi pos"><span class="k-ic">{{ icon('arrow-in') }}</span><span>Receitas</span><b @class(['num', 'long' => mb_strlen(brl($f['receitas'])) > 12])>{{ brl($f['receitas']) }}</b></div>
    <div class="kpi neg"><span class="k-ic">{{ icon('arrow-out') }}</span><span>Despesas</span><b @class(['num', 'long' => mb_strlen(brl($f['despesas'])) > 12])>{{ brl($f['despesas']) }}</b>
      @if ($var !== null)<span class="small {{ $var > 0 ? 'up' : 'down' }}">{{ $var > 0 ? '▲' : '▼' }} {{ abs($var) }}% vs. período anterior</span>@endif</div>
    <div class="kpi {{ $f['saldo'] < 0 ? 'neg' : 'pos' }}"><span class="k-ic">{{ icon('wallet') }}</span><span>Saldo</span><b @class(['num', 'long' => mb_strlen(brl($f['saldo'])) > 12])>{{ brl($f['saldo']) }}</b></div>
    <div class="kpi warn"><span class="k-ic">{{ icon('calendar') }}</span><span>Em aberto</span><b @class(['num', 'long' => mb_strlen(brl($f['em_aberto'])) > 12])>{{ brl($f['em_aberto']) }}</b></div>
    @if ($f['pendentes'] && can_do('despesas.aprovar'))<a class="kpi info" href="{{ route('approvals.index') }}" style="text-decoration:none"><span class="k-ic">{{ icon('hourglass') }}</span><span>Aguardando aprovação</span><b>{{ $f['pendentes'] }}</b></a>@endif
  </div>

  <div class="card">
    <h3 class="mt0 h-ic">{{ icon('lightbulb') }} Recomendações</h3>
    <ul class="insights">@foreach ($insights as $i)<li>{{ $i }}</li>@endforeach</ul>
    <p class="small muted mt0">Baseadas somente nos seus lançamentos. Valores de economia são estimativas, não garantias.</p>
  </div>

  @if ($f['metas'])
  <div class="card"><h3 class="mt0 h-ic">{{ icon('target') }} Metas de gasto</h3>
    @foreach ($f['metas'] as $m)
      <div style="margin:8px 0"><div class="blockhead"><span>Meta {{ $m['rotulo'] }}</span><span class="num small">{{ brl($m['gasto']) }} de {{ brl($m['meta']) }} ({{ str_replace('.', ',', $m['pct']) }}%)</span></div>
        <div class="bar {{ $m['gasto'] > $m['meta'] ? 'over' : ($m['pct'] >= 80 ? 'warn' : 'good') }}"><i style="width:{{ min(100, $m['pct']) }}%"></i></div></div>
    @endforeach
  </div>
  @elseif (can_do('empresas.gerenciar'))
  <div class="card small">🎯 Defina metas mensais e semanais de gasto em <a href="{{ route('companies.index') }}">Empresas e contas</a> para receber alertas quando estiver perto do limite.</div>
  @endif

  <div class="card"><h3 class="mt0 h-ic">{{ icon('chart') }} Despesas por categoria</h3>
    @forelse ($f['categorias'] as $c)
      <div style="margin:6px 0"><div class="blockhead"><span>{{ \App\Services\CategoryGuesser::emoji($c['categoria']) }} {{ $c['categoria'] }} <span class="muted small">{{ $c['qtd'] }} lançamento(s)</span></span><span class="num">{{ brl($c['total']) }} <span class="muted small">{{ str_replace('.', ',', $c['pct']) }}%</span></span></div>
        <div class="bar"><i style="width:{{ min(100, $c['pct']) }}%"></i></div></div>
    @empty
      <p class="muted">Nenhuma despesa no período. Lance pelo WhatsApp (ex.: "100 almoço") ou em <a href="{{ route('app') }}">Lançamentos</a>.</p>
    @endforelse
  </div>

  @if ($f['centros'])
  <div class="card"><h3 class="mt0 h-ic">{{ icon('tag') }} Centros de custo</h3>
    <div class="table-wrap"><table class="t"><tbody>@foreach ($f['centros'] as $c)<tr><td>{{ $c['centro'] }}</td><td class="num">{{ brl($c['total']) }}</td></tr>@endforeach</tbody></table></div></div>
  @endif

  @if ($f['recorrentes'])
  <div class="card"><h3 class="mt0 h-ic">{{ icon('repeat') }} Gastos que se repetem</h3>
    <div class="table-wrap"><table class="t"><tbody>@foreach ($f['recorrentes'] as $r)<tr><td>{{ $r['descricao'] }}</td><td class="num">≈ {{ brl($r['valor']) }}/mês</td></tr>@endforeach</tbody></table></div></div>
  @endif
@endif
@endsection
