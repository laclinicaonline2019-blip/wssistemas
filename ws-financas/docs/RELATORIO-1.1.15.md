# Relatório — 1.1.15: fim das mensagens espontâneas + lembretes de renovação da assinatura · WS Finanças em Dia

- **Versões:** anterior **1.1.14** → nova **1.1.15**. Entregue para **homologação**; nada foi publicado em produção.
- **Escopo:** o "complemento obrigatório" da 1.1.15:
  - lembretes automáticos de renovação da assinatura pelo WhatsApp, a **única** exceção às mensagens espontâneas;
  - alertas, lembretes de contas e relatórios deixam de ser disparados pelo sistema e passam a seguir junto com a resposta à primeira pergunta ou ao primeiro lançamento do dia.
- **Mantido sem alteração:** planos, preços, credenciais, chaves, configurações existentes, integrações (WhatsApp, Asaas, IA, e-mail), auditoria e backups.
- **Migração:** **aditiva**. Cria somente a tabela `whatsapp_contact_prefs` (autorização de cada número para os lembretes de renovação). Nenhuma tabela, coluna ou registro existente é alterado. A reversão mantém a tabela.
- **Pacote:** `dist/ws-financas-1.1.15.zip`, com SHA-256 em `dist/ws-financas-1.1.15.zip.sha256` (aceita origem a partir da 1.1.1).
- **Registro do teste ponta a ponta:** `dist/e2e-1.1.15.log`.
- **Checklist de publicação:** [CHECKLIST-PUBLICACAO-COMERCIAL.md](CHECKLIST-PUBLICACAO-COMERCIAL.md) (atualizado para a 1.1.15).

---

## 1. Proteção central contra mensagens espontâneas

Todo envio pelo WhatsApp passa por um único ponto (`WhatsAppClient`). Antes de chamar a Meta, ele confere **para que** é a mensagem:

| Finalidade | Quando é permitida |
|---|---|
| **Resposta** (padrão) | Só para o número cuja mensagem está sendo processada naquele momento (o cliente escreveu, o sistema responde). |
| **Renovação** | Só de dentro do serviço de lembretes de renovação, depois das verificações da seção 3, e só para o número escolhido por ele. |
| Qualquer outra (alertas, lembretes de contas, relatórios, código antigo ou futuro) | **Bloqueada.** |

Um envio bloqueado:

- não chega à Meta;
- fica registrado no log do sistema e no diagnóstico do WhatsApp (`envio_bloqueado`), sem conteúdo nem número completo.

Nem quem marcar a mensagem como "renovação" fora do serviço consegue enviar (testado).

## 2. Avisos do dia: só junto com a resposta ao cliente

Como pedido: *"Somente os lembretes de renovação saem espontaneamente. Alertas, lembretes de contas e relatórios automáticos deixam de ser enviados pelo WhatsApp (continuam visíveis no painel e respondendo quando o cliente pergunta)… só após o cliente fizer a primeira pergunta do dia ou fizer o primeiro lançamento do dia."*

**Como ficou**

- As rotinas `wsf:alertas` e `wsf:reminders` saíram da agenda. Os comandos continuam existindo e não enviam nada.
- Os relatórios semanais e mensais continuam agendados:
  - por **e-mail**, são enviados como antes;
  - pelo **WhatsApp**, ficam "aguardando".
- Na **primeira pergunta ou no primeiro lançamento do dia**, o cliente recebe a resposta normal e, logo depois, uma mensagem **"📌 Avisos do dia"**, na mesma conversa que ele abriu. Ela traz:
  - os alertas do Planejamento: contas a vencer, que vencem hoje, atrasadas, dívidas, valores a receber, risco de saldo, metas, limites;
  - as **contas a pagar do dia**;
  - em seguida, os **relatórios** semanal ou mensal que estiverem aguardando.

**O que não dispara os avisos**

- saudação, "ajuda", "não" e respostas soltas;
- uma pergunta do assistente ainda pendente (os avisos esperam a conversa se resolver).

Um "sim" ou um número que confirma um lançamento **conta** como lançamento.

**Autorizações:** as mesmas de antes.

- Avisos e contas do dia: só para números com **"Aceita lembretes"** e permissão para ver a entidade inteira.
- Relatórios: só para quem escolheu recebê-los pelo WhatsApp.

**Repetição e falhas**

