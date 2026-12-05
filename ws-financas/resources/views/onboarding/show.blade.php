@extends('layouts.guest')
@section('title', 'Contratação — WS Finanças em Dia')
@section('tools')<form method="post" action="{{ route('logout') }}" class="inline">@csrf<button class="btn" type="submit">Sair</button></form>@endsection
@section('content')
@include('partials.stepper', ['current' => $step])
<div class="card onboarding" data-onboarding-status="{{ route('onboarding.status') }}" data-step="{{ $step }}">
@if (! $canManage && $step !== 'concluido')
  <h2>Contratação em andamento</h2>
  <p>O administrador da conta <b>{{ $account->name }}</b> ainda está concluindo a contratação. O acesso é liberado automaticamente após a confirmação do pagamento.</p>

@elseif ($step === 'plano')
  <h2>Escolha o plano</h2>
  <p class="muted mt0">Planos para <b>{{ $account->person_type === 'pf' ? 'pessoa física' : 'pessoa jurídica' }}</b>. Os valores são os vigentes; o pagamento é feito na etapa 4.</p>
  @if ($plans->isEmpty())
    <p class="err">Nenhum plano disponível para contratação no momento. <a href="{{ route('support') }}">Fale com o suporte</a>.</p>
  @else
  <form method="post" action="{{ route('onboarding.plan') }}" class="planform">@csrf
    @php($cyc = old('cycle', $sub?->cycle ?? 'monthly'))
    @php($cur = $sub?->plan?->code.($account->subscriptionWithAi() ? '|ia' : ''))
    <fieldset class="cycle-switch ptype"><legend class="sr">Modalidade</legend>
      <label class="choice"><input type="radio" name="cycle" value="monthly" id="cy-m" @checked($cyc !== 'yearly')><span><b>Mensal</b></span></label>
      <label class="choice"><input type="radio" name="cycle" value="yearly" id="cy-y" @checked($cyc === 'yearly')><span><b>Anual</b><small>pagamento único por 12 meses</small></span></label>
    </fieldset>
    <div class="plans">
    @foreach ($plans as $p)
      @foreach (array_filter([[$p->code, false], $p->sellsAi() ? [$p->code.'|ia', true] : null]) as [$val, $ai])
      <label class="plan-card"><span class="inline-check"><input type="radio" name="plan" value="{{ $val }}" required @checked(old('plan', $cur) === $val || ($loop->parent->first && $loop->first && ! $cur))> <b>{{ $p->name }}{{ $ai ? ' + inteligência artificial' : '' }}</b></span>
        <span class="price"><span class="p-m">{{ $p->priceLabel('monthly', $ai) }}</span><span class="p-y">{{ $p->priceLabel('yearly', $ai) }}</span></span>
        @if ($p->description)<span class="small muted">{{ $p->description }}</span>@endif
        <ul>
          <li>{{ $p->max_companies }} {{ $p->audience() === 'pf' ? 'CPF/perfil' : 'empresa(s)' }}</li>
          <li>{{ $p->max_users }} usuário(s)</li>
          @if ($p->whatsapp_messages_month)<li>{{ number_format($p->whatsapp_messages_month, 0, ',', '.') }} mensagens de WhatsApp/mês</li>@endif
        </ul>
      </label>
      @endforeach
    @endforeach
    </div>
    <button class="btn primary big" type="submit">Continuar</button>
  </form>
  @endif

