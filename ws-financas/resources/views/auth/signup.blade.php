@extends('layouts.guest')
@section('title', 'Criar conta — WS Finanças em Dia')
@section('tools')<a class="btn" href="{{ route('login') }}">Já tenho conta</a>@endsection
@section('content')
<form class="card" method="post" action="{{ route('signup') }}">@csrf
  <h2>Comece seu teste grátis de {{ config('wsf.billing.trial_days') }} dias</h2>
  <p class="muted mt0">Sem cartão agora. Você escolhe como pagar (Pix, boleto ou cartão) só se decidir continuar.</p>
  <div class="form">
    <div class="field"><label for="person_type">Você é</label><select id="person_type" name="person_type"><option value="pf" @selected(old('person_type')==='pf')>Pessoa física</option><option value="pj" @selected(old('person_type','pj')==='pj')>Empresa (CNPJ)</option></select></div>
    <div class="field"><label for="document">CPF ou CNPJ <span class="muted">(opcional agora)</span></label><input id="document" name="document" value="{{ old('document') }}" inputmode="numeric"></div>
    <div class="field full"><label for="name">Nome completo ou razão social</label><input id="name" name="name" required value="{{ old('name') }}"></div>
    <div class="field full"><label for="company_name">Nome da primeira empresa <span class="muted">(ou deixe em branco para finanças pessoais)</span></label><input id="company_name" name="company_name" value="{{ old('company_name') }}"></div>
    <div class="field"><label for="admin_name">Seu nome</label><input id="admin_name" name="admin_name" required value="{{ old('admin_name') }}" autocomplete="name"></div>
    <div class="field"><label for="phone">Celular (WhatsApp)</label><input id="phone" name="phone" value="{{ old('phone') }}" inputmode="tel" autocomplete="tel"></div>
    <div class="field full"><label for="email">E-mail (será seu login)</label><input id="email" name="email" type="email" required value="{{ old('email') }}" autocomplete="email"></div>
    <div class="field"><label for="password">Senha</label><input id="password" name="password" type="password" required autocomplete="new-password"></div>
    <div class="field"><label for="password_confirmation">Repita a senha</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
    <p class="full small muted mt0">Senha com no mínimo 10 caracteres, letras maiúsculas e minúsculas, números e símbolos.</p>
    @php($cycleSel = old('cycle') === 'yearly' ? 'yearly' : 'monthly')
    @php([$selCode, $selOpt] = array_pad(explode('|', (string) old('plan', $selected ?? 'profissional'), 2), 2, ''))
    @php($selPlan = $plans->firstWhere('code', $selCode) ?? $plans->first())
    {{-- 1.1.17: o preço de cada opção vem do banco (painel do proprietário) nas duas modalidades; ui.js troca o texto ao mudar a cobrança --}}
    <div class="field"><label for="plan">Plano</label><select id="plan" name="plan" data-plan-prices>@foreach ($plans as $p)
      @php($ai = $p->aiOffer())
      @php($base = $p->name.($ai ? ' — sem IA' : ''))
      <option value="{{ $p->code }}" data-nome="{{ $base }}" data-mensal="{{ $p->priceLabel('monthly') }}" data-anual="{{ $p->priceLabel('yearly') }}" @selected(old('plan', $selected ?? 'profissional') === $p->code)>{{ $base }} — {{ $p->priceLabel($cycleSel) }}</option>
      @if ($ai)
      @php($nomeIa = $p->name.' — com inteligência artificial')
      <option value="{{ $p->code }}|ia" data-nome="{{ $nomeIa }}" data-mensal="{{ $p->priceLabel('monthly', true) }}" data-anual="{{ $p->priceLabel('yearly', true) }}" @selected(old('plan') === $p->code.'|ia')>{{ $nomeIa }} — {{ $p->priceLabel($cycleSel, true) }}</option>
      @endif
    @endforeach</select></div>
    <div class="field"><label for="cycle">Cobrança</label><select id="cycle" name="cycle" data-plan-cycle="plan"><option value="monthly" @selected($cycleSel === 'monthly')>Mensal</option><option value="yearly" @selected($cycleSel === 'yearly')>Anual (desconto)</option></select></div>
    <p class="full small muted mt0" id="plan-price" aria-live="polite">Valor da cobrança: <b data-plan-price-value>{{ $selPlan ? $selPlan->priceLabel($cycleSel, $selOpt === 'ia' && $selPlan->aiOffer() !== null) : '—' }}</b> <span data-plan-price-note>(após o teste grátis)</span></p>
    <label class="inline-check full"><input type="hidden" name="two_factor" value="0"><input type="checkbox" name="two_factor" value="1" @checked(old('two_factor'))> Quero ativar a <b>verificação em duas etapas</b> (recomendado): além da senha, um código do aplicativo autenticador no celular. Pode ser ativada ou desativada depois, em Segurança.</label>
    <fieldset class="full rules"><legend class="small"><b>Relatórios automáticos</b> (pode mudar depois)</legend>
      <span class="small muted">Um resumo de cada CPF/CNPJ com receitas, despesas, saldo, principais categorias e sugestões de economia.</span>
      <div class="checks"><label><input type="hidden" name="report_weekly" value="0"><input type="checkbox" name="report_weekly" value="1" @checked(old('report_weekly', '1'))> Semanal (toda segunda-feira)</label>
        <label><input type="hidden" name="report_monthly" value="0"><input type="checkbox" name="report_monthly" value="1" @checked(old('report_monthly', '1'))> Mensal (todo dia 1º)</label></div>
      <div class="checks"><span class="small muted">Receber por:</span>
        <label><input type="hidden" name="report_whatsapp" value="0"><input type="checkbox" name="report_whatsapp" value="1" @checked(old('report_whatsapp', '1'))> WhatsApp</label>
        <label><input type="hidden" name="report_email" value="0"><input type="checkbox" name="report_email" value="1" @checked(old('report_email', '1'))> E-mail</label></div>
    </fieldset>
    <label class="inline-check full"><input type="checkbox" name="accept" value="1" required> Li e aceito os <a href="{{ route('terms') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ route('privacy') }}" target="_blank" rel="noopener">política de privacidade</a>.</label>
  </div>
  <div class="formacts"><button class="btn primary" type="submit">Criar minha conta</button></div>
</form>
@endsection