- Cada aviso sai **uma vez** por número. O registro fica em Planejamento → Histórico, no canal "resumo".
- Um envio que falha é tentado de novo na próxima interação, até 3 vezes.
- Um relatório de período já passado não é entregue atrasado. Ele fica como "expirado" e continua disponível pelo painel ou perguntando "relatório".

**Telas atualizadas**

- Planejamento: o campo "Horário dos lembretes" deixou de ter efeito e foi retirado da tela. O valor salvo é mantido.
- Configurações → WhatsApp: o texto explica a nova regra.
- A resposta do assistente ao ativar avisos também mudou.

## 3. Lembretes de renovação da assinatura (única exceção)

### 3.1 Regras atendidas

| # | Regra pedida | Como foi feito |
|---|---|---|
| 1 | Só se a renovação não estiver confirmada | O alvo é a próxima cobrança em aberto (pendente ou vencida com vencimento ≥ hoje). Sem cobrança aberta, é o fim do período atual. Pagamento confirmado move o período e o lembrete deixa de valer. |
| 2 | Conferir assinatura e Asaas antes de cada envio | Antes de **cada** envio, as cobranças da assinatura são consultadas no Asaas (só leitura) e os pagamentos são baixados, pela mesma rotina do webhook. Depois a situação é conferida de novo. Se o Asaas não responder, o lembrete **não** é enviado: fica como "falha" e é tentado de novo na hora seguinte, até 3 vezes. |
| 3 | Cancelar os restantes ao confirmar | Toda confirmação de pagamento (webhook, sincronização ou baixa manual) cancela na hora os níveis ainda não enviados daquele vencimento: histórico "cancelado (pago)" e evento `lembretes_renovacao_cancelados` na assinatura. |
| 4 | Sem duplicidade | A chave única por assinatura + vencimento + nível protege contra rotina repetida, duas rotinas ao mesmo tempo e reenvio de webhook. |
| 5 | Só para o titular ou o responsável financeiro | Recebe o número validado e ativo do **administrador** da conta (o perfil com a permissão de gerir a assinatura): o mais antigo e, se ele não tiver número, o seguinte. Funcionários, contadores e números sem usuário nunca recebem. |
| 6 | Plano, vencimento, valor e link seguro | O valor é o da cobrança aberta (senão, o preço da assinatura). O link é o da cobrança no Asaas, aceito só se for `https://…asaas.com`. Sem ele, vai o link da página **Assinatura** do painel, que exige login. |
| 7 | Modelo de utilidade aprovado | Dentro da janela de 24 h da Meta, vai o texto completo. Fora dela, vai o modelo configurado pelo proprietário. Sem modelo, o lembrete **não** é enviado e fica no histórico como "não enviado". |
| 8 | Autorizações do cliente | Novo item **"Receber lembretes de renovação da assinatura"** no número do administrador (Configurações → WhatsApp). Vem marcado. Desmarcado, nada é enviado (fica registrado). |
| 9 | Registro no painel | **Proprietário → Lembretes de renovação**: enviados, falhas (com o motivo), cancelados por pagamento e não enviados (com o motivo). |
| 10 | Sem lembretes retroativos | Só no **dia exato** de cada nível. Se o sistema ficou parado no dia de 30 ou 15, esses lembretes não são enviados depois. |
| 11 | Mensal: evitar o de 30 dias logo após o pagamento | Nos planos mensais, os níveis de 15 dias ou mais não são enviados se houve pagamento confirmado nos últimos **10 dias** (configurável). Ficam no histórico com o motivo. |
| 12 | Nunca criar cobrança no Asaas | O serviço só **lê** as cobranças. Nenhuma chamada de criação ou alteração (testado: nenhuma requisição além de GET). |

**Quem não recebe**

- assinatura cancelada ou com cancelamento agendado;
- assinatura suspensa ou em atraso (essas já têm o fluxo de inadimplência);
- conta suspensa;
- plano gratuito;
- período de teste sem assinatura contratada.

### 3.2 Horário

- O padrão é **a partir das 9h no horário do cliente**, configurável entre 6h e 20h. Nada é enviado depois das 21h.
- O horário segue o fuso pelo DDD do número:
  - Acre: UTC−5;
  - Amazonas, Roraima, Rondônia, Mato Grosso e Mato Grosso do Sul: UTC−4;
  - demais estados: horário de Brasília.
