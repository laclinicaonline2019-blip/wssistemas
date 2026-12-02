@extends('layouts.app')
@section('title', 'Planejamento — WS Finanças em Dia')
@section('content')
<form class="blockhead" method="get" action="{{ route('planning.show') }}">
  <h2>Planejamento</h2>
  <span class="inline-form">
    <select name="empresa" aria-label="Entidade" data-autosubmit>@foreach ($companies as $c)<option value="{{ $c->id }}" @selected($company?->id === $c->id)>{{ $c->person_type === 'pf' ? '👤' : '🏢' }} {{ $c->name }}</option>@endforeach</select>
    <noscript><button class="btn sm" type="submit">Ver</button></noscript>
  </span>
</form>
@if (! $company)
  <div class="card">Nenhuma entidade ativa.</div>
@else
  @php($p = $position)
  <p class="small muted mt0">{{ $company->name }} · {{ $p['label'] }} · tudo aqui é opcional: quem só lança receitas e despesas continua usando normalmente. Os cálculos são feitos pelo sistema com os seus lançamentos.</p>
  <div class="kpis">
    <div class="kpi pos"><span class="k-ic">{{ icon('arrow-in') }}</span><span>Receitas do mês</span><b @class(['num', 'long' => mb_strlen(brl($p['income'])) > 12])>{{ brl($p['income']) }}</b>@if($p['forecast_income'])<small>{{ brl($p['forecast_income']) }} ainda a receber</small>@endif</div>
    <div class="kpi neg"><span class="k-ic">{{ icon('check-circle') }}</span><span>Despesas pagas</span><b @class(['num', 'long' => mb_strlen(brl($p['paid'])) > 12])>{{ brl($p['paid']) }}</b></div>
    <div class="kpi warn"><span class="k-ic">{{ icon('calendar') }}</span><span>Despesas pendentes</span><b @class(['num', 'long' => mb_strlen(brl($p['pending'])) > 12])>{{ brl($p['pending']) }}</b></div>
    <div class="kpi {{ $p['overdue_prev'] ? 'neg' : 'info' }}"><span class="k-ic">{{ icon('clock') }}</span><span>Atrasadas de meses anteriores</span><b @class(['num', 'long' => mb_strlen(brl($p['overdue_prev'])) > 12])>{{ brl($p['overdue_prev']) }}</b></div>
    <div class="kpi {{ $p['forecast_balance'] < 0 ? 'neg' : 'pos' }}"><span class="k-ic">{{ icon('wallet') }}</span><span>Saldo previsto</span><b @class(['num', 'long' => mb_strlen(brl($p['forecast_balance'])) > 12])>{{ brl($p['forecast_balance']) }}</b>
      @if ($p['commitment_pct'] !== null)<small>{{ str_replace('.', ',', $p['commitment_pct']) }}% da renda comprometida</small>@endif</div>
  </div>

  <div class="card"><h3 class="mt0 h-ic">{{ icon('target') }} Orçamento do mês</h3>
    @forelse ($budgets as $b)
      <div style="margin:8px 0"><div class="blockhead"><span>{{ $b['label'] }} @if($b['specific'])<span class="pill">só este mês</span>@endif @if(! $b['alerts'])<span class="pill">sem avisos</span>@endif</span>
        <span class="num small">{{ brl($b['spent']) }} de {{ brl($b['limit']) }} ({{ str_replace('.', ',', $b['pct']) }}%) · {{ $b['available'] >= 0 ? 'disponível '.brl($b['available']) : 'acima em '.brl(-$b['available']) }}
          @if ($canEdit)<form method="post" action="{{ route('planning.budget.remove', $b['id']) }}" class="inline" data-confirm="Retirar este limite? Os lançamentos não mudam.">@csrf @method('DELETE')<button class="btn sm" type="submit">Retirar</button></form>@endif</span></div>
        <div class="bar {{ $b['spent'] > $b['limit'] ? 'over' : ($b['pct'] >= 80 ? 'warn' : '') }}"><i style="width:{{ min(100, $b['pct']) }}%"></i></div>
        <span class="small muted">Pago {{ brl($b['paid']) }} · pendente {{ brl($b['committed']) }} · avisos em {{ implode('%, ', $b['levels']) }}%</span></div>
    @empty
      <p class="muted">Nenhum limite definido. É opcional — pelo WhatsApp: "quero gastar no máximo 800 com mercado".</p>
    @endforelse
    @if ($canEdit)
    <details><summary>Definir ou alterar limite</summary>
      <form method="post" action="{{ route('planning.budget', $company) }}" class="form">@csrf
        <div class="field"><label>Categoria</label><select name="categoria"><option value="">Orçamento geral (todas as despesas)</option>@foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select></div>
        <div class="field"><label>Valor máximo no mês (R$)</label><input name="valor" inputmode="decimal" required placeholder="800,00"></div>
        <div class="field"><label>Vale para</label><select name="quando"><option value="sempre">Todos os meses</option><option value="mes">Somente {{ $p['label'] }}</option></select></div>
        <div class="field"><label>Avisar ao atingir (%) <span class="muted">vazio = padrão</span></label><input name="niveis" placeholder="{{ implode(',', $prefs['alert_levels']) }}"></div>
        <label class="inline-check full"><input type="hidden" name="avisos" value="0"><input type="checkbox" name="avisos" value="1" checked> Enviar avisos deste limite</label>
        <div class="formacts"><button class="btn primary" type="submit">Salvar limite</button></div>
      </form></details>
    @endif
  </div>

  <div class="card"><h3 class="mt0 h-ic">{{ icon('alert') }} Contas atrasadas e dívidas acumuladas</h3>
    @if ($debts['overdue']->isEmpty())
      <p class="muted">Nenhuma conta atrasada. 👏</p>
    @else
      <p>Total atrasado: <b class="num neg-text">{{ brl($debts['overdue_total']) }}</b> em {{ $debts['overdue']->count() }} conta(s). Contas de meses anteriores continuam aqui até serem pagas — sem cópias por mês.</p>
      <div class="table-wrap"><table class="t"><thead><tr><th>Mês</th><th>Contas</th><th class="num">Total</th></tr></thead><tbody>
        @foreach ($debts['by_month'] as $m)<tr><td>{{ $m['label'] }}</td><td>{{ $m['count'] }}</td><td class="num">{{ brl($m['total']) }}</td></tr>@endforeach
      </tbody></table></div>
      <div class="table-wrap"><table class="t"><thead><tr><th>Vencimento</th><th>Descrição</th><th>Categoria</th><th class="num">Valor</th></tr></thead><tbody>
        @foreach ($debts['overdue'] as $e)<tr><td>{{ $e->due_date->format('d/m/Y') }}</td><td>{{ $e->description }}</td><td>{{ $e->category }}</td><td class="num">{{ brl($e->amount_cents) }}</td></tr>@endforeach
      </tbody></table></div>
    @endif
    @if ($debts['debts_registered'])<p class="small muted">Dívidas cadastradas (empréstimos/parcelamentos): {{ brl($debts['debts_registered']) }}.</p>@endif
  </div>

  <div class="card"><h3 class="mt0 h-ic">{{ icon('calendar') }} Próximos 30 dias</h3>
    <div class="table-wrap"><table class="t"><thead><tr><th>Vencimento</th><th>A pagar</th><th class="num">Valor</th></tr></thead><tbody>
      @forelse ($payables as $e)<tr><td>{{ $e->due_date->format('d/m/Y') }}</td><td>{{ $e->description }}</td><td class="num">{{ brl($e->amount_cents) }}</td></tr>
      @empty<tr><td colspan="3" class="muted">Nada a pagar nos próximos 30 dias.</td></tr>@endforelse
    </tbody></table></div>
    <div class="table-wrap"><table class="t"><thead><tr><th>Data</th><th>A receber</th><th class="num">Valor</th></tr></thead><tbody>
      @forelse ($receivables as $e)<tr><td>{{ $e->due_date->format('d/m/Y') }}</td><td>{{ $e->description }}</td><td class="num">{{ brl($e->amount_cents) }}</td></tr>
      @empty<tr><td colspan="3" class="muted">Nada a receber nos próximos 30 dias.</td></tr>@endforelse
    </tbody></table></div>
  </div>

  <div class="card"><h3 class="mt0 h-ic">{{ icon('flag') }} Metas financeiras</h3>
    <p class="small muted mt0">"Guardado" soma só os valores que você informou como guardados — economia estimada não é dinheiro guardado. Registrar valor numa meta não cria despesa nem receita.</p>
    @forelse ($goals as $g)
      <div style="margin:10px 0"><div class="blockhead"><span>{{ $g['name'] }} <span class="pill">{{ \App\Models\FinancialGoal::KINDS[$g['kind']] ?? $g['kind'] }}</span> @if($g['deadline'])<span class="small muted">até {{ $g['deadline'] }}</span>@endif</span>
        <span class="num small">{{ brl($g['saved']) }} de {{ brl($g['target']) }} ({{ str_replace('.', ',', $g['pct']) }}%)</span></div>
        <div class="bar good"><i style="width:{{ min(100, $g['pct']) }}%"></i></div>
        <span class="small muted">Falta {{ brl($g['remaining']) }}@if($g['monthly'] && $g['kind'] !== 'economia_mensal') · cerca de {{ brl($g['monthly']) }}/mês até o prazo @endif @if($g['estimated'] !== null) · economia estimada pelo saldo previsto: {{ brl($g['estimated']) }}@endif</span>
        @if ($canEdit)
          <form method="post" action="{{ route('planning.goal.contribute', $g['goal']) }}" class="inline-form">@csrf
            <input name="valor" inputmode="decimal" required placeholder="Valor" aria-label="Valor" style="max-width:120px">
            <label class="small"><input type="checkbox" name="retirada" value="1"> retirada</label>
            <button class="btn sm" type="submit">Registrar</button></form>
          <form method="post" action="{{ route('planning.goal.toggle', $g['goal']) }}" class="inline">@csrf<button class="btn sm" type="submit">Encerrar</button></form>
        @endif
      </div>
    @empty
      <p class="muted">Nenhuma meta. É opcional — pelo WhatsApp: "quero juntar 5 mil até dezembro".</p>
    @endforelse
    @if ($canEdit)
    <details><summary>Nova meta</summary>
      <form method="post" action="{{ route('planning.goal', $company) }}" class="form">@csrf
        <div class="field"><label>Nome</label><input name="nome" required maxlength="80" placeholder="Viagem"></div>
        <div class="field"><label>Tipo</label><select name="tipo">@foreach (\App\Models\FinancialGoal::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label>Valor (R$)</label><input name="valor" inputmode="decimal" required></div>
        <div class="field"><label>Prazo <span class="muted">opcional</span></label><input name="prazo" type="date"></div>
        <div class="formacts"><button class="btn primary" type="submit">Criar meta</button></div>
      </form></details>
    @endif
  </div>

  <div class="card"><h3 class="mt0 h-ic">{{ icon('bell') }} Alertas, lembretes e consultor</h3>
    @php($pr = $prefs)
    <form method="post" action="{{ route('planning.preferences', $company) }}">@csrf @method('PUT')
      <fieldset @disabled(! $canEdit) style="border:0;padding:0;margin:0"><div class="form">
        <div class="checks full"><b class="small">Pelo WhatsApp</b>
          @foreach (['budget_alerts' => 'Avisos de orçamento (ao lançar)', 'due_reminders' => 'Contas a vencer', 'due_today' => 'Contas que vencem hoje', 'overdue_alerts' => 'Contas atrasadas',
            'debt_summary' => 'Resumo semanal de dívidas', 'receivable_alerts' => 'Valores a receber', 'risk_alerts' => 'Risco de saldo insuficiente / renda comprometida', 'goal_alerts' => 'Andamento das metas (fim do mês)',
            'consultant' => 'Consultor financeiro (análises e sugestões)'] as $k => $l)
            <label><input type="hidden" name="{{ $k }}" value="0"><input type="checkbox" name="{{ $k }}" value="1" @checked($pr[$k] ?? false)> {{ $l }}</label>
          @endforeach</div>
        <div class="field"><label>Avisar contas com quantos dias de antecedência</label><input name="due_days" type="number" min="0" max="30" value="{{ $pr['due_days'] }}"></div>
        <input type="hidden" name="notify_hour" value="{{ (int) $pr['notify_hour'] }}">
        <div class="field"><label>Frequência</label><select name="frequency"><option value="diario" @selected($pr['frequency'] === 'diario')>Diária</option><option value="semanal" @selected($pr['frequency'] === 'semanal')>Semanal (segunda-feira)</option></select></div>
        <div class="field"><label>Níveis padrão dos avisos de orçamento (%)</label><input name="alert_levels" value="{{ implode(',', $pr['alert_levels']) }}"></div>
      </div></fieldset>
      @if ($canEdit)<div class="formacts"><button class="btn primary" type="submit">Salvar preferências</button></div>@endif
    </form>
    <p class="small muted">Os avisos não são disparados por iniciativa do sistema: chegam pelo WhatsApp junto com a resposta à <b>primeira pergunta ou ao primeiro lançamento do dia</b>, para os números que aceitam lembretes, e continuam sempre visíveis aqui no painel. Um mesmo aviso nunca é repetido. Desativar um recurso não apaga o histórico.</p>
  </div>

  <div class="card"><h3 class="mt0 h-ic">{{ icon('history') }} Histórico de notificações</h3>
    <div class="table-wrap"><table class="t"><thead><tr><th>Data</th><th>Tipo</th><th>Canal</th><th>Situação</th><th>Detalhe</th></tr></thead><tbody>
      @forelse ($logs as $l)<tr><td>{{ $l->created_at->format('d/m/Y H:i') }}</td><td>{{ \App\Models\NotificationLog::KINDS[$l->kind] ?? $l->kind }}</td><td>{{ $l->channel }}</td>
        <td>{{ $l->status }}@if($l->attempts > 1) <span class="small muted">({{ $l->attempts }} tentativas)</span>@endif</td><td class="small">{{ $l->detail }}@if($l->error) <span class="muted">— {{ $l->error }}</span>@endif</td></tr>
      @empty<tr><td colspan="5" class="muted">Nenhuma notificação enviada ainda.</td></tr>@endforelse
    </tbody></table></div>
  </div>
@endif
@endsection
