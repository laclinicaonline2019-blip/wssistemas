@extends('layouts.public', ['title' => 'Contratar', 'robots' => 'noindex, nofollow'])

@php use App\Core\Support\Format; use App\Modules\Billing\Models\Subscription; @endphp

@section('content')
<div class="signup">
    <div>
        <h1>Crie a conta da sua clínica</h1>
        <p class="muted">Leva 2 minutos. Você entra no sistema assim que terminar.</p>

        @include('partials.flash')

        <form method="post" action="{{ route('public.signup.store') }}" class="card" novalidate>
            @csrf
            <input type="hidden" name="form_token" value="{{ $formToken }}">
            <div class="hp" aria-hidden="true"><label for="website">Não preencha</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>

            <fieldset class="card__body form-grid">
                <legend class="col-12"><h2>1. Plano</h2></legend>
                <div class="field col-7">
                    <label for="plan">Plano</label>
                    <select id="plan" name="plan" class="input @error('plan') is-invalid @enderror" required>
                        @foreach ($plans as $p)
                            <option value="{{ $p->code }}" @selected(old('plan', $selected->code) === $p->code)>{{ $p->name }} — {{ Format::money($p->price_monthly_cents) }}/mês ou {{ Format::money($p->price_yearly_cents) }}/ano</option>
                        @endforeach
                    </select>
                    @error('plan')<div class="field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="field col-5">
                    <label for="cycle">Pagamento</label>
                    <select id="cycle" name="cycle" class="input">
                        @foreach (Subscription::CYCLES as $k => $l)<option value="{{ $k }}" @selected(old('cycle', $cycle) === $k)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                @if ($selected->trial_days)
                    <p class="col-12 small muted">Você começa com <strong>{{ $selected->trial_days }} dias grátis</strong>. A primeira fatura (PIX, boleto ou cartão) chega alguns dias antes do fim do teste; sem pagamento, o acesso é pausado — seus dados nunca são apagados.</p>
                @endif
            </fieldset>

            <fieldset class="card__body form-grid">
                <legend class="col-12"><h2>2. Clínica</h2></legend>
                <x-field name="trade_name" label="Nome da clínica" col="col-6" :required="true" maxlength="200" />
                <x-field name="legal_name" label="Razão social" col="col-6" :required="true" maxlength="200" />
                <x-field name="document" label="CNPJ" col="col-6" :required="true" mask="cnpj" inputmode="numeric" placeholder="00.000.000/0000-00" />
                <x-field name="phone" label="Telefone / WhatsApp" col="col-6" :required="true" mask="phone" inputmode="tel" placeholder="(11) 99999-0000" />
                <x-field name="city" label="Cidade" col="col-9" maxlength="100" />
                <x-field name="state" label="UF" col="col-3" maxlength="2" />
            </fieldset>

            <fieldset class="card__body form-grid">
                <legend class="col-12"><h2>3. Seu acesso (administrador)</h2></legend>
                <x-field name="admin_name" label="Seu nome" col="col-12" :required="true" maxlength="150" autocomplete="name" />
                <x-field name="admin_email" label="E-mail (será seu login)" col="col-12" type="email" :required="true" maxlength="190" autocomplete="email" />
                <div class="field col-6">
                    <label for="admin_password">Senha</label>
                    <input id="admin_password" name="admin_password" type="password" class="input @error('admin_password') is-invalid @enderror" required autocomplete="new-password" minlength="{{ config('wsfacilitsaude.security.password_min_length') }}">
                    @error('admin_password')<div class="field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="field col-6">
                    <label for="admin_password_confirmation">Repita a senha</label>
                    <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" class="input" required autocomplete="new-password">
                </div>
                <p class="col-12 small muted">Mínimo de {{ config('wsfacilitsaude.security.password_min_length') }} caracteres, com letras maiúsculas, minúsculas, números e símbolo.</p>

                <label class="check col-12">
                    <input type="checkbox" name="accept_terms" value="1" @checked(old('accept_terms')) required>
                    <span>Li e aceito os <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">Termos de Uso</a> e a <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">Política de Privacidade</a>, inclusive o tratamento de dados de saúde dos pacientes em nome da clínica (operador, LGPD).</span>
                </label>
                @error('accept_terms')<div class="field-error col-12" role="alert">{{ $message }}</div>@enderror
                @error('form_token')<div class="field-error col-12" role="alert">{{ $message }}</div>@enderror
                @error('website')<div class="field-error col-12" role="alert">{{ $message }}</div>@enderror

                <div class="col-12"><button type="submit" class="btn btn-brand btn-block">Criar conta da clínica</button></div>
                <p class="col-12 small muted">Já tem conta? <a href="{{ route('login') }}">Entrar</a></p>
            </fieldset>
        </form>
    </div>

    <aside class="signup__aside">
        <div class="card"><div class="card__body">
            <h2>O que acontece depois</h2>
            <ol class="small">
                <li>Você entra direto no sistema, como administrador da clínica.</li>
                <li>Cadastra médicos, agenda e equipe — os vídeos de ajuda mostram o passo a passo.</li>
                <li>Antes do fim do teste, recebe a fatura por e-mail e na tela "Assinatura".</li>
            </ol>
            <h2 class="mt-2">Seus dados protegidos</h2>
            <p class="small">Cada clínica tem os dados isolados: nenhuma outra clínica vê pacientes, agenda ou financeiro da sua. Acesso com registro de auditoria e backup criptografado.</p>
        </div></div>
    </aside>
</div>
@endsection
