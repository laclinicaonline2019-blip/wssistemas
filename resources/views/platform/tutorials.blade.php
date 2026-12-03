@extends('layouts.app', ['title' => 'Tutoriais em vídeo'])


@section('content')
<div class="page-head">
    <div>
        <h1>Tutoriais em vídeo</h1>
        <p>Os vídeos cadastrados aqui aparecem para <strong>todas as clínicas</strong> em "Ajuda e tutoriais". Use links do YouTube (pode ser "não listado") ou do Vimeo. Ligue o vídeo a uma tela para ele abrir no botão "Ajuda" daquela tela.</p>
    </div>
</div>

<div class="grid grid-2">
    <form method="post" action="{{ route('platform.tutorials.store') }}" class="card">
        @csrf
        <div class="card__head"><h2>Novo vídeo</h2></div>
        <div class="card__body form-grid">
            <div class="field col-12"><label for="n-title">Título</label><input id="n-title" name="title" class="input @error('title') is-invalid @enderror" maxlength="150" required value="{{ old('title') }}">@error('title')<div class="field-error">{{ $message }}</div>@enderror</div>
            <div class="field col-12"><label for="n-url">Link do vídeo (YouTube ou Vimeo)</label><input id="n-url" name="url" type="url" class="input @error('url') is-invalid @enderror" placeholder="https://www.youtube.com/watch?v=…" required value="{{ old('url') }}">@error('url')<div class="field-error">{{ $message }}</div>@enderror</div>
            <div class="field col-6"><label for="n-screen">Tela do sistema</label>
                <select id="n-screen" name="screen" class="input"><option value="">Geral</option>@foreach ($screens as $k => $l)<option value="{{ $k }}" @selected(old('screen') === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="field col-3"><label for="n-dur">Duração (min)</label><input id="n-dur" name="duration_minutes" type="number" min="1" max="600" class="input" value="{{ old('duration_minutes') }}"></div>
            <div class="field col-3"><label for="n-pos">Ordem</label><input id="n-pos" name="position" type="number" min="0" max="9999" class="input" value="{{ old('position', 0) }}"></div>
            <div class="field col-12"><label for="n-desc">Descrição</label><textarea id="n-desc" name="description" class="input" rows="3" maxlength="2000">{{ old('description') }}</textarea></div>
            <label class="check col-12"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span>Publicado (visível para as clínicas)</span></label>
            <div class="col-12 form-actions"><button class="btn btn-primary" type="submit">Publicar vídeo</button></div>
        </div>
    </form>

    <section class="card">
        <div class="card__head"><h2>Dicas de gravação</h2></div>
        <div class="card__body small">
            <ul>
                <li>Vídeos curtos (2 a 5 minutos), um assunto por vídeo.</li>
                <li>Grave com os dados de demonstração — nunca com dados reais de pacientes.</li>
                <li>Comece por "Primeiros passos": cadastrar médicos, montar a agenda, marcar a primeira consulta.</li>
                <li>No YouTube, use a visibilidade "Não listado" para o vídeo só aparecer dentro do sistema.</li>
            </ul>
        </div>
    </section>
</div>

<section class="card mt-2">
    <div class="card__head"><h2>Vídeos cadastrados</h2><span class="badge">{{ $videos->count() }}</span></div>
    @forelse ($videos as $v)
        <details class="help-admin">
            <summary>
                <span class="badge {{ $v->is_active ? 'badge-success' : '' }}">{{ $v->is_active ? 'Publicado' : 'Oculto' }}</span>
                <strong>{{ $v->title }}</strong>
                <span class="small muted">· {{ $v->screenLabel() ?? 'Geral' }} · {{ $v->provider === 'vimeo' ? 'Vimeo' : 'YouTube' }} · ordem {{ $v->position }}</span>
            </summary>
            <form method="post" action="{{ route('platform.tutorials.update', $v) }}" class="form-grid card__body">
                @csrf @method('put')
                <div class="field col-6"><label>Título</label><input name="title" class="input" maxlength="150" required value="{{ $v->title }}"></div>
                <div class="field col-6"><label>Link</label><input name="url" type="url" class="input" required value="{{ $v->url }}"></div>
                <div class="field col-6"><label>Tela</label><select name="screen" class="input"><option value="">Geral</option>@foreach ($screens as $k => $l)<option value="{{ $k }}" @selected($v->screen === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="field col-3"><label>Duração (min)</label><input name="duration_minutes" type="number" min="1" max="600" class="input" value="{{ $v->duration_minutes }}"></div>
                <div class="field col-3"><label>Ordem</label><input name="position" type="number" min="0" max="9999" class="input" value="{{ $v->position }}"></div>
                <div class="field col-12"><label>Descrição</label><textarea name="description" class="input" rows="2" maxlength="2000">{{ $v->description }}</textarea></div>
                <label class="check col-12"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v->is_active)><span>Publicado</span></label>
                <div class="col-12 form-actions"><button class="btn btn-primary btn-sm" type="submit">Salvar</button></div>
            </form>
            <form method="post" action="{{ route('platform.tutorials.destroy', $v) }}" class="card__body" data-confirm="Remover o vídeo &quot;{{ $v->title }}&quot;?">
                @csrf @method('delete')
                <button class="btn btn-danger btn-sm" type="submit">Remover vídeo</button>
            </form>
        </details>
    @empty
        <div class="empty">Nenhum vídeo cadastrado ainda.</div>
    @endforelse
</section>
@endsection
