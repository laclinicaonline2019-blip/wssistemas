@extends('layouts.admin')
@section('title', 'Sistema e backups')
@section('content')
<div class="stats"><div class="stat"><label>Versão</label><b>{{ $version }}</b></div><div class="stat {{ $pending ? 'bad' : 'good' }}"><label>Migrações pendentes</label><b>{{ count($pending) }}</b></div></div>
@if ($pending)
<form class="card" method="post" action="{{ route('admin.system.migrate') }}" data-confirm="Aplicar as migrações pendentes agora?">@csrf
  <h3>Aplicar migrações pendentes</h3>
  <p class="small mt0">Use depois de uma atualização manual pelo Gerenciador de Arquivos. Um backup do banco é feito antes; o site fica em manutenção por alguns segundos.</p>
  <ul class="small">@foreach ($pending as $m)<li><code>{{ $m }}</code></li>@endforeach</ul>
  <div class="field"><label>Sua senha</label><input type="password" name="password" required autocomplete="current-password"></div>
  <button class="btn primary" type="submit">Aplicar migrações pendentes</button>
</form>
@endif
<div class="grid2">
  <div class="card"><h3>Prontidão</h3>
    <div class="table-wrap" style="border:0"><table class="t"><tbody>@foreach ($checks as $c)<tr><td><span class="pill {{ $c['ok'] ? 'ok' : 'warn' }}">{{ $c['ok'] ? 'OK' : 'Atenção' }}</span> {{ $c['item'] }}</td><td class="small muted">{{ $c['info'] }}</td></tr>@endforeach</tbody></table></div></div>
  <div style="display:flex;flex-direction:column;gap:14px">
    <div class="card"><h3>Auditoria</h3>
      @php($rep = $audit['report'])
      @php($head = $audit['head'])
      <p class="mt0 small">Registros: <b>{{ $audit['total'] }}</b> · Formato de gravação: <b>{{ $head ? 'v'.$head->write_version : 'v1 (estrutura 1.1.1 pendente)' }}</b>{{ $head && $head->write_version >= 2 ? ' desde '.$head->activated_v2_at : '' }}</p>
      @if ($audit['pending'])
        <p class="small mt0"><span class="pill warn">em andamento</span> {{ $audit['pending']['checked'] }} registros conferidos.</p>
      @elseif ($rep)
        @php($problems = count($rep['problemas'] ?? []))
        <p class="small mt0"><span class="pill {{ $problems ? 'bad' : 'ok' }}">{{ $problems ? 'problemas' : 'íntegra' }}</span>
          última verificação {{ \Carbon\Carbon::parse($rep['gerado_em'])->format('d/m/Y H:i') }} — {{ $rep['registros'] }} registros:
          @foreach (($rep['resumo'] ?? []) as $st => $n){{ \App\Core\Audit\ChainVerifier::LABELS[$st] ?? $st }}: {{ $n }}@if(! $loop->last) · @endif @endforeach</p>
        @if (!empty($rep['compatibilidade']))<details class="edit small"><summary>{{ count($rep['compatibilidade']) }} registro(s) v1 conferido(s) por compatibilidade</summary>
          <ul style="margin:6px 0 0;padding-left:18px">@foreach ($rep['compatibilidade'] as $c)<li>#{{ $c['id'] }} {{ $c['action'] }} — {{ $c['method'] }} ({{ $c['attempts'] }} tentativas)</li>@endforeach</ul></details>@endif
        @if ($problems)<ul class="small" style="margin:0;padding-left:18px">@foreach ($rep['problemas'] as $p)<li>#{{ $p['id'] }} {{ $p['action'] }} — <b>{{ \App\Core\Audit\ChainVerifier::LABELS[$p['status']] ?? $p['status'] }}</b> {{ $p['detail'] ?? '' }}</li>@endforeach</ul>@endif
        <p class="small muted mt0">Relatório assinado: storage/app/auditoria/{{ $rep['arquivo'] }}</p>
      @else
        <p class="small muted mt0">Ainda não verificada nesta versão.</p>
      @endif
      <form method="post" action="{{ route('admin.system.audit.verify') }}">@csrf<button class="btn sm primary" type="submit">{{ $audit['pending'] ? 'Continuar verificação' : 'Verificar auditoria' }}</button></form>
      <p class="small mt0 muted">Âncora diária por e-mail: {{ $audit['anchor'] ? 'última #'.$audit['anchor']['last_id'].' em '.$audit['anchor']['gerada_em'] : 'nenhuma ainda' }}.</p>
      <form method="post" action="{{ route('admin.system.audit.anchor') }}">@csrf<button class="btn sm" type="submit">Gerar e enviar âncora agora</button></form>
      <details class="edit"><summary>Conferir âncora recebida por e-mail</summary>
        <form method="post" action="{{ route('admin.system.audit.anchor_check') }}" class="form" style="margin-top:8px">@csrf
          <div class="field full"><label>Cole o bloco da âncora (entre BEGIN e END)</label><textarea name="ancora" required></textarea></div>
          <div class="formacts full"><button class="btn sm" type="submit">Conferir</button></div></form></details>
      @if ($head && $head->write_version < 2)
        <details class="edit"><summary>Ativar formato v2 (irreversível)</summary>
          <form method="post" action="{{ route('admin.system.audit.activate') }}" class="form" style="margin-top:8px">@csrf
            <p class="full small mt0">Ative só depois de validar a fase 1 em homologação. Após ativar, nenhum processo grava no formato antigo e não é possível voltar o sistema para versões anteriores à 1.1.1. {{ $audit['hasKey'] ? '' : 'Defina AUDIT_HMAC_KEY no .env antes.' }}</p>
            <div class="field"><label>Digite ATIVAR V2</label><input name="confirm" required autocomplete="off"></div>
            <div class="field"><label>Sua senha</label><input type="password" name="password" required autocomplete="current-password"></div>
            <div class="formacts full"><button class="btn danger" type="submit" @disabled(! $audit['hasKey'])>Ativar v2</button></div>
          </form></details>
      @endif
    </div>
    <div class="card"><h3>E-mail — convites e recuperação de senha</h3>
      <div class="table-wrap"><table class="t small"><tbody>
        @foreach ($mail['config'] as $c)<tr><td><span class="pill {{ $c['ok'] ? 'ok' : 'warn' }}">{{ $c['ok'] ? 'OK' : 'conferir' }}</span> {{ $c['item'] }}</td><td>{{ $c['info'] }}</td></tr>@endforeach
      </tbody></table></div>
      @if ($mail['last'])
        <p class="small mt0">Último envio ({{ str_replace('_', ' ', $mail['last']['contexto']) }}, {{ \Carbon\Carbon::parse($mail['last']['quando'])->format('d/m H:i') }}):
          @if ($mail['last']['ok'])<span class="pill ok">enviado</span>@else<span class="pill bad">falhou</span> {{ $mail['last']['erro'] }}<br><b>{{ $mail['last']['dica'] }}</b>@endif</p>
      @endif
      <form method="post" action="{{ route('admin.system.mail_test') }}">@csrf<button class="btn sm" type="submit">Enviar e-mail de teste para {{ auth()->user()->email }}</button></form>
    </div>
    <form class="card" method="post" action="{{ route('admin.system.whatsapp_number') }}" id="whatsapp-oficial">@csrf
      <h3>WhatsApp oficial do WS Finanças em Dia</h3>
      <p class="small mt0">Um único número atende todos os clientes (cada cliente é reconhecido pelo celular autorizado; dados e permissões continuam separados).
        Os clientes veem este número e os botões "Validar pelo WhatsApp" e "Abrir assistente financeiro no WhatsApp".
        Vale só para <b>esta instalação</b> ({{ config('wsf.stage') === 'production' ? 'produção' : 'homologação/testes' }}) — homologação e produção têm cada uma o seu.</p>
      @if ($wa['official'])
        <p class="small mt0">Em uso: <b>{{ $wa['official']['display'] }}</b> <span class="muted">({{ $wa['official']['source'] === 'painel' ? 'cadastrado aqui' : 'vindo do .env, WHATSAPP_DISPLAY_NUMBER' }})</span>
          · <a href="https://wa.me/{{ $wa['official']['digits'] }}" target="_blank" rel="noopener">testar o link</a></p>
      @else
        <div class="banner warn"><span>Nenhum número oficial configurado: os clientes veem um aviso e nenhum link de WhatsApp é gerado.</span></div>
      @endif
      <div class="form">
        <div class="field"><label for="wa-num">Número com DDI e DDD</label><input id="wa-num" name="numero" inputmode="tel" maxlength="30" placeholder="+55 (11) 98765-4321" value="{{ old('numero', $wa['official'] && $wa['official']['source'] === 'painel' ? $wa['official']['display'] : '') }}"></div>
      </div>
      <p class="small muted mt0">Use o mesmo número cadastrado na Meta (o do WHATSAPP_PHONE_NUMBER_ID desta instalação).</p>
      <div class="formacts"><button class="btn primary" type="submit" name="acao" value="salvar">Salvar número</button>
        @if ($wa['official'] && $wa['official']['source'] === 'painel')<button class="btn" type="submit" name="acao" value="remover">Remover</button>@endif</div>
    </form>
    <div class="card"><h3>WhatsApp — diagnóstico</h3>
      <p class="small mt0">Webhook: <code>{{ $wa['webhook'] }}</code> (exatamente assim na Meta, sem barra no final). Os valores das chaves nunca são exibidos.</p>
      <div class="table-wrap"><table class="t small"><tbody>
        @foreach ($wa['config'] as $c)<tr><td><span class="pill {{ $c['ok'] ? 'ok' : 'warn' }}">{{ $c['ok'] ? 'OK' : 'conferir' }}</span> {{ $c['item'] }}</td><td>{{ $c['info'] }}</td></tr>@endforeach
      </tbody></table></div>
      <details class="edit" @if($wa['events']) open @endif><summary>Últimos eventos do webhook ({{ count($wa['events']) }})</summary>
        @if ($wa['events'])
          <div class="table-wrap"><table class="t small"><thead><tr><th>Quando</th><th>Etapa</th><th>Detalhes (sem conteúdo)</th></tr></thead><tbody>
          @foreach ($wa['events'] as $e)<tr><td class="num">{{ $e['quando'] }}</td><td><span class="pill {{ $e['nivel'] === 'error' ? 'bad' : ($e['nivel'] === 'warning' ? 'warn' : 'ok') }}">{{ $e['etapa'] }}</span></td><td style="word-break:break-all">{{ \Illuminate\Support\Str::limit($e['dados'], 220) }}</td></tr>@endforeach
          </tbody></table></div>
        @else
          <p class="small muted">Nenhuma chamada da Meta chegou ao sistema ainda. Se a Meta mostra envio com sucesso, confira a URL acima, a inscrição do campo <b>messages</b> e se a mensagem foi enviada <b>para</b> o número da plataforma (mensagens enviadas pela Meta para o seu celular não passam pelo webhook).</p>
        @endif
      </details>
      <details class="edit"><summary>Últimas mensagens gravadas ({{ $wa['last']->count() }})</summary>
        <div class="table-wrap"><table class="t small"><thead><tr><th>Quando</th><th>Direção</th><th>Status</th><th>Intenção</th></tr></thead><tbody>
        @forelse ($wa['last'] as $m)<tr><td class="num">{{ $m->created_at?->format('d/m H:i:s') }}</td><td>{{ $m->direction === 'in' ? 'recebida' : 'enviada' }}</td><td>{{ $m->status }}</td><td>{{ $m->intent }}</td></tr>@empty<tr><td colspan="4" class="muted">nenhuma</td></tr>@endforelse
        </tbody></table></div></details>
    </div>
    <form class="card" method="post" action="{{ route('admin.system.settings') }}">@csrf<h3>Políticas comerciais</h3>
      <div class="form">
        <div class="field"><label>Teste grátis (dias)</label><input type="number" name="trial_days" min="0" max="90" value="{{ $settings['trial_days'] }}"></div>
        <div class="field"><label>Carência antes de suspender (dias)</label><input type="number" name="grace_days" min="0" max="60" value="{{ $settings['grace_days'] }}"></div>
        <div class="field full"><label>Guardar dados após cancelamento (dias)</label><input type="number" name="retention" min="30" max="3650" value="{{ $settings['retention'] }}"></div>
      </div><button class="btn primary" type="submit">Salvar</button></form>
  </div>
</div>
<section class="block"><div class="blockhead"><h2>Backups</h2>
  <form method="post" action="{{ route('admin.system.backup') }}">@csrf<button class="btn primary" type="submit">Gerar backup agora e testar restauração</button></form></div>
<p class="small muted mt0">Automático: banco diário às 02:10; teste de restauração semanal. Arquivos criptografados (AES-256) em storage/app/backups — copie regularmente para fora do servidor (ver docs/BACKUP.md).</p>
<div class="table-wrap"><table class="t"><thead><tr><th>Arquivo</th><th class="n">Tamanho</th><th>Data</th></tr></thead><tbody>
@forelse ($files as $f)<tr><td>{{ $f['name'] }}</td><td class="n">{{ number_format($f['size']/1024, 1, ',', '.') }} KB</td><td>{{ date('d/m/Y H:i', $f['at']) }}</td></tr>@empty<tr><td colspan="3" class="muted">Nenhum backup ainda.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
