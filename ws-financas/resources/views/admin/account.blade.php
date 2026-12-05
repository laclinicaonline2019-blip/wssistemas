@extends('layouts.admin')
@section('title', $a->name)
@section('content')
<div class="blockhead"><h2>{{ $a->name }}</h2><span class="small muted">{{ $a->email }} · {{ $a->person_type === 'pf' ? 'Pessoa física' : 'Pessoa jurídica' }} · cliente desde {{ $a->created_at->format('d/m/Y') }}</span></div>
<div class="stats">
  <div class="stat"><label>Plano</label><b>{{ $a->subscription?->plan->name }}</b></div>
  <div class="stat {{ in_array($a->subscription?->status, ['active','trialing']) ? 'good' : 'bad' }}"><label>Assinatura</label><b>{{ \App\Models\Subscription::STATUS[$a->subscription?->status] ?? '—' }}</b></div>
  <div class="stat"><label>Valor</label><b>{{ brl($a->subscription?->price_cents) }}</b></div>
  <div class="stat {{ $a->status !== 'active' ? 'bad' : '' }}"><label>Conta</label><b>{{ ['active'=>'Ativa','suspended'=>'Suspensa','canceled'=>'Cancelada'][$a->status] ?? $a->status }}</b></div>
</div>
@if ($courtesy)<div class="banner good">Cortesia ativa — {{ $courtesy->label() }}{{ $courtesy->reason ? ' · '.$courtesy->reason : '' }}. O cliente usa o sistema sem pagamento.</div>@endif
@if ($meta?->is_test)<div class="banner warn">Conta marcada como <b>TESTE</b>{{ $meta->test_marked_at ? ' em '.$meta->test_marked_at->format('d/m/Y H:i') : '' }}.</div>@endif
@if ($a->awaitingPayment())<div class="banner warn">Aguardando o primeiro pagamento: o cliente só acessa contratação, pagamento e suporte.</div>@endif
@if ($a->purge_after)<div class="banner warn">Exclusão definitiva dos dados (LGPD) agendada para {{ $a->purge_after->format('d/m/Y') }}.</div>@endif
<div class="grid2">
  <form class="card" method="post" action="{{ route('admin.accounts.action', $a) }}">@csrf
    <h3>Ações</h3>
    <div class="field"><label>Ação</label><select name="action">
      <option value="courtesy">Conceder cortesia (sem pagamento)</option>@if($courtesy)<option value="revoke_courtesy">Encerrar cortesia</option>@endif
      <option value="change_plan">Trocar plano</option>@if($a->subscription?->status === 'trialing')<option value="extend_trial">Prorrogar teste grátis (contas antigas)</option>@endif
      <option value="suspend">Suspender (bloqueia novos lançamentos)</option><option value="reactivate">Reativar</option><option value="cancel">Cancelar agora</option></select></div>
    <div class="form">
      <div class="field"><label>Dias (cortesia/prorrogação)</label><input type="number" name="days" min="1" max="3650" value="30"></div>
      <label class="inline-check"><input type="hidden" name="indefinite" value="0"><input type="checkbox" name="indefinite" value="1"> Cortesia por prazo indeterminado</label>
      <div class="field"><label>Plano (troca)</label><select name="plan">@foreach ($plans as $p)<option value="{{ $p->code }}" @selected($a->subscription?->plan_id===$p->id)>{{ $p->name }}</option>@endforeach</select></div>
      <div class="field"><label>Ciclo</label><select name="cycle"><option value="monthly">Mensal</option><option value="yearly" @selected($a->subscription?->cycle==='yearly')>Anual</option></select></div>
      <div class="field"><label>Motivo</label><input name="reason" maxlength="200"></div>
    </div>
    <button class="btn primary" type="submit">Executar</button>
  </form>
  <div class="card"><h3>Empresas e usuários</h3>
    <p class="small mt0"><b>Empresas:</b> {{ $companies->pluck('name')->implode(', ') ?: '—' }}</p>
    <ul class="small" style="margin:0;padding-left:18px">@foreach ($members as $m)<li>{{ $m->user->name }} ({{ $m->user->email }}) — {{ \App\Models\Membership::ROLES[$m->role] }} {{ $m->status !== 'active' ? '(inativo)' : '' }}
      <form method="post" action="{{ route('admin.accounts.action', $a) }}" style="display:inline">@csrf<input type="hidden" name="action" value="resend_invite"><input type="hidden" name="email" value="{{ $m->user->email }}"><button class="icon" type="submit">reenviar convite</button></form></li>@endforeach</ul>
    <h3>Uso (últimos meses)</h3>
    <ul class="small" style="margin:0;padding-left:18px">@forelse ($usage as $u)<li>{{ $u->period }}: WhatsApp {{ $u->whatsapp_in }}/{{ $u->whatsapp_out }} · IA {{ $u->ai_calls }}</li>@empty<li class="muted">Sem uso.</li>@endforelse</ul>
    <p class="small muted">Por privacidade, o painel do proprietário não mostra os lançamentos financeiros do cliente.</p></div>
