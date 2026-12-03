@extends('layouts.public', ['title' => 'Termos de uso'])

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
    <h1>Termos de Uso</h1>
    <p class="small muted">Versão {{ $legal['terms_version'] }}</p>
    @if (! $legal['company_name'])
        <div class="alert alert-warning">Modelo de texto: antes de vender, preencha os dados da empresa (LEGAL_COMPANY_NAME, LEGAL_COMPANY_DOCUMENT, LEGAL_CONTACT_EMAIL, LEGAL_DPO_EMAIL e LEGAL_CITY no .env) e peça a revisão de um advogado.</div>
    @endif

    <h2>1. Quem somos e o que é o serviço</h2>
    <p>O {{ $brand }} é um sistema de gestão para clínicas, oferecido como serviço na internet (SaaS) por {{ $company }}{{ $doc }} ("Plataforma"). Estes Termos valem para a clínica que contrata o serviço ("Cliente") e para todos os usuários que ela cadastra.</p>

    <h2>2. Cadastro e conta</h2>
    <p>O Cliente informa dados verdadeiros da empresa (inclusive CNPJ) e do responsável. O administrador da clínica cadastra os demais usuários, define os perfis de acesso e responde pelo uso das contas. Senhas são pessoais; recomendamos ativar a verificação em duas etapas.</p>

    <h2>3. Teste grátis, planos e pagamento</h2>
    <ul>
        <li>O teste grátis, quando houver, dura o número de dias informado no plano. Ao final, a assinatura continua no plano escolhido mediante pagamento.</li>
        <li>A cobrança é antecipada, mensal ou anual, por PIX, boleto ou cartão, por meio de intermediador de pagamento.</li>
        <li>Mudança para plano maior vale na hora (cobrança proporcional); para plano menor, a partir da próxima renovação.</li>
        <li>Valores podem ser reajustados com aviso prévio de pelo menos 30 dias, valendo a partir da renovação seguinte.</li>
    </ul>

    <h2>4. Atraso e bloqueio</h2>
    <p>Se a fatura não for paga até o vencimento, o Cliente é avisado. Persistindo o atraso pelo prazo informado na tela "Assinatura", o acesso da clínica é pausado: apenas o administrador entra, para regularizar. O pagamento reativa o acesso. Os dados não são apagados por causa do bloqueio.</p>

    <h2>5. Cancelamento</h2>
    <p>O Cliente pode cancelar a qualquer momento, sem multa; o acesso vale até o fim do período já pago, sem reembolso proporcional, salvo exigência legal. Após o cancelamento, o Cliente pode solicitar a exportação dos seus dados em até 90 dias; depois disso, os dados são eliminados ou anonimizados, exceto os que a lei manda guardar (por exemplo, prontuários, pelo prazo exigido pelas normas do CFM).</p>

    <h2>6. Responsabilidades do Cliente</h2>
    <ul>
        <li>O conteúdo clínico (prontuários, receitas, atestados, laudos) é de responsabilidade exclusiva da clínica e dos profissionais de saúde.</li>
        <li>O Cliente é o <strong>controlador</strong> dos dados pessoais dos pacientes e deve ter base legal para tratá-los, conforme a LGPD (Lei 13.709/2018).</li>
        <li>O Cliente deve cumprir as regras do WhatsApp, dos intermediadores de pagamento e dos convênios que integrar ao sistema.</li>
        <li>É proibido usar o sistema para fins ilícitos, enviar mensagens não solicitadas em massa ou tentar acessar dados de outras clínicas.</li>
    </ul>

    <h2>7. Inteligência artificial</h2>
    <p>Os recursos de IA (recepcionista virtual, leitura de documentos e transcrição de áudio) são ferramentas de apoio administrativo. A IA não faz diagnóstico, não prescreve e não substitui o profissional de saúde. As respostas devem ser acompanhadas pela equipe da clínica, que pode assumir a conversa a qualquer momento.</p>

    <h2>8. Disponibilidade, suporte e atualizações</h2>
    <p>A Plataforma faz o possível para manter o serviço disponível de forma contínua, com backups e monitoramento, mas podem ocorrer interrupções para manutenção ou por falhas de terceiros (internet, provedores de nuvem, WhatsApp, bancos). Atualizações e melhorias são aplicadas a todas as clínicas, sem custo adicional. Suporte pelo e-mail {{ $contact }}.</p>

    <h2>9. Limitação de responsabilidade</h2>
    <p>Na medida permitida em lei, a responsabilidade da Plataforma por danos diretos fica limitada ao valor pago pelo Cliente nos 12 meses anteriores ao fato. A Plataforma não responde por decisões clínicas, por dados inseridos incorretamente pelo Cliente nem por falhas de serviços de terceiros contratados pelo Cliente.</p>

    <h2>10. Propriedade intelectual</h2>
    <p>O software, a marca e os materiais do {{ $brand }} pertencem à Plataforma. O Cliente recebe uma licença de uso, não exclusiva e intransferível, durante a assinatura. Os dados inseridos pelo Cliente continuam sendo do Cliente.</p>

    <h2>11. Alterações destes Termos</h2>
    <p>Estes Termos podem ser atualizados. Mudanças relevantes serão avisadas com antecedência no sistema ou por e-mail. Cada clínica guarda o registro da versão aceita.</p>

    <h2>12. Foro</h2>
    <p>Fica eleito o foro da comarca de {{ $city }}, com renúncia a qualquer outro, salvo disposição legal em contrário.</p>

    <p class="mt-3"><a href="{{ route('legal.privacy') }}">Política de Privacidade</a> · <a href="{{ route('public.plans') }}">Planos</a></p>
</div></article>
@endsection
