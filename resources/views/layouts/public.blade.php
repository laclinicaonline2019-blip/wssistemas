<!doctype html>
<html lang="pt-BR">
<head>@include('partials.head', ['robots' => $robots ?? 'index, follow'])</head>
<body class="public">
<header class="public-top">
    <div class="public-wrap public-top__inner">
        <a href="{{ route('public.plans') }}" class="public-top__brand" aria-label="{{ config('wsfacilitsaude.brand.name') }} — planos">
            <img src="{{ asset('assets/img/icon-64.png') }}" alt="" width="32" height="32">
            <img class="wordmark" src="{{ asset('assets/img/wordmark.webp') }}" alt="{{ config('wsfacilitsaude.brand.name') }}" width="159" height="18">
        </a>
        <nav class="row">
            <a class="btn btn-ghost btn-sm" href="{{ route('public.plans') }}">Planos</a>
            @auth
                <a class="btn btn-sm" href="{{ url('/') }}">Abrir o sistema</a>
            @else
                <a class="btn btn-sm" href="{{ route('login') }}">Entrar</a>
            @endauth
        </nav>
    </div>
</header>

<main class="public-wrap public-main" id="conteudo">
    @if (config('wsfacilitsaude.stage') !== 'production')
        <p><span class="stage-ribbon">Ambiente: {{ config('wsfacilitsaude.stage') }}</span></p>
    @endif
    @yield('content')
</main>

<footer class="public-foot">
    <div class="public-wrap row">
        <span>© {{ now()->year }} {{ config('wsfacilitsaude.legal.company_name') ?: config('wsfacilitsaude.brand.name') }}</span>
        <span class="topbar__spacer"></span>
        <a href="{{ route('legal.terms') }}">Termos de uso</a>
        <a href="{{ route('legal.privacy') }}">Política de privacidade</a>
        @if (config('wsfacilitsaude.legal.contact_email'))<a href="mailto:{{ config('wsfacilitsaude.legal.contact_email') }}">Contato</a>@endif
    </div>
</footer>
</body>
</html>
