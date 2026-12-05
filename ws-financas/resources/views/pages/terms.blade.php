@extends('layouts.guest')
@section('title', 'Termos de uso')
@section('content')
@php($L = \App\Support\Legal::class)
<article class="card prose" style="max-width:none">
  <h2>Termos de uso</h2>
  <p class="small muted">Versão {{ $L::TERMS_VERSION }}. Documento em preparação para revisão jurídica antes da publicação definitiva.</p>
  <p><b>Fornecedor:</b> {{ $L::get('razao_social') }} ({{ $L::get('nome_fantasia') }}), CNPJ {{ $L::get('cnpj') }}, {{ $L::get('endereco') }}. Atendimento: {{ $L::get('email_suporte') }}{{ $L::raw('telefone_suporte') !== '' ? ' · '.$L::raw('telefone_suporte') : '' }}.</p>

  <h3>1. Serviço</h3>
  <p>O WS Finanças em Dia é uma plataforma de organização financeira por assinatura, para pessoas físicas e jurídicas, com painel na internet e assistente pelo WhatsApp. As sugestões e análises são educativas e não substituem orientação contábil, jurídica ou de investimentos.</p>

  <h3>2. Contratação e pagamento</h3>
  <p>A contratação é feita no site, em etapas: cadastro dos dados, escolha do plano e da modalidade (mensal ou anual), ativação opcional do WhatsApp e pagamento. <b>Não há período de teste gratuito.</b> O uso das funcionalidades do sistema (lançamentos, consultas financeiras, relatórios e assistente no WhatsApp) é liberado automaticamente <b>após a confirmação do pagamento</b> pelo intermediador de pagamentos (Asaas), por Pix, boleto ou cartão de crédito. Antes disso ficam disponíveis apenas as áreas de contratação, pagamento, privacidade e suporte.</p>
  <p>Os preços, limites e recursos de cada plano são os exibidos no momento da contratação. A cobrança corresponde exatamente ao plano e à modalidade escolhidos. Acessos de cortesia podem ser concedidos exclusivamente pelo fornecedor, por prazo determinado ou indeterminado, e não geram cobrança enquanto vigentes.</p>

  <h3>3. Renovação</h3>
  <p>A assinatura é renovada automaticamente ao fim de cada período (mensal ou anual), com nova cobrança no mesmo meio de pagamento, até o cancelamento. Avisos de renovação podem ser enviados por e-mail e, se autorizado, pelo WhatsApp. Alterações de preço só valem para renovações futuras e são informadas com antecedência.</p>

  <h3>4. Atraso e suspensão</h3>
  <p>Com cobrança vencida há mais de {{ config('wsf.billing.grace_days') }} dias, a conta é suspensa: os dados continuam disponíveis para consulta e exportação, mas novos lançamentos e o assistente ficam bloqueados até a regularização. Confirmado o pagamento, o acesso é restabelecido automaticamente.</p>

  <h3>5. Cancelamento, arrependimento e reembolso</h3>
  <p><b>Direito de arrependimento (Código de Defesa do Consumidor, art. 49):</b> o cliente pode desistir da contratação em até 7 (sete) dias corridos contados do pagamento, com devolução integral do valor pago, pelo mesmo meio de pagamento, solicitando pelo painel (Assinatura) ou pelo suporte.</p>
  <p>Após esse prazo, o cancelamento pode ser feito a qualquer momento no painel e interrompe as renovações seguintes; o acesso continua até o fim do período já pago. Valores de períodos já iniciados não são devolvidos proporcionalmente, salvo falha na prestação do serviço ou previsão legal. Estornos e contestações de pagamento (chargeback) suspendem o acesso relativo ao período estornado.</p>
  <p>Após o cancelamento, os dados ficam disponíveis para consulta e exportação por {{ config('wsf.lgpd.retention_days_after_cancel') }} dias e depois são eliminados, exceto o que a lei obriga a guardar.</p>

  <h3>6. WhatsApp</h3>
  <p>O assistente usa a API oficial do WhatsApp Business e segue as políticas da Meta. <b>O WS Finanças em Dia nunca inicia a conversa:</b> a comunicação começa somente depois que o cliente envia voluntariamente a primeira mensagem (por exemplo, a mensagem de ativação com o código gerado no cadastro). Um mesmo número de WhatsApp só pode estar vinculado a uma conta.</p>
  <p>Mensagens automáticas — relatórios semanais e mensais, lembretes de contas, avisos de vencimento e avisos da assinatura (pagamento, renovação) — só são enviadas a números validados <b>e com autorização expressa</b> do cliente, que pode ser revogada a qualquer momento no painel ou respondendo <b>PARAR</b>. Fora da janela de 24 horas após a última mensagem do cliente, só são usados modelos de mensagem aprovados pela Meta.</p>

  <h3>7. Responsabilidades do cliente</h3>
  <p>Fornecer dados verdadeiros, manter senhas em sigilo, autorizar apenas números de WhatsApp de pessoas de confiança e conferir os lançamentos registrados pelo assistente (que pede confirmação quando há dúvida).</p>

  <h3>8. Privacidade</h3>
  <p>O tratamento de dados pessoais segue a Lei Geral de Proteção de Dados (Lei 13.709/2018) e está descrito na <a href="{{ route('privacy') }}">Política de privacidade</a>.</p>

  <h3>9. Aceite e alterações</h3>
  <p>O aceite destes termos é registrado com a versão, a data e o horário. Alterações relevantes são comunicadas com antecedência e exigem novo aceite quando a lei assim determinar.</p>

  <h3>10. Foro</h3>
  <p>Fica eleito o foro do domicílio do consumidor, quando aplicável o Código de Defesa do Consumidor; nos demais casos, o foro de {{ $L::get('foro') }}.</p>
</article>
@endsection
