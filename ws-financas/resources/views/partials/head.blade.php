<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
@if (request()->hasSession())<meta name="csrf-token" content="{{ csrf_token() }}">@endif
<meta name="robots" content="{{ request()->is('/') || request()->is('privacidade') || request()->is('termos') ? 'index,follow' : 'noindex,nofollow' }}">
<meta name="theme-color" content="#2563EB">
<title>@yield('title', 'WS Finanças em Dia')</title>
<link rel="icon" href="/favicon.png" type="image/png">
<script src="{{ asset('assets/js/theme.js') }}?v={{ filemtime(public_path('assets/js/theme.js')) }}"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=Manrope:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v={{ filemtime(public_path('assets/css/app.css')) }}">
