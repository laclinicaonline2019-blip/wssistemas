@extends('layouts.public', ['title' => 'Política de privacidade'])

@php
    $brand = config('wsfacilitsaude.brand.name');
    $company = $legal['company_name'] ?: $brand;
    $doc = $legal['company_document'] ? ', inscrita no CNPJ '.$legal['company_document'] : '';
    $contact = $legal['contact_email'] ?: '(e-mail de contato a definir)';
    $dpo = $legal['dpo_email'] ?: $contact;
    $city = $legal['city'] ?: '(cidade a definir)';
@endphp

@section('content')
<article class="card legal"><div class="card__body">
    <h1>Política de Privacidade</h1>
    <p class="small muted">Versão {{ $legal['terms_version'] }}</p>
    @if (! $legal['company_name'])
        <div class="alert alert-warning">Modelo de texto: preencha os dados da empresa no .env e peça a revisão de um advogado antes de vender.</div>
    @endif

    <h2>1. Papéis de cada um (LGPD)</h2>
    <ul>
        <li><strong>Dados dos pacientes</strong> (cadastro, agenda, prontuário, documentos, mensagens): a <strong>clínica</strong> é a controladora; a {{ $company }} é a <strong>operadora</strong> e trata esses dados apenas para prestar o serviço, conforme as instruções da clínica.</li>
        <li><strong>Dados da clínica e dos seus usuários</strong> (cadastro, login, faturamento): a {{ $company }} é a controladora.</li>
    </ul>

    <h2>2. Dados que tratamos</h2>
    <ul>
        <li>Da clínica: razão social, CNPJ, endereço, telefone, e-mail, plano e histórico de pagamentos.</li>
        <li>Dos usuários: nome, e-mail, perfil de acesso, registros de acesso (data, hora, IP) e trilha de auditoria.</li>
        <li>Dos pacientes, em nome da clínica: dados cadastrais e dados de saúde (dados pessoais sensíveis).</li>
    </ul>

    <h2>3. Para que usamos</h2>
    <p>Para prestar o serviço contratado, cobrar a assinatura, dar suporte, garantir a segurança (prevenção de fraudes e acessos indevidos), cumprir obrigações legais e avisar sobre o serviço. Não vendemos dados e não os usamos para publicidade.</p>

    <h2>4. Com quem compartilhamos</h2>
    <p>Somente com fornecedores necessários ao serviço, sob contrato e com obrigação de sigilo: hospedagem em nuvem, envio de e-mails, intermediador de pagamento da assinatura e, quando a clínica ativar, os serviços que ela escolher (WhatsApp, gateways de pagamento, provedor de inteligência artificial, Open Finance). Para a IA, enviamos apenas o mínimo necessário à conversa — nunca o prontuário. Também podemos compartilhar dados por ordem judicial ou exigência legal.</p>

    <h2>5. Segurança</h2>
    <p>Isolamento dos dados de cada clínica, conexões criptografadas (HTTPS), senhas protegidas, verificação em duas etapas, controle de acesso por perfil, trilha de auditoria protegida contra alteração e backups criptografados.</p>

    <h2>6. Por quanto tempo guardamos</h2>
    <p>Enquanto a assinatura estiver ativa e, depois, pelo tempo exigido por lei. Prontuários seguem os prazos das normas médicas aplicáveis; dados de faturamento, os prazos fiscais. Registros de acesso são mantidos pelo prazo do Marco Civil da Internet.</p>

    <h2>7. Direitos dos titulares</h2>
    <p>Usuários podem pedir acesso, correção, portabilidade ou eliminação dos seus dados pelo e-mail {{ $dpo }}. Pedidos de <strong>pacientes</strong> devem ser feitos à clínica (controladora); a {{ $company }} ajuda a clínica a atendê-los.</p>

    <h2>8. Incidentes</h2>
    <p>Em caso de incidente de segurança que possa causar risco relevante, a {{ $company }} avisará as clínicas afetadas sem demora, para que elas comuniquem a ANPD e os titulares quando necessário.</p>

    <h2>9. Encarregado (DPO) e contato</h2>
    <p>Encarregado pelo tratamento de dados: {{ $dpo }}.</p>

    <p class="mt-3"><a href="{{ route('legal.terms') }}">Termos de Uso</a> · <a href="{{ route('public.plans') }}">Planos</a></p>
</div></article>
@endsection
