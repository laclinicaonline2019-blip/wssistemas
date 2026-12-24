# Facilit Saúde — instalação na HostGator

Marketplace de consultas e exames: clínicas associadas publicam procedimentos com preço e vagas, pacientes cadastrados compram online, o pagamento é dividido (split) na hora entre a clínica e a plataforma, e a clínica atende pelo gestor de pedidos.

Feito em PHP 8.3 + MySQL, sem Composer: roda em qualquer plano da HostGator com cPanel.

---

## 1. O que tem no pacote

```
facilit-saude-hostgator/
├── public_html/   → vai para a pasta public_html do cPanel (é o que o visitante acessa)
├── facilit-app/   → vai para a pasta do seu usuário, FORA da public_html (código, banco, logs)
├── LEIA-ME.md
└── docs/
    ├── MANUAL-ATUALIZACAO.md     já tem o site no ar? comece por aqui
    ├── BACKUP.md e ROLLBACK.md   cópia de segurança e volta
    ├── RELATORIO-TESTES.md       real, simulado e pendente
    ├── RELATORIO-SEGURANCA.md
    ├── MATRIZ-RASTREABILIDADE.md os 42 requisitos
    ├── JURIDICO.md               pontos para o advogado, por categoria
    ├── PENDENCIAS-EXTERNAS.md    o que depende de terceiros
    └── CHECKLIST-HOMOLOGACAO.md  o que conferir antes de abrir ao público
```

Deixar `facilit-app` fora da `public_html` é a principal proteção: ninguém consegue abrir o código, a senha do banco ou os logs pelo navegador.

## 2. Passo a passo no cPanel

1. **PHP 8.3**: cPanel → *Selecionar versão do PHP* (ou *MultiPHP Manager*) → escolha **PHP 8.3** para o domínio. Na mesma tela, confirme que estão marcadas as extensões `pdo_mysql`, `mbstring`, `gd`, `curl`, `fileinfo`, e `openssl`.
2. **SSL grátis**: cPanel → *SSL/TLS Status* → *Run AutoSSL*. Espere o cadeado ficar verde. O sistema força HTTPS sozinho.
3. **Banco de dados**: cPanel → *Bancos de dados MySQL*:
   - crie o banco (ex.: `usuario_facilit`);
   - crie um usuário com senha forte (use o gerador de senha do cPanel);
   - adicione o usuário ao banco com **Todos os privilégios**.
4. **Enviar os arquivos**: cPanel → *Gerenciador de arquivos*:
   - entre em `/home/SEU_USUARIO/` (a pasta acima da `public_html`) e envie o **zip**; clique em *Extrair*;
   - mova a pasta `facilit-app` para `/home/SEU_USUARIO/facilit-app`;
   - mova **o conteúdo** de `public_html` do pacote para dentro da sua `public_html` (inclua os arquivos ocultos `.htaccess` e `.user.ini` — no Gerenciador, *Configurações → Mostrar arquivos ocultos*).
5. **E-mail remetente**: cPanel → *Contas de e-mail* → crie `nao-responda@seudominio.com.br` (usado para recuperação de senha e avisos de pedidos).
6. **Instalar**: abra `https://seudominio.com.br/install.php`, preencha o banco, o e-mail e uma senha forte de administrador. **Não marque** "dados de demonstração" no site oficial.
7. Depois de instalar:
   - **apague** o arquivo `public_html/install.php` (o sistema já o trava, mas apagar é mais seguro);
   - abra `/home/SEU_USUARIO/facilit-app/app/config.php` e troque `mail_from` pelo e-mail criado no passo 5.
8. Entre como administrador e vá em **Segurança da conta** → ative a **verificação em duas etapas** (Google Authenticator). O sistema exige isso de administradores e clínicas.

> Usa um subdomínio ou domínio adicional? No cPanel você escolhe a pasta raiz dele: aponte para uma pasta com o conteúdo de `public_html` e deixe `facilit-app` um nível acima dela.

## 3. Configurar os pagamentos (split)

Tudo em **Admin → Pagamentos e ajustes**. Comece com *Ambiente: Teste (sandbox)* e *Modo demonstração* ligado; quando os testes com dinheiro de mentira passarem, mude para **Produção** e **desligue o modo demonstração**.

