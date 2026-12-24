@extends('layouts.app', ['title' => 'Marketing'])

@php
    use App\Core\Support\Format;
    use App\Modules\Marketing\Models\MarketingCampaign;
    $u = auth()->user();
@endphp

@section('content')
<div class="page-head">
    <div><h1>Marketing com IA</h1><p>Seis agentes trabalham em sequência: concorrentes, textos, criativos, vídeo sem aparecer, tráfego pago e organização. Nada é liberado sem aprovação.</p></div>
    <div class="row">
        @if ($config->provider === 'mock')<span class="badge badge-warning">MOCK — sem IA real</span>@endif
        @if ($u->hasPermission('marketing.gerenciar'))<a class="btn" href="{{ route('marketing.profile') }}">Perfil da empresa</a>@endif
    </div>
</div>

@if ($u->hasPermission('marketing.gerenciar'))
    @if (! $profile)
        <div class="alert alert-info">Para começar, <a href="{{ route('marketing.profile') }}">preencha o perfil de marketing da empresa</a>. É o que os agentes leem antes de trabalhar.</div>
    @else
        <section class="card mb-2">
            <div class="card__head"><h2>Nova campanha</h2></div>
            <form method="post" action="{{ route('marketing.store') }}" class="card__body form-grid">
                @csrf
                <x-field name="title" label="Nome da campanha" maxlength="150" placeholder="Ex.: Check-up de início de ano" required />
                <x-field name="budget" label="Verba total de anúncios (R$)" mask="money" inputmode="numeric" col="col-6" help="Vazio = só divulgação sem anúncio pago." />
                <div class="field col-12"><label for="mk-obj">O que você quer divulgar e qual o objetivo? *</label>
                    <textarea id="mk-obj" name="objective" class="input @error('objective') is-invalid @enderror" rows="3" maxlength="3000" required>{{ old('objective') }}</textarea>
                    @error('objective')<div class="field-error">{{ $message }}</div>@enderror</div>
                <fieldset class="field col-12 plain-fieldset"><legend>Onde divulgar *</legend>
                    <div class="row">@foreach (MarketingCampaign::CHANNELS as $k => $l)
                        <label class="check"><input type="checkbox" name="channels[]" value="{{ $k }}" @checked(in_array($k, old('channels', ['instagram']), true))><span>{{ $l }}</span></label>
                    @endforeach</div>
                    @error('channels')<div class="field-error">{{ $message }}</div>@enderror</fieldset>
                <x-field name="starts_on" label="Início" type="date" col="col-3" />
                <x-field name="ends_on" label="Fim" type="date" col="col-3" />
                <div class="col-12 form-actions"><button class="btn btn-primary" type="submit">Criar e acionar os agentes</button></div>
            </form>
        </section>
    @endif
@endif

<section class="card">
    <div class="card__head"><h2>Campanhas</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Campanha</th><th>Canais</th><th>Verba</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        @forelse ($campaigns as $c)
            <tr><td><strong>{{ $c->title }}</strong><div class="small muted">{{ $c->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} · {{ $c->creator?->name }}</div></td>
                <td class="small">{{ $c->channelNames() }}</td><td class="nowrap">{{ Format::money($c->budget_cents) }}</td>
                <td><span class="badge {{ MarketingCampaign::BADGES[$c->status] }}">{{ MarketingCampaign::STATUS[$c->status] }}</span>@if ($c->status === 'generating') <span class="small muted">{{ $c->done_count }}/6</span>@endif</td>
                <td class="actions"><a class="btn btn-sm" href="{{ route('marketing.show', $c) }}">Abrir</a></td></tr>
        @empty
            <tr><td colspan="5" class="empty">Nenhuma campanha ainda.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @include('partials.pagination', ['paginator' => $campaigns])
</section>
@endsection
