<!doctype html>
<html lang="pt-BR">
<head>@include('partials.head')</head>
<body class="public">
@include('partials.stage')
<div class="wrap">
  <header class="top pubbar">
    <a class="brand" href="/"><div class="mark">WS</div><div><h1>WS Finanças em Dia</h1><small>Seu dinheiro em dia.</small></div></a>
    <div class="tools">@yield('tools')@include('partials.theme-toggle', ['themeClass' => 'icon-btn', 'themeLabel' => null])</div>
  </header>
  @include('partials.flash')
  @yield('content')
  <p class="foot">&copy; {{ date('Y') }} {{ config('wsf.brand.company_legal') }} · <a href="{{ route('privacy') }}">Privacidade</a> · <a href="{{ route('terms') }}">Termos de uso</a></p>
</div>
<script src="{{ asset('assets/js/ui.js') }}?v={{ filemtime(public_path('assets/js/ui.js')) }}"></script>
</body>
</html>