| Gateway | O que a plataforma configura | O que cada clínica faz | Como o split funciona |
|---|---|---|---|
| **Asaas** | Chave de API da conta Facilit; webhook `https://seudominio.com.br/webhook/asaas` com o token mostrado na tela | Informa o *Wallet ID* da conta Asaas dela, ou clica em "Criar conta Asaas" | A cobrança é emitida na conta da plataforma e a parte da clínica vai para a carteira dela quando o pagamento é recebido. A tarifa do Asaas sai da comissão da plataforma. |
| **Mercado Pago** | Client ID e Client Secret da aplicação (modelo Marketplace) e a URL de redirecionamento mostrada na tela | Clica em "Conectar Mercado Pago" e autoriza | A cobrança é feita na conta da clínica e o Mercado Pago transfere a comissão (`marketplace_fee`) para a plataforma. A tarifa do Mercado Pago é descontada da clínica. |
| **Cielo** | MerchantId e ClientSecret do contrato **Split Cielo** (Master); post de notificação `https://seudominio.com.br/webhook/cielo` | Recebe da plataforma o código de seller (*Subordinate MerchantId*) | Venda no cartão com a clínica como subordinada; a taxa da plataforma vai como MDR. Exige contrato de marketplace com a Cielo. |

Sobre o dinheiro "cair na hora": o split é feito no momento em que o pagamento é confirmado. Pix fica disponível em minutos; cartão segue o calendário de recebíveis de cada gateway (a clínica pode antecipar na conta dela).

## 4. Comissão da plataforma

O sistema usa a primeira que existir, nesta ordem: campanha, procedimento na clínica, categoria na clínica, geral da clínica, padrão da categoria, padrão da plataforma (15% de fábrica).

- A filial usa a regra dela. Se não houver, usa a da matriz.
- **Campo vazio herda. Zero é 0%.**
- Tudo em *Admin → Clínicas → Gerenciar* e *Taxas de comissão*, com data de início, histórico e simulação.
- Venda feita mantém a comissão do dia da compra.
- Preencha as tarifas do seu contrato Asaas em *Taxas de comissão* e escolha o que fazer quando a comissão não cobre a tarifa: impedir a venda ou descontar da clínica (só Pix).
- Os percentuais nunca aparecem em páginas públicas.

## Orçamentos, comissão a receber e sorteio

**Clientes pelo WhatsApp.** Os clientes entram por três caminhos: mensagem no WhatsApp da Facilit, página `/pedir-orcamento` ou cadastro feito por você em *Admin → Clientes WhatsApp*. Você escolhe as clínicas e cada uma responde pelo painel, pelo link que recebe ou pelo WhatsApp (`OR123456 R$ 250,00`). O cliente compara os preços e escolhe pagar pelo site ou na clínica. *Admin → Clientes nas clínicas* mostra quem foi para onde.

**Sem a conexão oficial da Meta**, tudo funciona com botões que abrem o WhatsApp com a mensagem pronta. **Com a conexão** (*Clientes WhatsApp → Conexão*), as mensagens chegam e saem sozinhas. A Meta pede número exclusivo e modelos de mensagem aprovados, e pode cobrar por mensagem.

**Pago pelo site:** a comissão já sai no split. **Pago na clínica:** a clínica registra o valor e a comissão entra em *Receber das clínicas*. O fechamento é semanal, quinzenal ou mensal, conforme a clínica (*Clínicas → clínica*), e sai sozinho. Ali você dá baixa total ou parcial. Venceu sem baixa, a clínica fica inadimplente e não recebe clientes novos. Passado o prazo de *Suspender após*, sai da vitrine. Quando quita, volta sozinha.

**Conferência do valor.** O cliente informa quanto pagou (`paguei 250,00 na clínica`, ou na página do orçamento) e o sistema compara com o valor que a clínica registrou. Se for diferente, o caso aparece em *Clientes nas clínicas* para você decidir. Isso mostra clínica que registra valor menor para pagar menos comissão. Funciona com ou sem sorteio.

**Sorteio mensal (opcional, vem desligado).** Enquanto estiver desligado, nenhum cupom sai e o cliente não vê nada sobre sorteio. Para lançar: *Admin → Sorteio (desligado)*, preencha o prêmio, salve as regras e clique em *Ligar sorteio*. Só concorrem atendimentos registrados depois de ligar. Desligar para os cupons novos, mas os que já saíram continuam valendo e o sorteio daquele mês ainda pode ser feito.