</div>
<div class="grid2">
  <div class="card"><h3>Conta de teste</h3>
    @if ($owner)
      <p class="small mt0">Esta é a conta do proprietário da plataforma: não pode ser marcada como teste nem excluída.</p>
    @else
    <form method="post" action="{{ route('admin.accounts.action', $a) }}">@csrf<input type="hidden" name="action" value="{{ $meta?->is_test ? 'unmark_test' : 'mark_test' }}">
      <p class="small mt0">Só contas marcadas como teste podem ser excluídas definitivamente. Contas reais são canceladas, nunca excluídas por aqui.</p>
      <button class="btn" type="submit">{{ $meta?->is_test ? 'Desmarcar teste' : 'Marcar como conta de teste' }}</button></form>
    @endif
    @if ($courtesies->isNotEmpty())<h3 class="mt">Cortesias</h3><ul class="small" style="margin:0;padding-left:18px">@foreach ($courtesies as $c)<li>{{ $c->created_at?->format('d/m/Y') }} — {{ $c->label() }}{{ $c->revoked_at ? ' (encerrada em '.$c->revoked_at->format('d/m/Y').')' : '' }}{{ $c->reason ? ' · '.$c->reason : '' }}</li>@endforeach</ul>@endif
  </div>
  @if ($meta?->is_test && ! $owner)
  <form class="card" method="post" action="{{ route('admin.accounts.destroy_test', $a) }}" data-confirm="Excluir DEFINITIVAMENTE esta conta de teste e todos os seus dados?">@csrf
    <h3>Excluir conta de teste</h3>
    <p class="small mt0">Remove a conta, empresas, usuários exclusivos, lançamentos, assinatura e faturas, e cancela a assinatura no Asaas. CPF/CNPJ, e-mail e WhatsApp ficam livres para novo cadastro. A auditoria é mantida. <b>Não pode ser desfeito.</b></p>
    <div class="form">
      <div class="field full"><label for="del-confirm">Digite EXCLUIR CONTA DE TESTE</label><input id="del-confirm" name="confirm" required autocomplete="off"></div>
      <div class="field full"><label for="del-pass">Sua senha</label><input id="del-pass" name="password" type="password" required autocomplete="current-password"></div>
    </div>
    <button class="btn danger" type="submit">Excluir definitivamente</button>
  </form>
  @endif
</div>
<section class="block"><h2>Faturas</h2>
<div class="table-wrap"><table class="t"><thead><tr><th>Vencimento</th><th class="n">Valor</th><th>Situação</th><th>Forma</th><th>Pago em</th><th></th></tr></thead><tbody>
@forelse ($invoices as $i)<tr><td>{{ $i->due_date->format('d/m/Y') }}</td><td class="n">{{ brl($i->amount_cents) }}</td><td>{{ \App\Models\Invoice::STATUS[$i->status] ?? $i->status }}</td><td>{{ $i->billing_type }}</td><td>{{ $i->paid_at?->format('d/m/Y') }} <span class="small muted">{{ $i->paid_note }}</span></td>
  <td>@if(in_array($i->status,['pending','overdue']))<form method="post" action="{{ route('admin.invoices.paid', $i) }}" class="tools">@csrf<input name="note" required placeholder="Motivo da baixa manual" style="border:1px solid var(--line);border-radius:8px;padding:5px 8px"><button class="btn sm" type="submit">Dar baixa</button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="muted">Sem faturas.</td></tr>@endforelse
</tbody></table></div></section>
<section class="block"><h2>Histórico da assinatura</h2>
<div class="table-wrap"><table class="t"><thead><tr><th>Quando</th><th>Evento</th><th>De → para</th><th>Detalhes</th></tr></thead><tbody>
@foreach ($events as $e)<tr><td class="small">{{ $e->created_at->format('d/m/Y H:i') }}</td><td>{{ str_replace('_',' ',$e->event) }}</td><td class="small">{{ $e->from_status }} → {{ $e->to_status }}</td><td class="small muted">{{ $e->data ? json_encode($e->data, JSON_UNESCAPED_UNICODE) : '' }}</td></tr>@endforeach
</tbody></table></div></section>
@endsection
