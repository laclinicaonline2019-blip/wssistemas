<!doctype html>
<html lang="pt-BR">
<head>@include('partials.head')</head>
<body>
@include('partials.stage')
@php($cur = request()->route()?->getName())
@php($roleName = \App\Models\Membership::ROLES[$membership->role] ?? $membership->role)
<div class="shell">
  <input type="checkbox" id="nav-open" class="nav-toggle" aria-hidden="true" tabindex="-1">
  <aside class="side" id="menu-lateral" aria-label="Menu principal">
    <div class="brand"><div class="mark">WS</div><div><h1>WS Finanças em Dia</h1><small>Seu dinheiro em dia</small></div>
      <label for="nav-open" class="side-close" title="Fechar menu">{{ icon('x') }}<span class="sr">Fechar menu</span></label></div>
    <nav class="menu" aria-label="Menu">
      <a href="{{ route('summary') }}" @if($cur==='summary') aria-current="page" @endif>{{ icon('home') }}Resumo</a>
      <a href="{{ route('app') }}" @if($cur==='app') aria-current="page" @endif>{{ icon('list') }}Lançamentos</a>
      @if (can_do('financeiro.ver'))<a href="{{ route('planning.show') }}" @if($cur==='planning.show') aria-current="page" @endif>{{ icon('target') }}Planejamento</a>@endif
      @if (can_do('despesas.aprovar'))@php($pend = \App\Services\FinanceService::pendingCount(app(\App\Core\Tenancy\TenantContext::class)->companyIds()))<a href="{{ route('approvals.index') }}" @if($cur==='approvals.index') aria-current="page" @endif>{{ icon('check-circle') }}Aprovações @if($pend)<span class="pill warn">{{ $pend }}</span>@endif</a>@endif
      @if (can_do('relatorios.automaticos'))<a href="{{ route('report_prefs.show') }}" @if($cur==='report_prefs.show') aria-current="page" @endif>{{ icon('file') }}Relatórios automáticos</a>@endif
      <div class="sep" role="presentation"></div>
      @if (can_do('empresas.gerenciar'))<a href="{{ route('companies.index') }}" @if($cur==='companies.index') aria-current="page" @endif>{{ icon('building') }}Empresas e contas</a>@endif
      @if (can_do('usuarios.gerenciar'))<a href="{{ route('users.index') }}" @if($cur==='users.index') aria-current="page" @endif>{{ icon('users') }}Usuários</a>@endif
      @if (can_do('whatsapp.gerenciar'))<a href="{{ route('whatsapp.index') }}" @if($cur==='whatsapp.index') aria-current="page" @endif>{{ icon('message') }}WhatsApp</a>@endif
      @if (can_do('dados.importar'))<a href="{{ route('import.show') }}" @if($cur==='import.show') aria-current="page" @endif>{{ icon('upload') }}Importar</a>@endif
      @if (can_do('assinatura.gerenciar'))<a href="{{ route('billing.show') }}" @if($cur==='billing.show') aria-current="page" @endif>{{ icon('card') }}Assinatura</a>@endif
      @if (can_do('lgpd.gerenciar'))<a href="{{ route('lgpd.show') }}" @if($cur==='lgpd.show') aria-current="page" @endif>{{ icon('shield') }}Privacidade</a>@endif
      @if (can_do('auditoria.ver'))<a href="{{ route('audit.index') }}" @if($cur==='audit.index') aria-current="page" @endif>{{ icon('history') }}Auditoria</a>@endif
      <a href="{{ route('security.show') }}" @if($cur==='security.show') aria-current="page" @endif>{{ icon('lock') }}Segurança</a>
      @if (auth()->user()->is_platform_admin)<a href="{{ route('admin.dashboard') }}">{{ icon('briefcase') }}Proprietário</a>@endif
      @if (isset($memberships) && $memberships->count() > 1)
        <div class="label">Cliente</div>
        <form method="post" action="{{ route('app.switch') }}" class="inline">@csrf
          <select name="membership_id" aria-label="Trocar de cliente" data-autosubmit>
            @foreach ($memberships as $m)<option value="{{ $m->id }}" @selected($m->id === $membership->id)>{{ $m->account->name }}</option>@endforeach
          </select></form>
      @endif
    </nav>
    <div class="side-foot">
      @include('partials.theme-toggle', ['themeClass' => 'navlink', 'themeLabel' => 'Alternar tema'])
      <form method="post" action="{{ route('logout') }}" class="inline">@csrf<button type="submit" class="navlink">{{ icon('logout') }}Sair</button></form>
    </div>
  </aside>
  <label for="nav-open" class="scrim" aria-hidden="true"></label>
  <div class="main">
    <header class="appbar">
      <label for="nav-open" class="icon-btn menu-btn" title="Abrir menu">{{ icon('menu') }}<span class="sr">Abrir menu</span></label>
      <a class="brand-mini" href="{{ route('summary') }}" aria-label="WS Finanças em Dia — início"><span class="mark sm">WS</span></a>
      <div class="who"><b>{{ $account->name }}</b><span class="acct">{{ auth()->user()->name }} · {{ $roleName }}</span></div>
      @include('partials.theme-toggle', ['themeClass' => 'icon-btn', 'themeLabel' => null])
    </header>
    <div class="wrap" @yield('wrapattrs')>
      @hasSection('tools')<header class="top"><div class="tools">@yield('tools')</div></header>@endif
      @if (! $account->canWrite())
        <div class="banner bad"><span>Assinatura {{ $account->status === 'canceled' ? 'cancelada' : 'suspensa' }}: seus dados estão preservados e disponíveis para consulta, mas novos lançamentos estão bloqueados.</span>
          @if (can_do('assinatura.gerenciar'))<a class="btn sm" href="{{ route('billing.show') }}">Regularizar</a>@endif</div>
      @elseif ($account->subscription?->status === 'past_due')
        <div class="banner warn"><span>Há uma cobrança da assinatura em aberto. Regularize para evitar o bloqueio de novos lançamentos.</span>
          @if (can_do('assinatura.gerenciar'))<a class="btn sm" href="{{ route('billing.show') }}">Ver cobrança</a>@endif</div>
      @elseif ($account->subscription?->status === 'trialing' && $account->subscription->trial_ends_at && ! $account->courtesy())
        <div class="banner info"><span>Período de avaliação até {{ $account->subscription->trial_ends_at->format('d/m/Y') }}. Para continuar usando depois dessa data, confirme a assinatura.</span>
          @if (can_do('assinatura.gerenciar'))<a class="btn sm" href="{{ route('billing.show') }}">Assinar agora</a>@endif</div>
      @endif
      @include('partials.flash')
      @yield('content')
      <p class="foot"><a href="{{ route('privacy') }}">Privacidade</a> · <a href="{{ route('terms') }}">Termos</a> · <a href="{{ route('support') }}">Suporte</a></p>
    </div>
  </div>
</div>
<script src="{{ asset('assets/js/ui.js') }}?v={{ filemtime(public_path('assets/js/ui.js')) }}"></script>
@stack('scripts')
</body>
</html>