Com o sorteio ligado, cada valor confirmado gera cupons numerados, 1 a cada R$ 100 (você muda na mesma tela). Pagamento pelo site gera cupom sozinho quando o atendimento é confirmado. Terminado o mês, digite o número do 1º prêmio da Loteria Federal. O sistema divide esse número pela quantidade de cupons válidos, e o resto da conta é a posição do cupom ganhador na lista, começando em zero. *Baixar cupons* dá a lista para qualquer pessoa conferir.

> Sorteio ligado a compra ou pagamento precisa de **autorização prévia do Ministério da Fazenda** (Secretaria de Prêmios e Apostas, Lei 5.768/71). Confirme as regras com um advogado antes de divulgar. A regra de apuração autorizada pode ser diferente da que está aqui.

**Asaas:** ligue *Integrações → Segurança → Habilitar Split* na conta da Facilit. O botão que cria a conta da clínica só funciona se a conta da Facilit for de **CNPJ**. Com conta de CPF, a clínica abre a conta dela e informa o Wallet ID. A comissão precisa cobrir a tarifa do Asaas, senão ele recusa a cobrança (aparece em vermelho na *Visão geral*). No Pix, o Asaas pode pedir sua autorização por SMS ou Token para devolver. Boleto não tem estorno automático: o pedido aparece em vermelho na *Visão geral* até você devolver o valor.

## Campanhas, vouchers, contatos e Clube de Benefícios

**Campanhas** (*Admin → Campanhas* e *Painel da clínica → Campanhas*). Aparecem no carrossel da página inicial, com o bairro e a cidade do cliente na frente. Cada clínica cria 1 por dia. Campanha removida também conta; para acertar algo, a clínica edita a mesma, e as vendas feitas mantêm preço e condições. Em *Regras* você muda o limite, a publicação (com aprovação ou automática), a quantidade no carrossel (0 = todas), a rolagem e os destaques patrocinados. Para criar em nome de uma clínica, ela precisa marcar a autorização no painel dela. Preços só são enviados para quem entrou na conta.

**Vouchers.** Saem quando o pagamento é confirmado: um por procedimento ou pacote, com QR Code, na conta do cliente, no e-mail (PDF) e no WhatsApp oficial, se o cliente autorizou. A clínica valida em *Validar voucher*, com a câmera do celular, leitor de QR ou código. Em pacotes, cada sessão é registrada separadamente (campo *Sessões incluídas* no procedimento). Cancelamento e estorno invalidam na hora. O admin prorroga a validade dentro do pedido.

> Guarde o `facilit-app/app/config.php`. A chave `app_key` dele assina os vouchers: se ela mudar, os vouchers já emitidos deixam de ser aceitos.

**Contatos das clínicas.** Telefone, WhatsApp e e-mail só aparecem no pedido pago. Antes disso, o cliente fala com vocês pelo WhatsApp da plataforma (*Pagamentos e ajustes*) ou pela página `/ajuda`, que cai em *Admin → Atendimento*. Reclamações e segurança do paciente usam a mesma página, a qualquer momento. Nesses casos, você pode liberar o contato dentro do pedido, com motivo registrado. Textos com telefone, link ou rede social são recusados. Imagens novas esperam a sua conferência em *Admin → Moderação*, porque o sistema não lê o que está escrito dentro da imagem.

**Avaliações.** O pedido de avaliação sai sozinho no primeiro uso do voucher. Só avalia quem pagou e foi atendido, uma vez por pedido. Esconder uma avaliação exige motivo, e nota baixa não é motivo.

**Clube de Benefícios** (*Admin → Clube de Benefícios*). Você define brindes, período, regulamento e quem pode participar. Só contam atendimentos pagos e realizados. *Sorteio, concurso ou vale-brinde* fica bloqueado até você informar o número da autorização e marcar a validação do advogado.

> Peça ao seu advogado para conferir também a modalidade de benefício, o regulamento e a divulgação de preços e descontos em saúde (regras do CFM e dos outros conselhos).

**Indicadores** (*Admin → Indicadores*): visualizações, cliques, vendas e conversão por campanha, vouchers, satisfação, clientes recorrentes, clube e brindes.

**WhatsApp oficial:** crie também na Meta os modelos do voucher e do pedido de avaliação. Os textos estão em *Clientes WhatsApp → Conexão*.

## Conciliação com o Asaas

*Admin → Conciliação* compara cada pedido com a cobrança real: valor, pagamento, parte da clínica, tarifa e devolução. Clique em **Conferir agora** para o mês da tela. O Asaas demora alguns segundos para responder.

