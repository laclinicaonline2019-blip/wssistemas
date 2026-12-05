@extends('layouts.admin')
@section('title', 'Inteligência Artificial')
@section('content')
<div class="blockhead"><h2>Inteligência Artificial</h2><span class="small muted">Os cálculos são sempre feitos pelo sistema; a IA só interpreta mensagens e escreve orientações.</span></div>

@if ($legacy)
  <div class="banner info"><span>Hoje a IA usa a chave da Anthropic do arquivo .env (como na 1.1.8). Ao salvar a configuração abaixo, passa a valer o que for escolhido aqui.</span></div>
@endif
@if ($paused)
  <div class="banner warn"><span>Pausado automaticamente por falhas ou limite do fornecedor: {{ collect($paused)->map(fn ($c) => \App\Services\Ai\AiCatalog::name($c))->implode(', ') }}. Volta sozinho em alguns minutos (ou use "Testar conexão").</span></div>
@endif

@php($ext = \App\Services\Ai\AiGateway::externalEnabled())
<form class="card" method="post" action="{{ route('admin.ai.external') }}">@csrf
  <h3 class="mt0">IA externa (APIs de terceiros) <span class="pill {{ $ext ? 'warn' : 'ok' }}">{{ $ext ? 'liberada' : 'desligada' }}</span></h3>
  <p class="small mt0">Desligada, o assistente (painel e WhatsApp) funciona só com as regras do próprio sistema: nenhum dado vai para fornecedores de IA e os planos "com IA" não são oferecidos no cadastro nem no site. A configuração abaixo fica guardada para quando for liberada.</p>
  <div class="form">
    <label class="inline-check full"><input type="hidden" name="externa" value="0"><input type="checkbox" name="externa" value="1" @checked($ext)> Liberar o uso de IA externa</label>
    <div class="field"><label for="ia-pass">Sua senha</label><input id="ia-pass" type="password" name="password" required autocomplete="current-password"></div>
  </div>
  <div class="formacts"><button class="btn" type="submit">Salvar</button></div>
</form>

<form class="card" method="post" action="{{ route('admin.ai.settings') }}">@csrf
  <h3 class="mt0">Configuração geral</h3>
  <div class="form">
    <label class="inline-check full"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked($on)> Inteligência artificial ligada (desligada = o sistema responde só pelas regras, sem custo)</label>
    <div class="field"><label>Fornecedor principal</label><select name="primary">@foreach ($catalog as $c => $p)<option value="{{ $c }}" @selected(($primary ?? 'groq') === $c)>{{ $p['name'] }}</option>@endforeach</select></div>
    <div class="field"><label>Fornecedor secundário (reserva)</label><select name="secondary"><option value="">— nenhum —</option>@foreach ($catalog as $c => $p)<option value="{{ $c }}" @selected($secondary === $c)>{{ $p['name'] }}</option>@endforeach</select></div>
    <div class="field"><label>Cotação do dólar (R$) para estimar custos</label><input name="usd_brl" inputmode="decimal" value="{{ number_format($rate, 2, '.', '') }}"></div>
    <div class="field"><label>Teto diário de gasto estimado (R$) <span class="muted">0 = sem teto</span></label><input name="daily_cap" inputmode="decimal" value="{{ number_format($cap, 2, '.', '') }}"></div>
  </div>
  <p class="small muted mt0">Se o principal falhar (fora do ar, limite, demora ou chave recusada), o secundário responde. Sem nenhum disponível, os comandos simples continuam funcionando normalmente pelas regras.</p>
  <div class="formacts"><button class="btn primary" type="submit">Salvar configuração</button></div>
</form>

