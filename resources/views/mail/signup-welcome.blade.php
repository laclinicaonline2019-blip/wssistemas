@if ($forPlatform)
Nova clínica cadastrada pela contratação online.

Clínica: {{ $clinicName }}
Plano: {{ $planName }}
Teste grátis até: {{ $trialEndsOn ?? '—' }}

Acompanhe em: {{ route('platform.billing.index') }}
@else
Olá, {{ $personName }}!

A clínica {{ $clinicName }} já está pronta no {{ config('wsfacilitsaude.brand.name') }} (plano {{ $planName }}).
@if ($trialEndsOn)
Seu teste grátis vai até {{ $trialEndsOn }}. Alguns dias antes, enviaremos a fatura para manter o acesso.
@endif

Acesse: {{ route('login') }}

Primeiros passos sugeridos:
1. Cadastre os médicos e as especialidades.
2. Monte a agenda de cada médico.
3. Convide a equipe em Usuários.
4. Assista aos vídeos em "Ajuda e tutoriais".

— Equipe {{ config('wsfacilitsaude.brand.name') }}
@endif
