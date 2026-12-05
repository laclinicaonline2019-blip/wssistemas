@extends('layouts.app')
@section('title', 'WhatsApp')
@section('content')
<div class="blockhead"><h2>Assistente no WhatsApp</h2>
  <span class="muted small">Uso no mês: {{ number_format($usage->whatsapp_in, 0, ',', '.') }} de {{ $plan?->whatsapp_messages_month ? number_format($plan->whatsapp_messages_month, 0, ',', '.') : '—' }} mensagens</span></div>
@if (! $plan?->has('whatsapp'))
  <div class="banner warn"><span>Seu plano não inclui o assistente no WhatsApp.</span>@if(can_do('assinatura.gerenciar'))<a class="btn sm" href="{{ route('billing.show') }}">Fazer upgrade</a>@endif</div>
@endif
@php($official = \App\Services\WhatsApp\OfficialNumber::get())
@php($hasVerified = $list->contains(fn ($c) => $c->active && $c->verified()))
<div class="card small">
  @if ($official)
    <p class="mt0">📱 Número oficial do assistente: <b class="num" style="font-size:1.1em">{{ $official['display'] }}</b> — salve nos contatos como <b>WS Finanças em Dia</b>.</p>
  @else
    <div class="banner warn" role="status"><span>O número oficial do WhatsApp do WS Finanças em Dia ainda não foi configurado pela plataforma. Você pode cadastrar os celulares agora; a validação fica disponível assim que o número for informado. Em caso de dúvida: {{ \App\Support\Legal::get('email_suporte') }}.</span></div>
  @endif
  <p class="mt0">Somente os números abaixo conseguem lançar ou consultar pelo WhatsApp oficial. Um número ligado a um usuário segue as permissões dele (por exemplo, o contador só consulta as empresas autorizadas). O WS Finanças em Dia nunca inicia a conversa: o número precisa ter enviado a primeira mensagem. Mensagens automáticas (relatórios semanais e mensais, lembretes de contas, avisos de vencimento e da assinatura) só vão para números com a autorização marcada abaixo; sem ela, os avisos do dia chegam junto com a resposta à primeira mensagem do dia, para quem marcar "Aceita lembretes". Para parar a qualquer momento, responda PARAR.</p>
  @if ($official && $hasVerified && $plan?->has('whatsapp'))
    <a class="btn primary" href="{{ \App\Services\WhatsApp\OfficialNumber::link('ajuda') }}" target="_blank" rel="noopener">💬 Abrir assistente financeiro no WhatsApp</a>
    <span class="small muted">Abra no celular validado para lançar receitas e despesas e fazer consultas (ex.: "100 almoço", "qual meu saldo?").</span>
  @endif
</div>
@if (session('wa_code'))
  @php($code = session('wa_code')['code'])
  <div class="card" style="border:2px solid var(--accent)">
    <h3 class="mt0">Código de validação</h3>
    <p style="font-size:2rem;font-weight:800;letter-spacing:.2em;margin:.2em 0" class="num">{{ substr($code, 0, 3) }} {{ substr($code, 3) }}</p>
    @if ($official)
      <p class="mt0">No <b>celular que acabou de ser cadastrado</b>, toque no botão: o WhatsApp abre a conversa com o número oficial <b>{{ $official['display'] }}</b> com a mensagem pronta — é só enviar.</p>
      <a class="btn primary" href="{{ \App\Services\WhatsApp\OfficialNumber::link(\App\Services\WhatsApp\OfficialNumber::validationText($code)) }}" target="_blank" rel="noopener">✅ Validar pelo WhatsApp</a>
      <p class="small muted">Se estiver no computador: abra o WhatsApp do celular cadastrado e envie o código acima para {{ $official['display'] }}.</p>
    @else
      <p class="mt0">Guarde este código: o número oficial do WhatsApp ainda não foi configurado pela plataforma. Quando estiver disponível, envie o código para ele — ou gere um novo código aqui.</p>
    @endif
    <p class="small muted mt0">Válido por 24 horas e mostrado só agora. Enquanto o número não for validado, ele não consegue lançar nem consultar.</p>
  </div>