<form class="card" method="post" action="{{ route('admin.ai.simulate') }}" id="simulador">@csrf
  <h3 class="mt0">Simulador do assistente (fluxo real, sem gravar nada)</h3>
  <p class="small muted mt0">Processa a mensagem exatamente como se viesse do WhatsApp do cliente escolhido (regras → IA → lançamento ou consulta) e desfaz tudo no final.
    Mostra se a IA foi acionada e por quê. O consumo de IA do teste fica registrado como "simulador".</p>
  <div class="form">
    <div class="field"><label>Cliente</label><select name="account_id">@foreach ($eligibility as $e)<option value="{{ $e['id'] }}" @selected(old('account_id') === $e['id'])>{{ $e['nome'] }} — {{ $e['plano'] ?? 'sem plano' }} — {{ $e['ia'] ? 'com IA' : 'SEM IA' }}</option>@endforeach</select></div>
    <div class="field full"><label>Mensagem</label><input name="texto" maxlength="500" value="{{ old('texto', 'Hoje abasteci meu carro e paguei cento e vinte reais no Pix. Registre esse gasto.') }}"></div>
  </div>
  <div class="formacts"><button class="btn primary" type="submit">Simular</button></div>
  @if (session('sim'))
    @php($sm = session('sim'))
    <div class="card" style="margin-top:10px">
      <p class="small mt0"><b>{{ $sm['cliente'] }}</b> · intenção <b>{{ $sm['intencao'] }}</b> · IA: <b class="{{ $sm['ia'] ? '' : 'bad' }}">{{ $sm['ia'] ? 'acionada' : 'não acionada' }}</b>
        ({{ ['regras' => 'regras resolveram (sem custo)', 'ia' => 'regras sem certeza → IA', 'plano_sem_ia' => 'plano do cliente SEM IA', 'sem_fornecedor' => 'nenhum fornecedor disponível (desativado, sem chave ou pausado)',
          'ia_desligada' => 'IA desligada', 'ia_indisponivel' => 'fornecedor falhou — respondido pelas regras', 'ia_nao_financeiro' => 'IA: mensagem fora de finanças', 'ia_resposta_descartada' => 'resposta da IA descartada (número fora dos dados)'][$sm['motivo']] ?? $sm['motivo'] }})
        @if ($sm['lancamentos']) · criaria {{ $sm['lancamentos'] }} lançamento(s) (simulado, nada gravado)@endif</p>
      <pre class="small" style="white-space:pre-wrap;font-family:inherit;margin:0">{{ $sm['resposta'] }}</pre>
      @foreach ($sm['chamadas'] as $c)<p class="small muted mt0">Chamada: {{ \App\Services\Ai\AiCatalog::name($c['provider']) }} {{ $c['model'] }} · {{ $c['feature'] }} · {{ $c['status'] }}{{ $c['error_code'] ? ' ('.$c['error_code'].')' : '' }} · {{ $c['input_tokens'] }}+{{ $c['output_tokens'] }} tokens · {{ $c['ms'] }} ms{{ $c['fallback'] ? ' · reserva' : '' }}</p>@endforeach
    </div>
  @endif
</form>

@php($noAi = collect($eligibility)->where('ia', false)->count())
@if ($noAi)
  <div class="banner info"><span>{{ $noAi }} de {{ count($eligibility) }} cliente(s) ativo(s) estão em plano <b>sem IA</b>: para eles o WhatsApp responde só pelas regras (consumo de IA zero). Libere em Planos e preços (preço com IA) ou na assinatura do cliente.</span></div>
@endif

<h3>Fornecedores</h3>
@foreach ($catalog as $code => $cat)
  @php($r = $rows[$code] ?? null)
  <form class="card" method="post" action="{{ route('admin.ai.provider', $code) }}" id="f-{{ $code }}">@csrf
    <div class="blockhead"><h3 class="mt0">{{ $cat['name'] }}
        @if ($primary === $code)<span class="pill ok">principal</span>@elseif ($secondary === $code)<span class="pill">secundário</span>@endif
        @if ($r?->enabled)<span class="pill ok">ativo</span>@else<span class="pill">desativado</span>@endif
        @if (in_array($code, $paused, true))<span class="pill warn">pausado</span>@endif</h3>
      <span class="small muted">Servidores: {{ $cat['region'] }}</span></div>
    <div class="form">
      <label class="inline-check full"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($r?->enabled)> Ativo</label>
      <div class="field"><label>Chave de API @if($r?->maskedKey())<span class="muted">— cadastrada: {{ $r->maskedKey() }}</span>@elseif($r?->keyUnreadable())<span class="pill bad">ilegível — cadastre de novo</span>@else<span class="muted">— não cadastrada</span>@endif</label>
        <input name="api_key" type="password" autocomplete="off" placeholder="{{ $r?->maskedKey() ? 'deixe vazio para manter a atual' : 'cole a chave aqui' }}"></div>
      <div class="field"><label>Modelo</label><input name="model" list="m-{{ $code }}" value="{{ $r?->model ?: $cat['default_model'] }}"><datalist id="m-{{ $code }}">@foreach ($cat['models'] as $m)<option value="{{ $m }}">@endforeach</datalist></div>
      <div class="field"><label>Preço entrada (US$ por 1 milhão de tokens)</label><input name="price_in" inputmode="decimal" value="{{ $r ? rtrim(rtrim(number_format($r->price_in_usd, 4, '.', ''), '0'), '.') : '0' }}"></div>
      <div class="field"><label>Preço saída (US$ por 1 milhão de tokens)</label><input name="price_out" inputmode="decimal" value="{{ $r ? rtrim(rtrim(number_format($r->price_out_usd, 4, '.', ''), '0'), '.') : '0' }}"></div>
      @if ($r?->maskedKey())<label class="inline-check"><input type="checkbox" name="remove_key" value="1"> Remover a chave</label>@endif
    </div>
    <p class="small muted mt0">Chave em <a href="{{ $cat['keys_url'] }}" target="_blank" rel="noopener">{{ parse_url($cat['keys_url'], PHP_URL_HOST) }}</a> · preços em <a href="{{ $cat['prices_url'] }}" target="_blank" rel="noopener">{{ parse_url($cat['prices_url'], PHP_URL_HOST) }}</a> (informe-os para ver o custo estimado).
      A chave fica criptografada e nunca é exibida inteira.
      @if ($r?->last_test_at) Último teste {{ $r->last_test_at->format('d/m H:i') }}: <b class="{{ $r->last_test_ok ? '' : 'bad' }}">{{ $r->last_test_info }}</b>@endif</p>
    <div class="formacts"><button class="btn primary" type="submit">Salvar</button>
      <button class="btn" type="submit" formaction="{{ route('admin.ai.test', $code) }}" @disabled(! $r?->maskedKey())>Testar conexão</button></div>
  </form>