- **Confere:** tudo igual. **Em andamento:** falta algo normal, como o cliente pagar. **Divergente:** precisa de você.
- Quando há correção segura, aparece um botão (*Marcar como pago*, *Marcar como estornado*, *Cancelar cobrança*). O sistema consulta o Asaas de novo antes de corrigir. Nada é corrigido sozinho.
- *Já resolvi* tira o caso da lista. Ele volta se a situação mudar.
- Vendas por Mercado Pago e Cielo não entram.

**Para conferir todo dia sozinho**, crie em cPanel → *Tarefas Cron* uma tarefa diária, com o seu usuário no lugar de SEU_USUARIO:

```
php /home/SEU_USUARIO/facilit-app/cron.php
```

Sem o cron, a conferência dos últimos 60 dias tenta rodar quando você abre o painel, no máximo a cada 12 horas. Isso depende da hospedagem.

## Atualizar uma instalação que já existe

**Não use este pacote completo por cima.** Use o zip de atualização e siga `docs/MANUAL-ATUALIZACAO.md`.

## 5. Segurança incluída

- Código, configuração, banco e logs fora da pasta pública; `.htaccess` bloqueia arquivos ocultos, `.sql`, `.log`, execução de PHP em `uploads/` e varreduras comuns (wp-login, phpmyadmin, `../`, `union select`).
- HTTPS obrigatório com HSTS; cabeçalhos CSP (nenhum script de terceiros ou embutido), anti-clickjacking e nosniff.
- Senhas com bcrypt; política de senha forte; bloqueio da conta por 15 min após 5 erros; limite de tentativas por IP gravado no banco (login, cadastro, cupom, cartão, recuperação de senha).
- Verificação em duas etapas (TOTP) obrigatória para administradores e clínicas; clientes não precisam.
- Token CSRF em todos os formulários + checagem de origem; sessão com expiração por inatividade e novo ID a cada login.
- Todas as consultas ao banco com *prepared statements* (sem SQL injection); toda saída escapada (sem XSS).
- Fotos enviadas são **recodificadas** (qualquer código escondido na imagem é descartado).
- Chaves dos gateways e tokens das clínicas **criptografados** no banco (AES-256-GCM).
- Webhooks autenticados (token do Asaas) ou conferidos direto na API do gateway (Mercado Pago e Cielo) — um aviso falso não aprova pedido.
- Dados do cartão (Cielo) vão direto ao gateway e nunca são gravados.
- Trilha de auditoria (Admin → Avisos e auditoria): logins, falhas, bloqueios e ações do admin.
- Armadilha anti-robô nos cadastros.

### Rotina recomendada
- cPanel → **Backup** semanal do banco e da pasta `facilit-app/storage` (ou o JetBackup da HostGator).
- Ative o **Cloudflare** grátis no domínio (proteção contra DDoS). Se ativar, mude `trust_cloudflare` para `true` no `config.php`.
- Revise *Avisos e auditoria* uma vez por semana.
- Nunca compartilhe o login de admin: crie um usuário por pessoa.

## 6. Primeiro uso

1. **Admin**: confira *Serviços*, *Especialidades* e a comissão padrão; configure os gateways.
2. **Clínicas** se cadastram em `/associar-clinica` (endereço, serviços oferecidos, responsável técnico). Você aprova em *Admin → Clínicas*.
3. A clínica configura o **recebimento**, cadastra **procedimentos** (preço de balcão, preço Facilit, vagas), **médicos**, **fotos do ambiente** e o **perfil**.
4. **Pacientes** se cadastram e passam a ver os preços com desconto, compram, recebem o voucher e combinam o horário pelo chat do pedido.
5. Depois do atendimento, o paciente **avalia** (6 critérios da clínica e a satisfação com o Facilit) e a clínica pode **responder em público**.

## 7. Problemas comuns

| Sintoma | Solução |
|---|---|
| Página em branco ou erro 500 | Confira se o PHP é 8.3 e veja `facilit-app/storage/logs/php-error.log` e `app.log`. |
| "Não foi possível conectar" no instalador | Confira nome do banco/usuário (na HostGator eles têm o prefixo do seu usuário, ex.: `joao_facilit`). |
| Pagamento aprovado mas pedido parado | Veja *Admin → Avisos dos gateways*; confira a URL do webhook. O admin pode marcar como pago após conferir no painel do gateway. |
| E-mails não chegam | Crie a conta do `mail_from` no cPanel e configure SPF/DKIM em *Email Deliverability*. |
| Clínica perdeu o celular do 2FA | Admin → Usuários → *Zerar 2 etapas*. |
