@extends('layouts.app', ['title' => $campaign->title])

@php
    use App\Core\Support\Format;
    use App\Modules\Marketing\Models\MarketingCampaign;
    use App\Modules\Marketing\Models\MarketingImage;
    use App\Modules\Marketing\Services\MarketingAgents;
    $u = auth()->user();
    $manage = $u->hasPermission('marketing.gerenciar');
    $approver = $u->hasPermission('marketing.aprovar');
    $review = $campaign->status === 'review';
    $released = $campaign->isReleased();
    $photosOpen = $manage && in_array($campaign->status, ['generating', 'review', 'failed'], true);
    $local = fn ($d) => $d?->timezone('America/Sao_Paulo')->format('d/m/Y H:i');
    $stepBadge = ['pending' => ['', 'na fila'], 'running' => ['badge-info', 'trabalhando'], 'done' => ['badge-success', 'pronto'], 'failed' => ['badge-danger', 'falhou']];
    $analysis = $steps->get('resultados');
    $stuck = $campaign->status === 'generating' && ($steps->contains(fn ($s) => $s->isStale()) || $campaign->updated_at->lt(now()->subMinutes(15)));
@endphp

@section('content')
@if ($working)<div data-autorefresh="15"></div>@endif
<div class="page-head">
    <div><h1>{{ $campaign->title }}</h1><p>{{ $campaign->channelNames() }} · Verba {{ Format::money($campaign->budget_cents) }}@if ($campaign->starts_on) · {{ $campaign->starts_on->format('d/m/Y') }}{{ $campaign->ends_on ? ' a '.$campaign->ends_on->format('d/m/Y') : '' }}@endif</p></div>
    <div class="row"><span class="badge {{ MarketingCampaign::BADGES[$campaign->status] }}">{{ MarketingCampaign::STATUS[$campaign->status] }}</span>
        <a class="btn" href="{{ route('marketing.index') }}">Voltar</a></div>
</div>

@if ($errors->any())<div class="alert alert-error">{{ $errors->first() }}</div>@endif
@if ($isMock)<div class="alert alert-warning">Modo MOCK: textos simulados, sem IA real. Escolha Claude ou ChatGPT em Atendimento IA.</div>@endif

<section class="card mb-2">
    <div class="card__head"><h2>Andamento dos agentes</h2></div>
    <div class="card__body stack">
        <p class="prewrap mb-0"><strong>Objetivo:</strong> {{ $campaign->objective }}</p>
        <div class="row">@foreach (MarketingAgents::PIPELINE as $a)
            @php [$cls, $txt] = $stepBadge[$steps[$a]->status]; @endphp
            <span class="badge {{ $cls }}">{{ $labels[$a] }}: {{ $txt }}</span>
        @endforeach</div>
        @foreach ($steps->where('status', 'failed') as $s)<div class="alert alert-error mb-0">{{ $labels[$s->agent] }}: {{ $s->error }}</div>@endforeach
        @if ($manage && ($campaign->status === 'failed' || $stuck))
            <form method="post" action="{{ route('marketing.retry', $campaign) }}">@csrf<button class="btn btn-primary" type="submit">Continuar de onde parou</button></form>
        @endif
        @if ($campaign->decided_at)
            <p class="small mb-0">{{ $campaign->status === 'rejected' ? 'Reprovada' : 'Aprovada' }} por <strong>{{ $campaign->decider?->name }}</strong> em {{ $local($campaign->decided_at) }}{{ $campaign->decision_note ? ' — '.$campaign->decision_note : '' }}</p>
        @endif
    </div>
</section>

