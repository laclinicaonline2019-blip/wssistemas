@extends('layouts.guest')
@section('title', 'Política de privacidade')
@section('content')
@php($L = \App\Support\Legal::class)
@php($ai = \App\Services\Ai\AiGateway::externalEnabled())
<article class="card prose" style="max-width:none">
  <h2>Política de privacidade</h2>
  <p class="small muted">Versão {{ $L::PRIVACY_VERSION }}. Documento em preparação para revisão jurídica antes da publicação definitiva.</p>
  <p><b>Controlador:</b> {{ $L::get('razao_social') }}, CNPJ {{ $L::get('cnpj') }}, {{ $L::get('endereco') }}. <b>Encarregado (DPO):</b> {{ $L::get('encarregado_nome') }} — {{ $L::get('encarregado_email') }}.</p>

  <h3>1. Quais dados tratamos</h3>
  <p>Dados de cadastro (nome, CPF ou CNPJ, e-mail, celular), dados de acesso (registros de login e IP), dados de pagamento informados ao intermediador (Asaas — o WS Finanças em Dia não armazena dados de cartão), dados financeiros que você lança (receitas, despesas, contas bancárias, dívidas) e mensagens enviadas ao assistente no WhatsApp pelos números que você valida.</p>

  <h3>2. Para que usamos e com qual base legal</h3>
  <p>Prestar o serviço contratado e cobrar a assinatura (execução de contrato); cumprir obrigações legais e fiscais (obrigação legal); manter a segurança e prevenir fraudes, inclusive impedir cadastros duplicados de CPF/CNPJ e de WhatsApp (legítimo interesse); e enviar mensagens automáticas pelo WhatsApp (consentimento, revogável a qualquer momento). Não vendemos dados nem usamos seus lançamentos para publicidade.</p>

  <h3>3. WhatsApp</h3>
  <p>O sistema só conversa com um número depois que o próprio cliente envia a primeira mensagem (ativação com código ou validação). Relatórios, lembretes e avisos automáticos dependem da sua autorização expressa, dada no cadastro ou no painel, e podem ser interrompidos respondendo <b>PARAR</b> ou desmarcando a opção no painel. Guardamos o número de forma criptografada.</p>

  <h3>4. Com quem compartilhamos</h3>
  <p>Somente operadores necessários ao serviço: hospedagem, Meta (WhatsApp Business), Asaas (cobrança) e provedor de e-mail.@if ($ai) Nos planos com inteligência artificial, também um fornecedor de IA (item 4.1).@endif</p>
  @if ($ai)
  <h3>4.1. Inteligência artificial</h3>
  <p>Nos planos com inteligência artificial, um fornecedor de IA escolhido pela plataforma (Groq, OpenAI, Google Gemini ou Anthropic, nos Estados Unidos, ou DeepSeek, na China) recebe apenas o mínimo necessário: o texto da mensagem com CPF, CNPJ, e-mails e telefones mascarados, o nome das empresas e, nas orientações, somente totais por categoria e mês. Há transferência internacional de dados (LGPD, art. 33) para execução do contrato. Os cálculos são feitos pelo próprio sistema e a IA não altera dados sem sua confirmação.</p>
  @else
  <p><b>Inteligência artificial externa:</b> no momento o assistente funciona somente com regras próprias do sistema; nenhum dado é enviado a fornecedores de inteligência artificial. Se esse recurso for oferecido no futuro, esta política será atualizada antes.</p>
  @endif

  <h3>5. Segurança</h3>
  <p>Senhas com hash forte, verificação em duas etapas, criptografia de documentos, telefones e mensagens, isolamento completo entre clientes, trilha de auditoria imutável e backups criptografados.</p>

  <h3>6. Retenção e exclusão</h3>
  <p>Enquanto a assinatura estiver ativa, os dados são mantidos. Após o cancelamento, ficam disponíveis para consulta e exportação por {{ config('wsf.lgpd.retention_days_after_cancel') }} dias e depois são eliminados, exceto o que a lei obriga a guardar (por exemplo, registros de cobrança e de aceite destes documentos). O texto das mensagens do WhatsApp é anonimizado após {{ config('wsf.lgpd.whatsapp_body_days') }} dias.</p>

  <h3>7. Seus direitos (LGPD, art. 18)</h3>
  <p>Confirmação, acesso, correção, portabilidade (exportação em Privacidade → Exportar meus dados), eliminação, informação sobre compartilhamento e revogação de consentimento. Solicite ao encarregado pelo e-mail {{ $L::raw('encarregado_email') !== '' ? $L::raw('encarregado_email') : $L::get('email_suporte') }}. Você também pode reclamar à Autoridade Nacional de Proteção de Dados (ANPD).</p>

  <h3>8. Registro do aceite</h3>
  <p>Registramos a versão desta política e dos termos aceitos, com data e horário, e um identificador cifrado do endereço IP.</p>
</article>
@endsection
