<!doctype html>
<html lang="pt-BR">
<head>@include('partials.head')</head>
<body>
@include('partials.stage')
@php($cur = request()->route()?->getName())
<div class="shell">
  <input type="checkbox" id="nav-open" class="nav-toggle" aria-hidden="true" tabindex="-1">
  <aside class="side" id="menu-lateral" aria-label="Menu do proprietário">
    <div class="brand"><div class="mark">WS</div><div><h1>WS Finanças — Proprietário</h1><small>Painel comercial da plataforma</small></div>
      <label for="nav-open" class="side-close" title="Fechar menu">{{ icon('x') }}<span class="sr">Fechar menu</span></label></div>
    <nav class="menu" aria-label="Menu do proprietário">
      @foreach (['admin.dashboard' => ['Visão geral', 'grid'], 'admin.accounts.index' => ['Clientes', 'users'], 'admin.plans.index' => ['Planos e preços', 'tag'], 'admin.invoices.index' => ['Faturamento', 'receipt'], 'admin.usage' => ['Uso WhatsApp/IA', 'activity'], 'admin.ai' => ['Inteligência Artificial', 'sparkles'], 'admin.renewals' => ['Lembretes de renovação', 'bell'], 'admin.system' => ['Sistema e backups', 'server'], 'admin.updates' => ['Atualizações', 'refresh']] as $r => [$l, $ic])
        <a href="{{ route($r) }}" @if($cur===$r) aria-current="page" @endif>{{ icon($ic) }}{{ $l }}</a>
      @endforeach
      <div class="sep" role="presentation"></div>
      <a href="{{ route('security.show') }}">{{ icon('lock') }}Segurança</a>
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
      <a class="brand-mini" href="{{ route('admin.dashboard') }}" aria-label="Painel do proprietário"><span class="mark sm">WS</span></a>
      <div class="who"><b>Painel do proprietário</b><span class="acct">{{ auth()->user()->name }}</span></div>
      @include('partials.theme-toggle', ['themeClass' => 'icon-btn', 'themeLabel' => null])
    </header>
    <div class="wrap">
      @include('partials.flash')
      @yield('content')
    </div>
  </div>
</div>
<script src="{{ asset('assets/js/ui.js') }}?v={{ filemtime(public_path('assets/js/ui.js')) }}"></script>
@stack('scripts')
</body>
</html>
