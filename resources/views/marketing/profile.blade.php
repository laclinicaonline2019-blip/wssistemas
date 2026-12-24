@extends('layouts.app', ['title' => 'Perfil de marketing'])

@section('content')
<div class="page-head"><div><h1>Perfil de marketing</h1><p>Vale só para esta empresa. Quanto mais específico, melhores as campanhas. Não coloque dados de pacientes.</p></div>
    <a class="btn" href="{{ route('marketing.index') }}">Voltar</a></div>
<section class="card">
    <form method="post" action="{{ route('marketing.profile.save') }}" class="card__body form-grid">
        @csrf @method('put')
        @foreach ([
            ['offer', 'O que a empresa divulga *', 'Serviços, diferenciais do atendimento, valores que podem ser publicados…', 4, 4000],
            ['audience', 'Público', 'Idade, interesses, o que procuram, dúvidas comuns…', 3, 2000],
            ['differentials', 'Diferenciais verdadeiros', 'Estacionamento, horário estendido, exames no local…', 3, 2000],
            ['competitors', 'Concorrentes que você conhece', 'Nome, site ou @ de cada um. Se deixar vazio, o agente procura na região.', 3, 2000],
            ['restrictions', 'O que nunca dizer ou mostrar', 'Assuntos, palavras ou serviços que ficam de fora.', 3, 2000],
        ] as [$name, $label, $hint, $rows, $max])
            <div class="field col-12"><label for="mp-{{ $name }}">{{ $label }}</label>
                <textarea id="mp-{{ $name }}" name="{{ $name }}" class="input @error($name) is-invalid @enderror" rows="{{ $rows }}" maxlength="{{ $max }}" placeholder="{{ $hint }}" @required($name === 'offer')>{{ old($name, $profile->{$name}) }}</textarea>
                @error($name)<div class="field-error">{{ $message }}</div>@enderror</div>
        @endforeach
        <x-field name="region" label="Cidade/região atendida" :value="$profile->region" maxlength="255" required />
        <x-field name="tone" label="Tom de voz" :value="$profile->tone" maxlength="255" placeholder="Ex.: acolhedor e simples" />
        <x-field name="legal_notice" label="Identificação obrigatória nas peças" col="col-12" :value="$profile->legal_notice" maxlength="500" placeholder="Ex.: Dir. técnico: Dr. Nome — CRM/UF 00000, RQE 0000"
            help="Clínicas e médicos precisam se identificar na publicidade. Confirme o formato com o conselho profissional (CRM, CRO…)." />
        <div class="col-12 form-actions"><button class="btn btn-primary" type="submit">Salvar perfil</button></div>
    </form>
</section>
@endsection
