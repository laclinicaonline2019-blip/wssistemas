<div class="wrap" style="padding:32px 0;max-width:780px">
  <h1>Política de privacidade</h1>
  <p class="muted">Modelo inicial, para revisão do advogado e do encarregado de dados antes de publicar.</p>
  <div class="caixa">
    <h2>Quais dados usamos e para quê</h2>
    <ul>
      <li><strong>Cadastro</strong> (nome, celular, e-mail, estado, cidade e, se quiser, bairro): criar a conta, mostrar clínicas da sua região e falar com você sobre pedidos.</li>
      <li><strong>CPF</strong>: pedido só na hora de pagar, porque a emissão da cobrança exige.</li>
      <li><strong>Compras, vouchers e avaliações</strong>: prestar o serviço, cumprir obrigações fiscais e resolver problemas.</li>
      <li><strong>Pedidos médicos e documentos</strong>: são dados de saúde. Só usamos com a sua autorização, para montar o orçamento.</li>
      <li><strong>Localização</strong>: só quando você toca em "Usar minha localização". Serve para calcular a distância naquela pesquisa e não fica ligada à sua conta.</li>
      <li><strong>Pesquisas</strong>: guardamos o que foi procurado e a cidade, sem ligar ao seu nome, para saber que serviços faltam.</li>
      <li><strong>Segurança</strong>: endereço IP e registros de acesso, para proteger as contas.</li>
    </ul>
    <h2>Documentos médicos</h2>
    <p>Ficam criptografados, fora da área pública do site. Só a equipe de atendimento abre, e cada abertura fica registrada. As clínicas recebem apenas o nome do procedimento e a região. São apagados sozinhos <?= Documentos::dias() ?> dias depois do fim do orçamento, e você pode apagar antes, na página do orçamento.</p>
    <h2>Com quem compartilhamos</h2>
    <ul><li>Com a clínica que você contratou, depois do pagamento, para o atendimento.</li><li>Com o meio de pagamento (Asaas, Mercado Pago ou Cielo), para cobrar e devolver valores.</li><li>Com o WhatsApp, quando você fala conosco por lá ou aceita receber avisos.</li><li>Com autoridades, quando a lei obriga.</li></ul>
    <p>Não vendemos dados.</p>
    <h2>Seus direitos</h2>
    <p>Em <a href="<?= url('minha-conta') ?>#dados">Minha conta</a> você corrige seus dados, baixa uma cópia e encerra a conta. Dados de compras ficam guardados pelo prazo que a lei exige, sem uso para outra coisa. Para outros pedidos, use <a href="<?= url('ajuda') ?>">Fale com a gente</a><?php if (setting('contato_email')): ?> ou escreva para <?= e(setting('contato_email')) ?><?php endif; ?>.</p>
    <h2>Cookies</h2>
    <p>Usamos só os cookies necessários para manter você conectado e proteger os formulários.</p>
  </div>
</div>
