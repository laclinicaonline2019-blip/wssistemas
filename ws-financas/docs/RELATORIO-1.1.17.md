# Relatório — 1.1.17: preço do plano por modalidade no cadastro · WS Finanças em Dia

- **Versões:** anterior **1.1.16** → nova **1.1.17**. Entregue para **homologação**. Nada foi publicado em produção.
- **Problema relatado:** na página pública de cadastro, ao trocar a cobrança de **mensal** para **anual**, o campo **Plano** continuava mostrando o preço mensal.
- **Sem migração.** Banco de dados, planos, preços, chaves, `.env`, configurações, integração com o Asaas (mesma API, mesmos campos), WhatsApp, auditoria e backups **não foram alterados**.
- **Pacote:** `dist/ws-financas-1.1.17.zip`, com SHA-256 em `dist/ws-financas-1.1.17.zip.sha256`. Aceita origem a partir da 1.1.1.
- **Registro do teste na homologação:** `dist/e2e-1.1.17.log`. **Prints:** `dist/prints-1.1.17/`.

---

## 1. Causa

A tela de cadastro montava a lista de planos **uma única vez**, sempre com `price_monthly_cents` (preço mensal), e não havia nada que reagisse à troca do campo **Cobrança**.

O valor **gravado e cobrado** já estava certo: no envio do formulário, o servidor calcula o preço pela modalidade e pela opção com/sem IA (`Plan::priceFor`). O erro era de exibição: o cliente via um preço diferente do que seria cobrado.

## 2. Correção

| Item pedido | Como ficou |
|---|---|
| Mensal mostra o preço mensal do painel | Cada opção do campo Plano traz os dois preços lidos do banco (`data-mensal` e `data-anual`), gerados por `Plan::priceLabel()`, que usa o mesmo `priceFor` da cobrança. |
| Anual mostra o preço anual do painel | Ao escolher "Anual", o texto de todas as opções passa para o preço anual, por exemplo "Profissional — sem IA — R$ 699,00/ano". |
| Sem recarregar a página | Script em `public/assets/js/ui.js`, arquivo externo exigido pela política de segurança (CSP), que troca os textos ao mudar a Cobrança ou o Plano. Abaixo dos campos aparece **"Valor da cobrança: R$ … /mês ou /ano (após o teste grátis)"**, que acompanha a escolha. |
| Sem preços fixos no código | Nenhum valor está escrito na tela nem no script; tudo vem das tabelas `plans` e `plan_ai_prices`. O teste usa preços diferentes dos padrões (R$ 73,45 / R$ 731,11 / R$ 101,23 / R$ 1.017,77) para provar isso. |
| Planos com e sem IA | As opções "sem IA" e "com inteligência artificial" mudam juntas. Os planos gratuitos aparecem como "grátis" nas duas modalidades. |
| Ao voltar com erro no formulário | Se o cadastro voltar com erro, por exemplo e-mail já usado, a tela já reabre com a modalidade escolhida e os preços dela, mesmo sem o script. |

### Validação do valor enviado ao Asaas

Foi criada a trava `BillingService::assertChargeMatches()`, executada **imediatamente antes** de criar ou alterar a assinatura no Asaas.

**O que ela confere:**
- a modalidade gravada é a escolhida;
- o valor é exatamente o preço do painel para aquela modalidade (mensal ou anual) e opção (com ou sem IA);
- o plano é o escolhido.

**Se houver divergência:**
- **nada é enviado** ao Asaas;
- o cliente vê "O valor da assinatura não corresponde à modalidade escolhida. Nada foi enviado ao Asaas — tente novamente.";
- o evento fica na auditoria como `assinatura.valor_divergente`.

O formato do envio ao Asaas não mudou: `value` em reais e `cycle` `MONTHLY` ou `YEARLY`.

## 3. Testes executados

**Testes automáticos:** `tests/Feature/CadastroPrecoModalidade1117Test.php`, 6 testes e 45 conferências.
1. A página traz os preços mensal e anual do banco para todos os planos ativos, com e sem IA. Por padrão mostra os mensais, e nenhum preço padrão aparece fixo.
2. Quando o formulário volta com "Anual" escolhido, a página já mostra os preços anuais e o "Valor da cobrança" anual com IA.
3. O script da página troca entre os preços mensal e anual, e a página não tem nenhum script embutido.
4. O cadastro grava o preço certo nos 4 casos: mensal sem IA, anual sem IA, mensal com IA e anual com IA.
5. O envio ao Asaas, simulado por HTTP, está certo nos três casos:
   - na assinatura anual com IA, envia `YEARLY` e 1017,77;
   - na troca para mensal sem IA, envia `MONTHLY` e 73,45;
   - na troca para anual sem IA, envia `YEARLY` e 731,11.