- A rotina `wsf:renovacao` roda de hora em hora (minuto 7). Cada lembrete sai na primeira execução depois do horário do cliente.

### 3.3 Mensagem (dentro da janela de 24 h)

```
Olá! Este é um lembrete do WS Finanças em Dia.
Sua assinatura está próxima do vencimento.

Plano: Profissional
Vencimento: 04/12/2026
Faltam: 2 dias
Valor da renovação: R$ 69,90

Para continuar utilizando seu assistente financeiro sem interrupções, realize a renovação pelo link abaixo:
https://sandbox.asaas.com/i/e2e209875

Caso já tenha efetuado o pagamento, aguarde a confirmação.

WS Finanças em Dia — Seu assistente financeiro inteligente.
```

### 3.4 Modelo para aprovar na Meta (fora da janela de 24 h) 🔧

1. Crie o modelo em **Meta Business → WhatsApp → Modelos de mensagem**, categoria **Utilidade**, idioma Português (BR).
   - Sugestão de nome: `lembrete_renovacao`.
   - Corpo com 5 variáveis, nesta ordem:

```
Olá! Este é um lembrete do WS Finanças em Dia.
Sua assinatura está próxima do vencimento.

Plano: {{1}}
Vencimento: {{2}}
Faltam: {{3}}
Valor da renovação: {{4}}

Para continuar utilizando seu assistente financeiro sem interrupções, realize a renovação pelo link abaixo:
{{5}}

Caso já tenha efetuado o pagamento, aguarde a confirmação.

WS Finanças em Dia — Seu assistente financeiro inteligente.
```

2. Depois de aprovado, informe o nome do modelo e o idioma (`pt_BR`) em **Proprietário → Lembretes de renovação**. Não é preciso editar o `.env`.

## 4. Painel do proprietário — "Lembretes de renovação" (novo item do menu)

- **Configuração:**
  - ligar/desligar;
  - dias de antecedência (padrão `30, 15, 2, 1`, de 1 a 60);
  - horário inicial no fuso do cliente (padrão 9h);
  - nome e idioma do modelo aprovado;
  - período sem os lembretes longos após o pagamento, nos planos mensais (padrão 10 dias).
- Alterações ficam na auditoria (`renovacao.configuracao`).
- **Mensagem de exemplo** e o botão **"Verificar e enviar agora"**, que executa a mesma rotina com as mesmas regras.
- **Histórico** com filtros (enviados, falhas, cancelados, não enviados). Mostra cliente, plano, vencimento, nível, final do número, situação, tentativas e motivo.
- Nenhum preço, plano ou credencial é alterado por esta tela. A configuração fica num item novo (`renovacao`) das configurações da plataforma.

## 5. Banco de dados

| Item | Mudança |
|---|---|
| `whatsapp_contact_prefs` (nova) | `id`, `account_id`, `whatsapp_contact_id` (único), `renewal_reminders` (padrão: sim), datas. Sem linha = aceita os lembretes. |
| `notification_logs` (existente, 1.1.12) | Sem mudança de estrutura. Os lembretes de renovação usam `kind = renovacao` e a chave `renov:<assinatura>:<vencimento>:<dias>`. Os avisos do dia usam `channel = resumo`. |
| `report_runs` (existente) | Sem mudança de estrutura. Novos valores de situação: `aguardando` (esperando a interação do cliente) e `expirado` (período passou). |
| `platform_settings` (existente) | Nova chave `renovacao`, criada só quando o proprietário salva a tela. |

A migração é idempotente e o `down()` não apaga nada.

## 6. Testes automatizados

Suíte completa: **245 testes** em quatro bancos, com o mesmo resultado em todos.

| Banco | Resultado |
|---|---|
| SQLite | 241 aprovados, 4 ignorados (recursos exclusivos de MySQL) |
| MariaDB 10.11 | 244 aprovados, 1 ignorado |
| MySQL 8.0.46 | 244 aprovados, 1 ignorado |
| Percona 5.7.44 (igual à HostGator) | 244 aprovados, 1 ignorado |

### 6.1 Novos — `tests/Feature/LembretesRenovacao1115Test.php` (18 testes, 128 verificações)

- **Plano mensal na janela de 24 h:**
  - texto completo com plano, vencimento, "Faltam: 2 dias", valor e link do Asaas;
  - rotina repetida no mesmo dia não duplica;
  - no dia seguinte sai "Faltam: 1 dia", mas só a partir das 9h;
  - nenhuma cobrança é criada.