@if ($review || $released)
<section class="card mb-2">
    <div class="card__head"><h2>{{ $review ? 'Aprovação da divulgação' : 'Material liberado' }}</h2></div>
    <div class="card__body stack">
        @if ($alerts || $hasBlanks)
            <div class="alert alert-warning mb-0"><strong>Confira antes de {{ $review ? 'aprovar' : 'divulgar' }}:</strong>
                <ul class="list">@foreach ($alerts as $a)<li>{{ $a }}</li>@endforeach @if ($hasBlanks)<li>Há trechos marcados com [PREENCHER] para completar.</li>@endif</ul></div>
        @endif
        @if ($review)
            <p class="help mb-0">O sistema aponta expressões de risco, mas a conferência das regras do conselho profissional (CFM, CFO…) é de quem aprova.</p>
            @if ($approver)
                <form method="post" action="{{ route('marketing.approve', $campaign) }}" class="stack" data-confirm="Aprovar esta campanha para divulgação?">
                    @csrf <input type="hidden" name="hash" value="{{ $hash }}">
                    <label class="check"><input type="checkbox" name="reviewed" value="1" required><span>Revisei os textos, os criativos, o vídeo e o plano de anúncios de até {{ Format::money($campaign->budget_cents) }}.</span></label>
                    <div><button class="btn btn-primary" type="submit">Aprovar divulgação</button></div>
                </form>
            @else<p class="mb-0">Aguardando alguém com permissão de aprovação.</p>@endif
        @else
            <p class="mb-0">A publicação nas redes e nos anúncios é feita por você, com o material abaixo.@if ($campaign->published_at) Divulgação registrada em {{ $local($campaign->published_at) }}.@endif @if ($campaign->published_url)<a href="{{ $campaign->published_url }}" target="_blank" rel="noopener noreferrer">Ver publicação</a>@endif</p>
            <div><a class="btn btn-primary" href="{{ route('marketing.export', $campaign) }}">Baixar textos aprovados</a></div>
            @if ($manage && $campaign->status === 'approved')
                <form method="post" action="{{ route('marketing.publish', $campaign) }}" class="form-grid">@csrf
                    <x-field name="published_url" label="Link da publicação (opcional)" type="url" maxlength="500" />
                    <div class="col-12"><button class="btn" type="submit">Marcar como divulgada</button></div></form>
            @endif
        @endif
        @if ($approver && in_array($campaign->status, ['review', 'approved'], true))
            <details class="inline-details"><summary class="btn btn-sm">{{ $review ? 'Reprovar' : 'Cancelar a aprovação' }}</summary>
                <form method="post" action="{{ route('marketing.reject', $campaign) }}" class="form-grid mt-2">@csrf
                    <x-field name="note" label="Motivo" col="col-12" maxlength="1000" required />
                    <div class="col-12"><button class="btn btn-danger" type="submit">Confirmar</button></div></form></details>
        @endif
    </div>
</section>
@endif

@if ($manage && in_array($campaign->status, ['review', 'rejected'], true))
<section class="card mb-2">
    <div class="card__head"><h2>Pedir ajuste a um agente</h2></div>
    <form method="post" action="{{ route('marketing.change', $campaign) }}" class="card__body form-grid">@csrf
        <div class="field col-4"><label for="mk-agent">Agente</label><select id="mk-agent" name="agent" class="input">@foreach (MarketingAgents::PIPELINE as $a)<option value="{{ $a }}">{{ $labels[$a] }}</option>@endforeach</select></div>
        <x-field name="feedback" label="O que mudar?" col="col-8" maxlength="1000" placeholder="Ex.: deixe os textos mais curtos e fale do horário aos sábados" required />
        <div class="col-12"><button class="btn" type="submit">Enviar ajuste</button></div>
    </form>
</section>
@endif