@elseif ($step === 'whatsapp')
  <h2>Ative o seu WhatsApp</h2>
  <p class="muted mt0">Com o WhatsApp ativado você lança e consulta suas finanças por mensagem. Por segurança, <b>é você quem envia a primeira mensagem</b>: o WS Finanças em Dia nunca inicia a conversa.</p>
  @if ($activation && ! $activation->confirmed_at && ! $activation->expired())
    <div class="wa-box">
      <span>Celular: <b>final {{ $activation->phone_last4 }}</b></span>
      <span class="wa-code" aria-label="Código de ativação">{{ $activation->code }}</span>
      @if ($waLink)
        <a class="btn wa big" href="{{ $waLink }}" target="_blank" rel="noopener">Ativar meu WhatsApp</a>
        <span class="small muted">Abre o WhatsApp com a mensagem pronta. Toque em <b>enviar</b> sem alterar o texto. O código vale até {{ $activation->expires_at->timezone(config('app.timezone'))->format('H:i') }}.</span>
      @else
        <span class="small">Envie a mensagem <b>"{{ $activation->message() }}"</b> para o WhatsApp oficial do WS Finanças em Dia{{ $official ? ' ('.$official.')' : '' }}.</span>
      @endif
      <p class="status-line" data-wa-status aria-live="polite">⏳ Aguardando a sua mensagem…</p>
      <div class="acts">
        <form method="post" action="{{ route('onboarding.whatsapp.code') }}" class="inline">@csrf<button class="btn" type="submit">Gerar novo código</button></form>
        @if ($canSimulate)<form method="post" action="{{ route('onboarding.whatsapp.simulate') }}" class="inline">@csrf<button class="btn" type="submit">Simular envio (homologação)</button></form>@endif
      </div>
    </div>
    <details class="mt"><summary>Alterar o número</summary>
  @else
    @if ($activation && $activation->expired() && ! $activation->confirmed_at)<p class="err">⌛ O código anterior expirou. Gere um novo abaixo.</p>@endif
    <div>
  @endif
    <form method="post" action="{{ route('onboarding.whatsapp') }}" class="form">@csrf
      <div class="field full"><label for="wa-phone">Celular do WhatsApp com DDD</label><input id="wa-phone" name="phone" required inputmode="tel" autocomplete="tel" value="{{ old('phone', $phone ? \App\Services\WhatsApp\OfficialNumber::format(\App\Models\WhatsappContact::normalize($phone)) : '') }}" placeholder="(11) 98765-4321">
        @error('phone')<small class="err">{{ $message }}</small>@enderror</div>
      <label class="inline-check full"><input type="hidden" name="auto_messages" value="0"><input type="checkbox" name="auto_messages" value="1" @checked(old('auto_messages'))>
        <span>Autorizo receber pelo WhatsApp relatórios semanais e mensais, lembretes de contas, avisos de vencimento e avisos da assinatura. <span class="muted">(opcional; para parar, responda PARAR a qualquer momento)</span></span></label>
      <div class="formacts full"><button class="btn primary big" type="submit">{{ $activation && ! $activation->confirmed_at ? 'Gerar código para este número' : 'Gerar meu código' }}</button></div>
    </form>
  @if ($activation && ! $activation->confirmed_at && ! $activation->expired())</details>@else</div>@endif
  <form method="post" action="{{ route('onboarding.whatsapp.skip') }}" class="mt">@csrf<button class="btn link" type="submit">Ativar depois e seguir para o pagamento</button></form>

@elseif ($step === 'pagamento')
  <h2>Pagamento</h2>
  @if ($confirmed)<p class="status-line ok">✅ WhatsApp ativado (final {{ $activation?->phone_last4 }}).</p>@endif
  @if ($sub && $sub->plan)
  <p>Plano <b>{{ $sub->plan->name }}{{ $account->subscriptionWithAi() ? ' + IA' : '' }}</b> — <b>{{ $sub->plan->priceLabel($sub->cycle, $account->subscriptionWithAi()) }}</b> ({{ $sub->cycle === 'yearly' ? 'anual' : 'mensal' }}). <a href="{{ route('onboarding', ['trocar' => 1]) }}" data-change-plan>Trocar</a></p>
  @endif
  <p class="muted">Pague por <b>Pix</b>, <b>boleto</b> ou <b>cartão de crédito</b> na página segura de cobrança do Asaas. O acesso é liberado automaticamente assim que o pagamento for confirmado (Pix e cartão: em instantes; boleto: até 3 dias úteis).</p>
  @if ($invoice)
    <p>Cobrança de <b>R$ {{ number_format($invoice->amount_cents / 100, 2, ',', '.') }}</b> com vencimento em {{ $invoice->due_date?->format('d/m/Y') }}.</p>
    @if ($invoice->invoice_url)<a class="btn primary big" href="{{ $invoice->invoice_url }}" target="_blank" rel="noopener">Pagar agora</a>@endif
    @if ($canSimulate)<form method="post" action="{{ route('billing.simulate', $invoice) }}" class="mt">@csrf<button class="btn" type="submit">Simular pagamento (homologação)</button></form>@endif
  @else
    <form method="post" action="{{ route('onboarding.pay') }}">@csrf<button class="btn primary big" type="submit">Ir para o pagamento</button></form>
  @endif
  <p class="status-line" data-pay-status aria-live="polite">⏳ Aguardando a confirmação do pagamento…</p>
  @if (! $confirmed)<p class="small muted">Você ainda pode <a href="{{ route('onboarding', ['whatsapp' => 1]) }}">ativar o WhatsApp</a> agora ou depois.</p>@endif

@else
  <h2>✅ Acesso liberado!</h2>
  <p>Pagamento confirmado. Sua assinatura está ativa.</p>
  <a class="btn primary big" href="{{ route('app') }}">Começar a usar</a>
@endif
  <p class="small muted mt">Precisa de ajuda? <a href="{{ route('support') }}">Suporte</a> · <a href="{{ route('billing.show') }}">Assinatura e faturas</a></p>
</div>
@endsection