- **Fora da janela:** sem modelo, o lembrete fica "não enviado"; com modelo, vai o modelo com os 5 parâmetros na ordem.
- **Sem retroativos:** com o sistema parado nos dias de 30 e 15, só o nível do dia é enviado; dia sem nível e dia do vencimento não geram nada.
- **Plano anual:** lembrete de 30 dias, R$ 999,00 e link da página Assinatura (não havia cobrança aberta).
- **Link que não é do Asaas** nunca vai na mensagem.
- **Pagamento antecipado:** após a baixa, os níveis 1, 15 e 30 ficam "cancelados" na hora, com evento na assinatura, e nada sai depois.
- **Mensal recém-pago:** não recebe o lembrete de 30 dias.
- **Renovação automática no Asaas** (API simulada na camada HTTP):
  - com a cobrança pendente, o lembrete sai com o link do Asaas;
  - quando o Asaas passa a mostrar o pagamento recebido, a consulta feita antes do envio baixa o pagamento, renova o período e cancela o restante;
  - **nenhuma** requisição além de GET.
- **Asaas fora do ar:** nada é enviado, "falha" com o motivo, até 3 tentativas.
- **Reenvio do webhook** (mesmo evento duas vezes + outro evento do mesmo pagamento): um único pagamento confirmado e um único cancelamento.
- **Quem não recebe:**
  - assinatura cancelada, com cancelamento agendado, suspensa, em atraso, em teste sem contrato ou gratuita;
  - conta suspensa.
  - Em todos esses casos, nada é verificado nem registrado.
- **Destinatário:** só o titular. O funcionário (perfil financeiro), mesmo com número validado e conversa aberta, nunca recebe. O titular desativa e reativa pelo painel.
- **Titular sem número validado:** "não enviado", com o motivo.
- **Fuso pelo DDD:** número do Acre não recebe às 8h30 locais, recebe às 9h05 e nunca depois das 21h.
- **Falha de envio na Meta:** a nova tentativa na hora seguinte envia, sem duplicar.
- **Proteção central:** bloqueia texto espontâneo, modelo de alerta, "renovação" fora do serviço e resposta para outro número.
- **Painel do proprietário:** configurar, desativar (a rotina não faz nada), validar os campos, histórico, "Verificar agora". Um cliente comum não acessa.
- **Agenda:** só `wsf:renovacao`, sem `wsf:alertas` e sem `wsf:reminders`.

### 6.2 Reescritos para a nova regra

- **`PlanejamentoAlertasTest`:**
  - a rotina não envia nada;
  - os avisos seguem com a resposta à primeira pergunta e não se repetem;
  - "ajuda" não dispara;
  - "Aceita lembretes" é respeitado;
  - as contas do dia seguem com o primeiro lançamento;
  - uma falha é tentada de novo na próxima interação, até 3 vezes.
- **`ControleDeGastosTest`:**
  - o relatório automático fica aguardando;
  - é entregue com a resposta, uma única vez;
  - relatório de período passado expira;
  - o e-mail funciona como antes.

## 7. Roteiro de homologação (WhatsApp real)

1. Faça o backup e atualize pelo painel com `ws-financas-1.1.15.zip` ("Pacote válido: 1.1.14 → 1.1.15"). A migração cria só a tabela nova.
2. **Sem mensagens espontâneas.** Com uma conta a pagar vencendo hoje e "Aceita lembretes" marcado, aguarde a hora passar. Nada deve chegar pelo WhatsApp.
3. **Avisos do dia:**
   1. Mande "oi": só a saudação.
   2. Mande uma pergunta, por exemplo "qual meu saldo?": a resposta e, em seguida, "📌 Avisos do dia".
   3. Mande outra pergunta: só a resposta.
   4. No dia seguinte, a primeira pergunta traz os avisos novos.
4. **Renovação:**
   1. Em **Proprietário → Lembretes de renovação**, confira a configuração (30, 15, 2, 1; 9h).
   2. Em homologação, para uma assinatura de teste com vencimento daqui a 2 dias: mande uma mensagem do número do titular (para abrir a janela) e clique em **Verificar e enviar agora** depois das 9h.
   3. Confira a mensagem e o histórico.
   4. Clique de novo: nada se repete.
