@extends('layouts.guest')
@section('title', 'Suporte — WS Finanças em Dia')
@section('tools')@auth<a class="btn" href="{{ route('home') }}">Voltar</a>@else<a class="btn" href="{{ route('login') }}">Entrar</a>@endauth @endsection
@section('content')
@php($L = \App\Support\Legal::class)
<div class="card">
  <h2>Suporte</h2>
  <p class="muted mt0">Dúvidas sobre contratação, pagamento, acesso ou uso do sistema.</p>
  <ul>
    @if ($L::raw('email_suporte') !== '')<li>E-mail: <a href="mailto:{{ $L::raw('email_suporte') }}">{{ $L::raw('email_suporte') }}</a></li>@endif
    @if ($L::raw('telefone_suporte') !== '')<li>Telefone: {{ $L::raw('telefone_suporte') }}</li>@endif
    @if ($waLink)<li>WhatsApp: <a href="{{ $waLink }}" target="_blank" rel="noopener">{{ $official }}</a></li>@endif
    @if ($L::raw('email_suporte') === '' && $L::raw('telefone_suporte') === '' && ! $waLink)<li>Os canais de atendimento ainda estão sendo configurados.</li>@endif
  </ul>
  <p class="small muted">Assuntos de privacidade e dados pessoais (LGPD): {{ $L::raw('encarregado_email') !== '' ? $L::raw('encarregado_email') : 'pelo e-mail de suporte' }}.</p>
  <p class="small"><a href="{{ route('terms') }}">Termos de uso</a> · <a href="{{ route('privacy') }}">Política de privacidade</a></p>
</div>
@endsection