@endif
<div class="table-wrap"><table class="t"><thead><tr><th>Número</th><th>Configuração</th></tr></thead><tbody>
@forelse ($list as $c)
  <tr><td><b>{{ $c->label }}</b><br><span class="small muted">final {{ $c->phone_last4 }}</span> @unless($c->active)<span class="pill bad">inativo</span>@endunless
    @if ($c->verified())<span class="pill ok">validado</span>@else<span class="pill warn">aguardando validação</span>
      <form method="post" action="{{ route('whatsapp.code', $c) }}" style="display:inline">@csrf<button class="icon" type="submit">gerar novo código</button></form>@endif</td>
  <td><details class="edit"><summary>Empresa padrão: {{ $c->defaultCompany?->name ?? 'perguntar' }} · {{ $c->can_write ? 'lança e consulta' : 'só consulta' }}{{ $c->user ? ' · usuário '.$c->user->name : '' }}</summary>
    <form method="post" action="{{ route('whatsapp.update', $c) }}" class="form" style="margin-top:8px">@csrf @method('PUT')
      <div class="field"><label>Identificação</label><input name="label" required value="{{ $c->label }}"></div>
      <div class="field"><label>Empresa padrão</label><select name="default_company_id"><option value="">Perguntar quando houver mais de uma</option>@foreach ($allCompanies as $co)<option value="{{ $co->id }}" @selected($c->default_company_id===$co->id)>{{ $co->name }}</option>@endforeach</select></div>
      <div class="field"><label>Usuário vinculado</label><select name="user_id"><option value="">Nenhum</option>@foreach ($members as $m)<option value="{{ $m->user_id }}" @selected($c->user_id===$m->user_id)>{{ $m->user->name }} ({{ \App\Models\Membership::ROLES[$m->role] }})</option>@endforeach</select></div>
      <div class="checks full"><label><input type="hidden" name="can_write" value="0"><input type="checkbox" name="can_write" value="1" @checked($c->can_write)> Pode lançar</label>
        <label><input type="hidden" name="reminders_opt_in" value="0"><input type="checkbox" name="reminders_opt_in" value="1" @checked($c->reminders_opt_in)> Aceita lembretes</label>
        <label><input type="hidden" name="auto_messages" value="0"><input type="checkbox" name="auto_messages" value="1" @checked(\App\Models\WhatsappConsent::allows($c))> Autorizo mensagens automáticas (relatórios, lembretes de contas, vencimentos e avisos da assinatura) — só depois de eu ter enviado a primeira mensagem; para parar, responda PARAR</label>
        <label><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked($c->active)> Ativo</label>
        @if ($c->user_id && $members->firstWhere('user_id', $c->user_id)?->role === 'admin')<label><input type="hidden" name="renewal_reminders" value="0"><input type="checkbox" name="renewal_reminders" value="1" @checked(! in_array($c->id, $renewalOff, true))> Receber lembretes de renovação da assinatura</label>@endif</div>
      @if (! $c->user_id)@include('partials.employee-rules', ['rules' => $c, 'centers' => $centers, 'withCompanies' => true, 'companies' => $allCompanies])@else<p class="small muted full">Regras de aprovação e centros de custo: as do usuário vinculado (em Usuários).</p>@endif
      <div class="formacts full"><button class="btn primary" type="submit">Salvar</button></div>
    </form>
    <form method="post" action="{{ route('whatsapp.destroy', $c) }}" data-confirm="Remover este número?">@csrf @method('DELETE')<button class="icon" type="submit">remover número</button></form>
  </details></td></tr>
@empty
  <tr><td colspan="2" class="muted">Nenhum número autorizado ainda.</td></tr>
@endforelse
</tbody></table></div>
@if ($plan?->has('whatsapp'))
<form class="card" method="post" action="{{ route('whatsapp.store') }}">@csrf
  <h2>Autorizar número</h2>
  <div class="form">
    <div class="field"><label for="wp">Celular com DDD</label><input id="wp" name="phone" required inputmode="tel" placeholder="(11) 98765-4321" value="{{ old('phone') }}"></div>
    <div class="field"><label for="wl">Identificação</label><input id="wl" name="label" required placeholder="Ex.: Celular do Carlos" value="{{ old('label') }}"></div>
    <div class="field"><label for="wc">Empresa padrão</label><select id="wc" name="default_company_id"><option value="">Perguntar quando houver mais de uma</option>@foreach ($allCompanies as $co)<option value="{{ $co->id }}">{{ $co->name }}</option>@endforeach</select></div>
    <div class="field"><label for="wu">Usuário vinculado</label><select id="wu" name="user_id"><option value="">Nenhum</option>@foreach ($members as $m)<option value="{{ $m->user_id }}">{{ $m->user->name }}</option>@endforeach</select></div>
    <div class="checks full"><label><input type="hidden" name="can_write" value="0"><input type="checkbox" name="can_write" value="1" checked> Pode lançar</label>
      <label><input type="hidden" name="reminders_opt_in" value="0"><input type="checkbox" name="reminders_opt_in" value="1"> Aceita receber lembretes de contas</label></div>
    <p class="small muted full mt0">Funcionário com o próprio número: vincule-o a um usuário (as regras dele valem aqui) ou, sem usuário, defina as regras abaixo.</p>
    @include('partials.employee-rules', ['rules' => null, 'centers' => $centers, 'withCompanies' => true, 'companies' => $allCompanies])
  </div>
  <div class="formacts"><button class="btn primary" type="submit">Autorizar</button></div>
</form>
@endif
@endsection