6. A trava bloqueia o valor mensal com modalidade anual, que é o defeito relatado, e o preço sem IA quando a opção é com IA. Os valores corretos passam.

**Suíte completa nos 4 bancos:**

| Banco | Resultado |
|---|---|
| SQLite | 256 testes, 252 aprovados, 4 ignorados (só valem em MySQL) |
| MariaDB 10.11 | 255 aprovados, 1 ignorado |
| MySQL 8.0 | 255 aprovados, 1 ignorado |
| Percona 5.7, o mesmo da HostGator | 255 aprovados, 1 ignorado |

**No navegador (Chromium) com a prévia local:** a troca mensal → anual → mensal mudou os preços de todas as opções e o "Valor da cobrança", inclusive com a opção "com IA", sem erros no console. Prints: `cadastro-mensal.png` e `cadastro-anual.png`.

**Homologação local:** cópia da instância de homologação, em Percona 5.7, atualizada pelo painel de 1.1.16 para 1.1.17 com o ZIP entregue. Registro completo em `dist/e2e-1.1.17.log`.
- A análise mostrou "Pacote válido: 1.1.16 → 1.1.17".
- Integridade conferida: 12.657 arquivos. "Nothing to migrate".
- **Inalterados:**
  - a estrutura do banco;
  - os lançamentos (153);
  - as chaves, as configurações, os planos e os preços;
  - o `.env`, idêntico byte a byte.
- Auditoria **íntegra**: só ganhou registros, nenhum foi alterado.
- A página `/cadastro` foi comparada com os preços do banco da homologação: **18 de 18 conferências OK** (6 opções nas etapas mensal, anual e mensal). Também foi conferido o "Valor da cobrança" de cada opção.
- Reversão para a 1.1.16 e reaplicação da 1.1.17 sem alterar dados, com a página conferida de novo.

## 4. Arquivos alterados

| Arquivo | Mudança |
|---|---|
| `resources/views/auth/signup.blade.php` | Opções com os preços mensal e anual do banco; modalidade escolhida preservada; linha "Valor da cobrança". |
| `public/assets/js/ui.js` | Troca dos preços ao mudar Cobrança ou Plano (sem script embutido). |
| `app/Models/Plan.php` | `priceLabel()`, que gera o texto do preço a partir de `priceFor`, a mesma regra da cobrança. |
| `app/Services/Billing/BillingService.php` | Trava `assertChargeMatches()` antes de criar ou alterar a assinatura no Asaas. |
| `tests/Feature/CadastroPrecoModalidade1117Test.php` | Testes novos. |
| `VERSION`, documentação | 1.1.17. |

## 5. Roteiro de homologação

1. Faça um backup em **Proprietário → Backups**. Depois atualize pelo painel com `ws-financas-1.1.17.zip`: deve aparecer "Pacote válido: 1.1.16 → 1.1.17". Não há migração.
2. Abra a página de cadastro, `/cadastro`, numa janela anônima e confira:
   - com "Mensal", cada plano mostra o preço mensal de **Proprietário → Planos e preços**;
   - troque para "Anual": todos passam para o preço anual (".../ano"), sem recarregar;
   - escolha a opção "com inteligência artificial" e troque Mensal ↔ Anual: o preço com IA acompanha a troca;
   - a linha "Valor da cobrança" mostra o valor do plano e da modalidade escolhidos.
3. Opcional, com o Asaas **sandbox** da homologação: crie uma conta de teste com plano **anual**. Em **Assinatura**, confirme a assinatura e confira no painel do Asaas sandbox que a assinatura nova tem ciclo **Anual** e o valor anual do painel. Se preferir não criar uma conta de teste, os testes automáticos cobrem esse envio.
4. Se precisar voltar, use **Atualizações → Reverter**: volta à 1.1.16 sem apagar nada.

## 6. Observações

- A tela **Assinatura** do cliente já mostrava os dois preços (mensal e anual) e não foi alterada.
- O preço anual exibido e cobrado é exatamente o cadastrado no painel. Se um preço anual ficar em R$ 0,00 no painel, aquele plano aparece e é tratado como **grátis** no anual, como já era. Vale conferir os preços anuais antes de liberar a venda.
- Nenhuma assinatura existente é alterada pela atualização. A trava só age em novas criações ou alterações de assinatura no Asaas.