@endforeach

<div class="blockhead"><h3>Consumo — {{ \App\Core\Support\Months::label($month) }}</h3>
  <form method="get" class="inline-form"><input type="month" name="mes" value="{{ $month }}" aria-label="Mês"><button class="btn sm" type="submit">Ver</button></form></div>
<p class="small muted mt0">Hoje: {{ (int) ($today->calls ?? 0) }} chamadas · custo estimado {{ brl((int) round(($today->cost ?? 0) / 1e6 * $rate * 100)) }}. Sem limite de uso por cliente; os números abaixo são estimativas (preços informados acima × tokens).</p>
<div class="table-wrap"><table class="t small"><thead><tr><th>Fornecedor / modelo</th><th class="n">Chamadas</th><th class="n">Erros</th><th class="n">Reserva</th><th class="n">Tokens (entrada/saída)</th><th class="n">Tempo médio</th><th class="n">Custo estimado</th></tr></thead><tbody>
@forelse ($byProvider as $u)
  <tr><td>{{ \App\Services\Ai\AiCatalog::name($u->provider) }} <span class="muted">{{ $u->model }}</span></td><td class="n">{{ $u->calls }}</td><td class="n">{{ $u->errors }}</td><td class="n">{{ $u->fb }}</td>
    <td class="n">{{ number_format($u->tin, 0, ',', '.') }} / {{ number_format($u->tout, 0, ',', '.') }}</td><td class="n">{{ number_format($u->ms / 1000, 1, ',', '.') }} s</td>
    <td class="n">US$ {{ number_format($u->cost / 1e6, 4, ',', '.') }} · {{ brl((int) round($u->cost / 1e6 * $rate * 100)) }}</td></tr>
@empty
  <tr><td colspan="7" class="muted">Nenhum uso neste mês.</td></tr>
@endforelse
</tbody></table></div>
<div class="grid2">
  <div class="card"><h3 class="mt0">Por funcionalidade</h3>
    <table class="t small"><tbody>@forelse ($byFeature as $f)<tr><td>{{ ['interpretar' => 'Entender mensagens', 'categorizar' => 'Sugerir categoria', 'orientar' => 'Consultor (economia, comparação)', 'analise' => 'Análise do fechamento / relatórios', 'teste' => 'Teste de conexão', 'conversa' => 'Conversa e análises', 'simulador' => 'Simulador do painel'][$f->feature] ?? $f->feature }}</td><td class="n">{{ $f->calls }}</td><td class="n">{{ brl((int) round($f->cost / 1e6 * $rate * 100)) }}</td></tr>@empty<tr><td class="muted">—</td></tr>@endforelse</tbody></table></div>
  <div class="card"><h3 class="mt0">Clientes que mais usam</h3>
    <table class="t small"><tbody>@forelse ($byAccount as $a)<tr><td>{{ $accounts[$a->account_id] ?? '—' }}</td><td class="n">{{ $a->calls }}</td><td class="n">{{ number_format($a->tokens, 0, ',', '.') }} tokens</td><td class="n">{{ brl((int) round($a->cost / 1e6 * $rate * 100)) }}</td></tr>@empty<tr><td class="muted">—</td></tr>@endforelse</tbody></table></div>
</div>
<h3>Últimos erros e limites</h3>
<div class="table-wrap"><table class="t small"><thead><tr><th>Quando</th><th>Fornecedor</th><th>Situação</th><th>Código</th><th>HTTP</th></tr></thead><tbody>
@forelse ($failures as $e)
  <tr><td>{{ $e->created_at?->format('d/m H:i:s') }}</td><td>{{ \App\Services\Ai\AiCatalog::name($e->provider) }} <span class="muted">{{ $e->model }}</span></td><td>{{ $e->status }}</td>
    <td>{{ ['chave_recusada' => 'chave recusada/sem permissão', 'limite_taxa' => 'limite do fornecedor (429)', 'modelo_inexistente' => 'modelo não encontrado', 'indisponivel' => 'fornecedor indisponível', 'tempo_esgotado' => 'tempo esgotado/sem conexão', 'json_invalido' => 'resposta fora do formato', 'requisicao' => 'requisição recusada'][$e->error_code] ?? $e->error_code }}</td><td>{{ $e->http }}</td></tr>
@empty
  <tr><td colspan="5" class="muted">Nenhum erro registrado.</td></tr>
@endforelse
</tbody></table></div>
<p class="small muted">O conteúdo das mensagens nunca é guardado nestes registros. Dados enviados aos fornecedores: só o texto da pergunta (com CPF, CNPJ, e-mails e telefones mascarados) ou totais por categoria já calculados pelo sistema.</p>
@endsection
