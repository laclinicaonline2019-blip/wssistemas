<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Retire sua senha — {{ $branch->name }}</title>
<link rel="stylesheet" href="{{ asset('assets/css/panel.css') }}?v={{ filemtime(public_path('assets/css/panel.css')) }}">
<script src="{{ asset('assets/js/app.js') }}?v={{ filemtime(public_path('assets/js/app.js')) }}" defer></script>
</head>
<body class="kiosk-body">
<main class="kiosk">
    <header class="kiosk__top">
        <img src="{{ asset('assets/img/wordmark-light.webp') }}" alt="{{ config('wsfacilitsaude.brand.name') }}" height="28">
        <span>{{ $company?->trade_name }} · {{ $branch->name }}</span>
    </header>
    <h1>Bem-vindo! Toque para retirar sua senha</h1>
    <form method="post" action="{{ route('kiosk.issue', $token) }}" class="kiosk__options" data-kiosk-form>
        @foreach ($types as $key => $type)
            <button type="submit" name="type" value="{{ $key }}" class="kiosk__btn {{ $type['priority'] ? 'kiosk__btn--priority' : '' }}">
                <span class="kiosk__prefix">{{ $type['prefix'] }}</span>
                <span class="kiosk__label">{{ $type['label'] }}</span>
                @if ($type['priority'])<span class="kiosk__hint">Idosos 60+, gestantes, lactantes, pessoas com deficiência ou com criança de colo</span>@endif
            </button>
        @endforeach
    </form>
    <p class="kiosk__foot">Aguarde ser chamado no painel. As senhas são atendidas por ordem de chegada, com prioridade garantida por lei.</p>
</main>
</body>
</html>