@if ($video)
<section class="card mb-2" id="video">
    <div class="card__head"><h2>{{ $labels['video'] }}</h2></div>
    <div class="card__body">
        <div class="video-layout" data-video data-token="{{ csrf_token() }}" data-name="video-{{ \Illuminate\Support\Str::slug($campaign->title) ?: 'campanha' }}"
             data-brand="{{ $campaign->company->trade_name ?: $campaign->company->legal_name }}" data-narration="{{ $narration && $manage ? route('marketing.narration', [$campaign, 'SCENE']) : '' }}"
             data-images="{{ $campaign->images->map(fn ($i) => route('marketing.images.show', [$campaign, $i]))->toJson(JSON_UNESCAPED_SLASHES) }}" data-scenes="{{ json_encode($video['cenas'], JSON_UNESCAPED_UNICODE) }}">
            <canvas class="video-canvas" width="1080" height="1920" role="img" aria-label="Prévia do vídeo"></canvas>
            <div class="stack grow">
                <p class="mb-0">Ninguém aparece: o vídeo usa textos animados{{ $campaign->images->isNotEmpty() ? ', suas fotos' : '' }}{{ $narration ? ' e narração por voz de IA' : '' }}.</p>
                @unless ($narration)<p class="help mb-0">Sem narração: para ter voz, informe a chave da OpenAI para áudio em Atendimento IA.</p>@endunless
                <div class="field"><label for="mk-format">Formato</label><select id="mk-format" class="input w-auto" data-video-format>
                    <option value="1080x1920">Vertical (Reels, Stories, TikTok)</option><option value="1080x1080">Quadrado (feed)</option><option value="1920x1080">Horizontal (YouTube)</option></select></div>
                <div class="row"><button class="btn" type="button" data-video-play>Ver prévia</button>
                    @if ($released)<button class="btn btn-primary" type="button" data-video-record>Gerar e baixar vídeo</button>@endif</div>
                <p class="help mb-0" data-video-status role="status">{{ $released ? 'A gravação leva o tempo do vídeo. Mantenha esta aba aberta e visível.' : 'O arquivo do vídeo é liberado depois da aprovação.' }}</p>
                @if ($photosOpen)
                    <form method="post" action="{{ route('marketing.images.store', $campaign) }}" enctype="multipart/form-data" class="row">@csrf
                        <label class="sr-only" for="mk-img">Foto de fundo</label><input id="mk-img" class="input w-auto" type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
                        <button class="btn" type="submit">Adicionar foto</button></form>
                    <p class="help mb-0">Até {{ MarketingImage::MAX }} fotos (5 MB cada): fachada, consultório, equipamentos. Não use fotos de pacientes.</p>
                @endif
                @foreach ($campaign->images as $img)
                    <div class="row"><img class="video-thumb" src="{{ route('marketing.images.show', [$campaign, $img]) }}" alt="Foto {{ $loop->iteration }} do vídeo">
                        @if ($photosOpen)<form method="post" action="{{ route('marketing.images.destroy', [$campaign, $img]) }}">@csrf @method('delete')<button class="btn btn-sm" type="submit">Remover foto {{ $loop->iteration }}</button></form>@endif</div>
                @endforeach
            </div>
        </div>
        <h3 class="mt-2">Roteiro</h3>
        @if ($review && $manage)
            <form method="post" action="{{ route('marketing.edit', [$campaign, 'video']) }}" class="stack">@csrf @method('put')
                @foreach ($video['cenas'] as $i => $s)
                    <fieldset class="form-grid plain-fieldset"><legend>Cena {{ $i + 1 }}</legend>
                        <x-field :name="'cenas['.$i.'][texto]'" label="Texto na tela (vazio remove a cena)" col="col-5" :value="$s['texto']" maxlength="120" />
                        <x-field :name="'cenas['.$i.'][narracao]'" label="Narração" col="col-5" :value="$s['narracao']" maxlength="400" />
                        <x-field :name="'cenas['.$i.'][segundos]'" label="Segundos" type="number" min="2" max="15" col="col-2" :value="$s['segundos']" required /></fieldset>
                @endforeach
                <div class="field"><label for="mk-leg">Legenda da publicação</label><textarea id="mk-leg" class="input" name="legenda" rows="3" maxlength="2000">{{ old('legenda', $video['legenda']) }}</textarea></div>
                <div><button class="btn" type="submit">Salvar roteiro</button></div>
            </form>
        @else<p class="prewrap">{{ $steps['video']->asText() }}</p>@endif
    </div>
</section>
@endif

