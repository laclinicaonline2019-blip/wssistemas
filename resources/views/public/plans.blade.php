@extends('layouts.public', ['title' => 'Planos e preços', 'metaDescription' => 'Sistema de gestão para clínicas: agenda, prontuário, financeiro, convênios, WhatsApp e atendimento com IA. Teste grátis.'])

@php
    use App\Core\Support\Format;
    $features = [
        'Agenda, fila e painel de chamada', 'Prontuário, receitas e atestados', 'Financeiro, caixa e repasse médico',
        'Convênios e guias TISS', 'Portal do paciente', 'Conciliação bancária',
    ];
    $limit = fn ($v, string $one, string $many) => $v === null ? 'ilimitados' : $v.' '.($v == 1 ? $one : $many);
@endphp

@section('content')
<section class="public-hero">
    <h1>Gestão completa para a sua clínica</h1>
    <p>Agenda, prontuário, financeiro, convênios, WhatsApp e atendimento com inteligência artificial — tudo em um só sistema, na nuvem, com os dados da sua clínica isolados e protegidos (LGPD).</p>
    <div class="cycle-toggle" role="radiogroup" aria-label="Forma de pagamento">
        <label><input type="radio" name="view-cycle" value="monthly" checked data-cycle-switch> Mensal</label>
        <label><input type="radio" name="view-cycle" value="yearly" data-cycle-switch> Anual</label>
    </div>
</section>

@if ($plans->isEmpty())
    <div class="card"><div class="empty">Nenhum plano disponível no momento. Fale com a nossa equipe.</div></div>
@else
<div class="pricing" data-pricing>
    @foreach ($plans as $p)
        @php
            $yearlyMonthly = (int) round($p->price_yearly_cents / 12);
            $saving = $p->price_monthly_cents > 0 ? (int) round(100 - ($p->price_yearly_cents / ($p->price_monthly_cents * 12)) * 100) : 0;
            $featured = $loop->count >= 3 && $loop->iteration === 2;
        @endphp
        <article class="card plan {{ $featured ? 'plan--featured' : '' }}">
            @if ($featured)<span class="badge badge-primary plan__tag">Mais escolhido</span>@endif
            <h2>{{ $p->name }}</h2>
            @if ($p->description)<p class="small muted">{{ $p->description }}</p>@endif
            <div class="plan__price" data-cycle="monthly"><strong>{{ Format::money($p->price_monthly_cents) }}</strong><span>/mês</span></div>
            <div class="plan__price" data-cycle="yearly" hidden><strong>{{ Format::money($yearlyMonthly) }}</strong><span>/mês</span>
                <div class="small muted">{{ Format::money($p->price_yearly_cents) }} por ano @if ($saving > 0)· economize {{ $saving }}%@endif</div></div>
            @if ($p->trial_days)<p class="plan__trial">{{ $p->trial_days }} dias grátis para testar</p>@endif
            <ul class="plan__list">
                <li>{{ $limit($p->limit('max_users'), 'usuário', 'usuários') }}</li>
                <li>{{ $limit($p->limit('max_doctors'), 'médico', 'médicos') }}</li>
                <li>{{ $limit($p->limit('max_branches'), 'unidade', 'unidades') }}</li>
                @if ($p->limit('storage_mb'))<li>{{ $p->limit('storage_mb') >= 1024 ? round($p->limit('storage_mb') / 1024).' GB' : $p->limit('storage_mb').' MB' }} para arquivos</li>@endif
                <li class="{{ $p->limit('whatsapp_enabled') ? '' : 'is-off' }}">WhatsApp: lembretes e confirmação automática</li>
                <li class="{{ $p->limit('ai_enabled') ? '' : 'is-off' }}">Recepcionista virtual com IA</li>
            </ul>
            @if ($signupEnabled)
                <a class="btn {{ $featured ? 'btn-brand' : 'btn-primary' }} btn-block" data-plan-link
                   href="{{ route('public.signup', ['plano' => $p->code]) }}" data-href-monthly="{{ route('public.signup', ['plano' => $p->code, 'ciclo' => 'monthly']) }}" data-href-yearly="{{ route('public.signup', ['plano' => $p->code, 'ciclo' => 'yearly']) }}">{{ $p->trial_days ? 'Começar teste grátis' : 'Contratar' }}</a>
            @endif
        </article>
    @endforeach
</div>
@endif

<section class="card mt-3">
    <div class="card__body">
        <h2>Todos os planos incluem</h2>
        <ul class="feature-grid">@foreach ($features as $f)<li>{{ $f }}</li>@endforeach</ul>
        <p class="small muted mt-2">Sem fidelidade: cancele quando quiser, o acesso vale até o fim do período pago. Pagamento por PIX, boleto ou cartão. Atualizações incluídas, para todas as clínicas, sem custo extra.</p>
    </div>
</section>
@endsection
