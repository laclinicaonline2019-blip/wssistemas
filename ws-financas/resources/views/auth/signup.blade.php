@extends('layouts.guest')
@section('title', 'Assine agora — WS Finanças em Dia')
@section('tools')<a class="btn" href="{{ route('login') }}">Já tenho conta</a>@endsection
@section('content')
{{-- 1.1.18 — sem teste grátis: dados → plano → WhatsApp → pagamento → liberação automática. Mobile first. --}}
@include('partials.stepper', ['current' => 'dados'])
<form class="card signup" method="post" action="{{ route('signup') }}" novalidate>@csrf
  <input type="hidden" name="plan" value="{{ old('plan', $selected) }}">
  @if ($cycle || old('cycle'))<input type="hidden" name="cycle" value="{{ old('cycle', $cycle) }}">@endif
  <h2>Assine agora</h2>
  <p class="muted mt0">Preencha seus dados. Em seguida você escolhe o plano, ativa o WhatsApp e paga por Pix, boleto ou cartão. O acesso é liberado automaticamente assim que o pagamento for confirmado.</p>

  <fieldset class="ptype" aria-describedby="ptype-help">
    <legend><b>Para quem é a conta?</b></legend>
    <label class="choice"><input type="radio" name="person_type" value="pf" id="pt-pf" required @checked(old('person_type', $type) === 'pf')>
      <span><b>Pessoa física</b><small>Finanças pessoais e da família, com CPF.</small></span></label>
    <label class="choice"><input type="radio" name="person_type" value="pj" id="pt-pj" @checked(old('person_type', $type) === 'pj')>
      <span><b>Pessoa jurídica</b><small>Empresa, MEI ou profissional com CNPJ.</small></span></label>
    <small id="ptype-help" class="muted">Os planos oferecidos na próxima etapa são os do tipo escolhido.</small>
  </fieldset>
  @error('person_type')<p class="err">{{ $message }}</p>@enderror

  <div class="form">
    <div class="field full"><label for="name"><span class="pf-only">Nome completo</span><span class="pj-only">Razão social ou nome da empresa</span><span class="pt-none">Nome completo ou razão social</span></label>
      <input id="name" name="name" required value="{{ old('name') }}" autocomplete="name"></div>
    <div class="field"><label for="document"><span class="pf-only">CPF</span><span class="pj-only">CNPJ</span><span class="pt-none">CPF ou CNPJ</span></label>
      <input id="document" name="document" required value="{{ old('document') }}" inputmode="numeric" autocomplete="off"></div>
    <div class="field pj-only"><label for="admin_name">Seu nome (responsável)</label><input id="admin_name" name="admin_name" value="{{ old('admin_name') }}" autocomplete="name"></div>
    <div class="field"><label for="phone">Celular do WhatsApp com DDD</label><input id="phone" name="phone" required value="{{ old('phone', '') }}" inputmode="tel" autocomplete="tel" placeholder="(11) 98765-4321"></div>
    <div class="field full"><label for="email">E-mail (será seu login)</label><input id="email" name="email" type="email" required value="{{ old('email') }}" autocomplete="email"></div>
    <div class="field"><label for="password">Senha</label><input id="password" name="password" type="password" required autocomplete="new-password"></div>
    <div class="field"><label for="password_confirmation">Repita a senha</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
    <p class="full small muted mt0">Senha com no mínimo 10 caracteres, letras maiúsculas e minúsculas, números e símbolos.</p>
    <label class="inline-check full"><input type="hidden" name="two_factor" value="0"><input type="checkbox" name="two_factor" value="1" @checked(old('two_factor'))> <span>Quero ativar a <b>verificação em duas etapas</b> (recomendado).</span></label>
    <label class="inline-check full"><input type="checkbox" name="accept" value="1" required @checked(old('accept'))> <span>Li e aceito os <a href="{{ route('terms') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ route('privacy') }}" target="_blank" rel="noopener">política de privacidade</a> (versão {{ \App\Support\Legal::TERMS_VERSION }}).</span></label>
  </div>
  <div class="formacts"><button class="btn primary big" type="submit">Criar minha conta</button></div>
  <p class="small muted">O uso do sistema começa após a confirmação do pagamento. Dúvidas? <a href="{{ route('support') }}">Fale com o suporte</a>.</p>
</form>
@endsection