@foreach (['copy', 'criativos', 'trafego', 'organizador', 'concorrentes'] as $a)
    @php $s = $steps[$a]; @endphp
    @if ($s->content)
    <section class="card mb-2">
        <div class="card__head"><h2>{{ $labels[$a] }}</h2></div>
        <div class="card__body">
            <div class="ai-text">{!! $s->asHtml() !!}</div>
            @if ($s->sources)
                <h3>Fontes</h3><ul class="list small">@foreach ($s->sources as $src)<li><a href="{{ $src['url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ $src['title'] }}</a></li>@endforeach</ul>
            @elseif ($a === 'concorrentes')<p class="help">Nenhuma fonte foi citada: confira as informações sobre concorrentes antes de usar.</p>@endif
            @if ($review && $manage)
                <details class="inline-details"><summary class="btn btn-sm">Editar</summary>
                    <form method="post" action="{{ route('marketing.edit', [$campaign, $a]) }}" class="stack mt-2">@csrf @method('put')
                        <label class="sr-only" for="ed-{{ $a }}">Conteúdo de {{ $labels[$a] }}</label>
                        <textarea id="ed-{{ $a }}" name="content" class="input" rows="16" maxlength="60000" required>{{ $s->content }}</textarea>
                        <div><button class="btn" type="submit">Salvar</button></div></form></details>
            @endif
        </div>
    </section>
    @endif
@endforeach

@if ($released)
<section class="card">
    <div class="card__head"><h2>Resultados</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Período</th><th>Canal</th><th class="t-right">Gasto</th><th class="t-right">Impressões</th><th class="t-right">Cliques</th><th class="t-right">Contatos</th><th class="t-right">Consultas</th><th class="t-right">Custo/clique</th><th class="t-right">Custo/contato</th></tr></thead>
        <tbody>@forelse ($campaign->results as $r)
            <tr><td class="nowrap">{{ $r->period_start->format('d/m') }} a {{ $r->period_end->format('d/m/Y') }}</td><td>{{ MarketingCampaign::CHANNELS[$r->channel] ?? $r->channel }}</td>
                <td class="t-right nowrap">{{ Format::money($r->spend_cents) }}</td>
                @foreach (['impressions', 'clicks', 'leads', 'appointments'] as $k)<td class="t-right">{{ number_format($r->{$k}, 0, ',', '.') }}</td>@endforeach
                <td class="t-right nowrap">{{ $r->costPerClick() !== null ? Format::money($r->costPerClick()) : '—' }}</td><td class="t-right nowrap">{{ $r->costPerLead() !== null ? Format::money($r->costPerLead()) : '—' }}</td></tr>
        @empty<tr><td colspan="9" class="empty">Nenhum resultado informado.</td></tr>@endforelse</tbody></table></div>
    <div class="card__body stack">
        @if ($manage)
            <form method="post" action="{{ route('marketing.results.store', $campaign) }}" class="form-grid">@csrf
                <div class="field col-3"><label for="mk-ch">Canal</label><select id="mk-ch" name="channel" class="input">@foreach ($campaign->channels as $c)<option value="{{ $c }}">{{ MarketingCampaign::CHANNELS[$c] ?? $c }}</option>@endforeach</select></div>
                <x-field name="period_start" label="De" type="date" col="col-3" required /><x-field name="period_end" label="Até" type="date" col="col-3" required />
                <x-field name="spend" label="Gasto (R$)" mask="money" inputmode="numeric" col="col-3" />
                <x-field name="impressions" label="Impressões" type="number" min="0" col="col-3" /><x-field name="clicks" label="Cliques" type="number" min="0" col="col-3" />
                <x-field name="leads" label="Contatos" type="number" min="0" col="col-3" /><x-field name="appointments" label="Consultas marcadas" type="number" min="0" col="col-3" />
                <x-field name="revenue" label="Faturamento (R$)" mask="money" inputmode="numeric" col="col-3" />
                <div class="col-12"><button class="btn" type="submit">Adicionar resultado</button></div></form>
            @if ($campaign->results->isNotEmpty() && ! in_array($analysis?->status, ['pending', 'running'], true))
                <form method="post" action="{{ route('marketing.analyze', $campaign) }}">@csrf<button class="btn btn-primary" type="submit">Pedir análise ao agente</button></form>
            @endif
        @endif
        @if (in_array($analysis?->status, ['pending', 'running'], true))<p>O agente está analisando os resultados…</p>
        @elseif ($analysis?->content)<h3>{{ $labels['resultados'] }}</h3><div class="ai-text">{!! $analysis->asHtml() !!}</div>@endif
    </div>
</section>
@endif
@if ($video)<script src="{{ asset('assets/js/marketing-video.js') }}?v={{ filemtime(public_path('assets/js/marketing-video.js')) }}" defer></script>@endif
@endsection
