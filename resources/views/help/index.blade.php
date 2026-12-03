@extends('layouts.app', ['title' => 'Ajuda e tutoriais'])

@section('content')
<div class="page-head">
    <div>
        <h1>Ajuda e tutoriais</h1>
        <p>{{ $screenLabel ? 'Vídeos sobre: '.$screenLabel : 'Vídeos curtos que mostram como usar cada parte do sistema.' }}</p>
    </div>
    <form method="get" class="row" role="search">
        @if ($screen)<input type="hidden" name="tela" value="{{ $screen }}">@endif
        <label class="sr-only" for="help-q">Buscar vídeo</label>
        <input id="help-q" name="q" type="search" class="input w-auto" placeholder="Buscar vídeo…" value="{{ $q }}">
        <button class="btn" type="submit">Buscar</button>
    </form>
</div>

@if ($missing && $total > 0)
    <div class="alert alert-info mb-2">Ainda não há vídeo específico para <strong>{{ $missing }}</strong>. Veja abaixo os demais tutoriais.</div>
@endif

@if ($available->isNotEmpty())
    <nav class="chips mb-2" aria-label="Filtrar por tela">
        <a class="badge {{ $screen ? '' : 'badge-primary' }}" href="{{ route('help.index', array_filter(['q' => $q])) }}">Todos</a>
        @foreach ($available as $key => $label)
            <a class="badge {{ $screen === $key ? 'badge-primary' : '' }}" href="{{ route('help.index', array_filter(['tela' => $key, 'q' => $q])) }}">{{ $label }}</a>
        @endforeach
    </nav>
@endif

@forelse ($groups as $key => $group)
    <section class="mb-2" id="tela-{{ $key }}">
        <h2 class="help-group">{{ $group['label'] }}</h2>
        <div class="grid grid-3">
            @foreach ($group['videos'] as $v)
                <article class="card help-video" id="video-{{ $v->id }}">
                    <div class="help-video__player">
                        <iframe src="{{ $v->embedUrl() }}" title="{{ $v->title }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"
                                allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
                    </div>
                    <div class="card__body">
                        <h3>{{ $v->title }}</h3>
                        @if ($v->duration_minutes)<div class="small muted">{{ $v->duration_minutes }} min</div>@endif
                        @if ($v->description)<p class="small">{!! nl2br(e($v->description)) !!}</p>@endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@empty
    <div class="card"><div class="empty">
        @if ($q !== '' || $screen)
            Nenhum vídeo encontrado. <a href="{{ route('help.index') }}">Ver todos os vídeos</a>
        @else
            Os vídeos de ajuda ainda estão sendo preparados. Em caso de dúvida, fale com o suporte.
        @endif
    </div></div>
@endforelse
@endsection