5. **Pagamento:** confirme o pagamento (sandbox do Asaas ou baixa manual em Faturamento). O histórico mostra os níveis restantes como "cancelado (pago)".
6. **Autorização:** em Configurações → WhatsApp, desmarque "Receber lembretes de renovação da assinatura" no número do titular. O próximo nível fica "não enviado — o cliente desativou".
7. 🔧 Depois que a Meta aprovar o modelo de utilidade (seção 3.4), informe o nome na tela e repita o passo 4 **sem** mandar mensagem antes. Deve chegar o modelo.
8. Confira a auditoria (**Verificar**) e o checklist.

## 8. Teste ponta a ponta 1.1.14 → 1.1.15 (Apache + Percona 5.7, `dist/e2e-1.1.15.log`)

| Etapa | Resultado |
|---|---|
| 1.1.14: rotina de alertas | **20 alertas enviados por iniciativa do sistema** (o comportamento que a 1.1.15 proíbe). |
| Atualização pelo painel | "Pacote válido: 1.1.14 → 1.1.15". Migração aplicada. Auditoria anterior 667/667 idêntica. Chaves e configurações inalteradas. Agenda só com `wsf:renovacao`. |
| 1.1.15: `wsf:alertas`, `wsf:reminders`, `wsf:reports semanal` | **0 mensagens** pelo WhatsApp. 16 alertas "aguardando". As 19 falhas de relatório são só do **e-mail** (instância local sem servidor SMTP, igual às versões anteriores). |
| Proteção central (envio direto) | Texto espontâneo, "renovação" fora do serviço e modelo de alerta: **bloqueados**. |
| "ajuda" | Só a resposta. |
| "qual meu saldo…?" (primeira pergunta) | Resposta + "📌 Avisos do dia" (vence hoje, atrasadas, contas a pagar hoje, limite). |
| Segunda pergunta e lançamento | Só a resposta, sem repetir os avisos. |
| Renovação: rotina real às 8h11 | Nada verificado, antes das 9h do cliente. |
| Renovação: rotina das 10h | **1 lembrete enviado** ao titular, com o texto pedido, o valor e o link do Asaas. Histórico: "2 dia(s) · enviado". |
| Rotina das 11h | Nada (não repete). |
| Pagamento antecipado | Assinatura renovada até 04/01/2027. Eventos `pagamento_confirmado` e `lembretes_renovacao_cancelados`. Níveis 1, 15 e 30 "cancelado — renovação confirmada". A rotina do dia seguinte não envia. |
| Painel do proprietário | `/admin/renovacao` 200: configuração, 4 linhas de histórico (enviado e cancelado), item no menu, sem erros de JavaScript. Print: `renovacao-painel.png`. |
| Auditoria | Íntegra (683 registros). Registros anteriores idênticos. |
| Reversão → 1.1.14 → reaplicação | Revertido (tabela nova mantida, sem uso). Backup com restauração testada. Lançamentos, chaves e configurações inalterados. `.env` idêntico ao original. Reaplicado: auditoria íntegra (693). WhatsApp respondendo. |

Sobre o E2E:

- O WhatsApp da instância local é simulado (`WHATSAPP_MODE=mock`): o envio é registrado, mas não sai para a Meta.
- A cobrança também é simulada (`BILLING_MODE=mock`). O gateway simulado abre a fatura do próximo ciclo ao confirmar o pagamento, como sempre fez. No Asaas real, essa fatura é criada pelo próprio Asaas (assinatura recorrente), nunca pelo lembrete.

## 9. Atualização e reversão

- Atualização pelo painel com o ZIP. O backup é feito antes da troca.
- **Reverter** volta à 1.1.14 sem apagar dados. A tabela `whatsapp_contact_prefs` fica sem uso.
- Atenção: na 1.1.14, as rotinas `wsf:alertas` e `wsf:reminders` voltam a enviar sozinhas. Os avisos já entregues na 1.1.15 não são repetidos (mesma chave), mas os que estavam "aguardando" podem ser enviados.
- Para reaplicar, use o mesmo ZIP.

## 10. Pendências externas 🔧

- Aprovar na Meta o **modelo de utilidade** de renovação (seção 3.4) e informar o nome no painel. Sem ele, só recebem o lembrete os titulares com conversa aberta nas últimas 24 h.
- Asaas de produção: os lembretes consultam as cobranças da assinatura com a chave já configurada. Nada novo a configurar.
