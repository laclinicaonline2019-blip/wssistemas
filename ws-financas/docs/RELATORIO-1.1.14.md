# Relatório — 1.1.14: atualização corretiva da homologação real pelo WhatsApp · WS Finanças em Dia

- **Versões:** anterior **1.1.13** → nova **1.1.14**. Entregue para **homologação**; nada foi publicado em produção.
- **Escopo:** somente correções das falhas encontradas na homologação real. Nenhuma funcionalidade nova (sem áudio, sem aplicativo), e nenhuma alteração de planos, preços, credenciais, chaves, configurações ou integrações.
- **Migração:** **nenhuma**. O banco de dados não muda, nenhum lançamento antigo é alterado, e a reversão só troca o código.
- **Pacote:** `dist/ws-financas-1.1.14.zip`, com SHA-256 em `dist/ws-financas-1.1.14.zip.sha256`.
- **Registro do teste ponta a ponta:** `dist/e2e-1.1.14.log`.
- **Checklist de publicação:** [CHECKLIST-PUBLICACAO-COMERCIAL.md](CHECKLIST-PUBLICACAO-COMERCIAL.md).

---

## 1. Correções

### 1.1 Regime de caixa: conta antiga paga neste mês sumia do saldo (crítico)

**Cenário da homologação** (dezembro):

- receitas R$ 4.000; despesas pagas em dezembro R$ 2.415;
- energia **de outubro** R$ 250 (vencimento 15/10), paga em **02/12**: parcial de R$ 100 e quitação de R$ 150;
- condomínio R$ 500 a vencer em dezembro.

| | 1.1.13 (errado) | 1.1.14 |
|---|---|---|
| Despesas pagas em dezembro | R$ 2.415 | **R$ 2.665** (inclui R$ 250 de contas de meses anteriores pagas neste mês) |
| Saldo realizado | R$ 1.585 | **R$ 1.335** |
| Saldo previsto | R$ 1.085 | **R$ 835** |

**Causa.** O "pago no mês" era calculado pela **competência** (o mês a que a conta pertence). A energia de outubro, paga em dezembro, deixava de contar como atrasada (já estava paga) e também não contava como paga em dezembro (a competência é outubro). O dinheiro que saiu do caixa em dezembro desaparecia das duas contas.

**Correção.** As três datas ficam separadas e cada uma tem seu papel:

| Data | Para que serve | Exemplo |
|---|---|---|
| **Competência** | A que mês a conta pertence (relatórios por categoria, limites, "quanto gastei em outubro") | energia **de outubro** |
| **Vencimento** | Situação da conta (a vencer, vencida, atrasada) | 15/10/2026 |
| **Data efetiva do pagamento** | Quando o dinheiro saiu: **caixa** (pago no mês, saldo realizado, saldo previsto) | 02/12/2026 |

- Uma única regra (`Entry::scopePaidInMonth`) define o "pago no mês" e é usada por **todas** as interfaces: saldo e resumo do WhatsApp, "quanto ainda posso gastar", consultor, alertas, Resumo do painel e fluxo de caixa dos relatórios.
- Uma despesa paga conta no mês da **data efetiva** quando o pagamento está registrado no histórico de pagamentos (pagamento total, parcial, com juros/multa ou com desconto, pelo WhatsApp ou pelo painel).
- **O histórico não muda:** lançamentos pagos antes da 1.1.14 (sem registro de pagamento) continuam contando no mês da competência, exatamente como antes. Nenhum dado é reescrito.
- Pagamento parcial continua sendo dividido em uma parte paga + o saldo em aberto, que somam o valor devido. Nada é contado duas vezes.
- Juros/multa entram no valor pago; desconto reduz o valor pago. Os valores originais ficam no histórico de pagamentos.
- O saldo do WhatsApp mostra a origem: "Despesas pagas: R$ 2.665,00 (inclui R$ 250,00 de contas de meses anteriores pagas neste mês)".
- O Resumo do painel mostra a linha "Pago em dezembro — inclui R$ X de contas de outros meses quitadas neste mês".
- Contas a **receber** (receitas) já eram registradas na data do recebimento: sem mudança.

**Fórmulas (iguais em todas as telas):**

- **Saldo realizado** = recebido no mês − pago no mês (caixa).
- **Saldo previsto** = recebido + a receber no mês − pago no mês (caixa) − contas do mês em aberto − contas atrasadas de meses anteriores ainda em aberto.

### 1.2 Consultas gerando despesas (crítico)

**Defeito.** "Quanto gastei em outubro de 2026?" criou a despesa "Quanto outubro" de **R$ 2.026,00**.

**Causa.** O ano "2026" era lido como valor. Por isso a mensagem deixava de ser uma "pergunta sem valor" e caía no caminho de lançamento.

**Correção (regra geral, não só para essa frase):**

1. **Anos, datas, horários e números de documento não são valores.** Antes de procurar um valor, são ignorados:
   - datas (15/10/2026, 10/2026, out/2026);
   - anos depois de mês ou de "em/de/no ano/desde/até" ("outubro de 2026", "em 2025");
   - horários (14h, 14:30, "às 9 da manhã");
   - percentuais;
   - "dia 15";
   - nº/número/#;
   - boleto/nota/pedido/protocolo/fatura/contrato/código/matrícula com 5 dígitos ou mais;
   - números com 9 dígitos ou mais.

   Um número seguido de "reais", "R$", "conto" ou "mil" continua sendo valor.
2. **Perguntas reconhecem o período:**
   - "outubro de 2026", "out/2026", "10/2026" = o mês;
   - "15/10/2026" = o dia;
   - "em 2025" = o ano;
   - "entre 01/10/2026 e 31/10/2026".
3. **Mensagem com forma de pergunta nunca lança sem o SIM do cliente.** Vale para mensagens que terminam em "?" ou começam com quanto, qual, quais, quando, onde, como etc. Se a pergunta tiver um valor de verdade ("quanto foi o mercado 50"), o assistente responde: "❓ Sua mensagem parece uma pergunta, então não registrei nada. Você quer registrar uma despesa de R$ 50,00 — Mercado?". Só lança com o SIM.
4. **A IA não contorna a proteção.** Se as regras identificam uma consulta (saldo, gastos, receitas, contas, limites, metas, relatórios…), a IA não consegue transformá-la em lançamento, mesmo respondendo "despesa de 2026" (testado com a IA simulada errando de propósito).
5. "qual meu saldo na Casa 1114?" e "qual meu saldo da empresa Obra 15?": o número do nome não é valor. É uma consulta de saldo.
6. Lançamentos curtos continuam funcionando, entre eles:
   - "mercado 50", "uber 30", "almoço 35 ontem", "aluguel de 2000";
   - "paguei 2026 de aluguel", "recebi 2026 de freela";
   - "gastei 45 no posto às 14h", "farmácia 32,90 dia 01/12";
   - "paguei 80 do boleto 123456789", "conta de luz 180 vence 15/12/2026".

### 1.3 Duplicidade indevida de conta em aberto

**Defeito.** "Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026." avisou "Parece repetido", mas não existia conta de internet em aberto.

**Causa.** A verificação comparava só **valor e vencimento**. Qualquer conta em aberto de R$ 180 vencendo no dia 15 (energia, por exemplo) contava como "a mesma". Lançamentos **pagos** com a mesma descrição nas últimas 24 h também entravam.

**Correção.** O contexto é considerado: entidade, tipo, descrição (natureza), valor, vencimento/competência e situação.

| Verificação | Considera repetido quando… |
|---|---|
| **Reenvio** (mesma mensagem mandada de novo) | Mesma entidade, tipo, valor, data, situação (paga × em aberto) e descrição, nos últimos 10 minutos |
| **Conta em aberto** | Existe conta **em aberto** (não paga, não excluída, não recusada) com o mesmo valor, o mesmo vencimento ou competência, e a **mesma natureza**: mesma descrição ou uma palavra significativa em comum ("energia" ≠ "internet"; "conta", "boleto" e meses não contam) |
| **Gasto/recebimento já pago** | Mesma descrição, valor e data, registrado nas últimas 24 h |

- Lançamentos excluídos e recusados nunca contam.
- O aviso agora diz **qual** lançamento já existe: "⚠️ Parece repetido: já existe a conta em aberto Internet — R$ 180,00 (vence 15/12/2026)".
- A mesma conta com outro vencimento (por exemplo, a internet de janeiro) passa direto.
- A proteção contra reenvio continua.

**Também corrigido (encontrado nos testes).** "paguei os 150 restantes da energia de outubro" criava uma despesa nova "Restantes energia outubro" em vez de quitar a conta em aberto. Agora quita a conta. Palavras como restante, resto, saldo e "que faltava" não atrapalham a busca da conta.

### 1.4 Orçamento específico do mês × orçamento recorrente

**Defeito.**

- Com um limite de lazer **só de dezembro** (R$ 800), "Quero alterar meu limite **mensal** de lazer para 900 reais" confirmou a alteração do limite de todo mês, mas continuou mostrando R$ 800: o limite de dezembro prevalece.
- "Quero alterar meu limite de lazer **somente para dezembro** para 900 reais" foi entendido como alteração de todo mês.

**Correção.**

1. **O escopo é identificado:**
   - "somente/só/apenas este mês", "somente (para/em) dezembro", "este mês", "neste mês" = **só um mês** (o mês citado; se já passou, o do ano seguinte);
   - "todo mês", "todos os meses", "mensal", "mensalmente", "por mês", "a partir de agora", "daqui pra frente", "sempre" = **todo mês**;
   - sem indicação = não informado.
2. **Quando já existe um limite específico para o mês atual**, e o pedido não é "só este mês", o assistente **explica e pergunta** em vez de confirmar outra coisa:
   ```
   🎯 Em dezembro de 2026 vale um limite específico de Lazer de R$ 800,00 (e o de todo mês é R$ 500,00).
   O que você quer alterar para R$ 900,00?
   1 - Só dezembro de 2026 (o de todo mês continua R$ 500,00)
   2 - Todo mês, já valendo em dezembro de 2026 (o limite específico de dezembro de 2026 deixa de valer)
   3 - Todo mês a partir de janeiro de 2027 (dezembro de 2026 continua com R$ 800,00)
   ```
   - NÃO cancela sem alterar nada.
   - Uma resposta que não é 1, 2 ou 3 repete a pergunta.
3. **"Só um mês"** confirma exatamente isso: "Alterar o limite de Lazer **somente em dezembro de 2026**: de R$ 800,00 para R$ 900,00". O limite de todo mês não muda.
4. **Depois de salvar, mostra o limite efetivamente aplicado**:
   - "Limite aplicado em dezembro de 2026: R$ 900,00 (só este mês)";
   - ou "… R$ 800,00 (só este mês). O novo valor de todo mês (R$ 900,00) vale a partir de janeiro de 2027".
5. Retirar um limite, avisos e auditoria (`meta.salvar`) continuam como antes.

### 1.5 Alerta imediato e controle dos avisos

Ao alterar o limite de lazer de dezembro para R$ 900 com R$ 850 gastos:

```
✅ Limite salvo. Limite aplicado em dezembro de 2026: R$ 900,00 (só este mês).

⚠️ Atenção: Limite de Lazer está perto do fim em dezembro de 2026.
Limite: R$ 900,00
Gastos: R$ 850,00
Disponível: R$ 50,00
Percentual utilizado: 94,44%
```

**Alerta ao salvar o limite**

- O alerta aparece **sempre** que o limite salvo já está num nível de aviso, mesmo que o nível já tenha sido avisado com o limite antigo. Antes, o aviso podia não aparecer.
- O percentual tem duas casas (94,44%; 87,5%; 85%), no alerta e em "meus limites".

**Controle dos avisos (sem avisos indevidos ou repetidos)**

- **Ao alterar um limite, excluir, desfazer ou corrigir uma despesa**, os níveis que **deixaram** de ser atingidos são liberados. Por exemplo, ao subir o limite de 800 para 900 com 850 gastos, "100%" e "acima" saem e "80%" fica.
- Um **novo cruzamento real** volta a avisar uma vez. Os níveis ainda atingidos **não** se repetem.
- A liberação nunca impede a operação financeira: se falhar, só fica registrada no log.
- Painel (Planejamento): mesmo comportamento, com o aviso na mensagem verde.

## 2. Arquivos alterados

| Arquivo | Alteração |
|---|---|
| `app/Models/Entry.php` | `scopePaidInMonth()` (pago no mês pelo regime de caixa) e `cashMonth()` |
| `app/Services/Planning/Planner.php` | `position()` pelo caixa (+ `paid_prev`); `immediateAlert()` com limite/gastos/disponível/percentual; `resyncAlerts()`; `pct2()` (duas casas) |
| `app/Services/Assistant/Assistant.php` | Saldo e resumo pelo `Planner::position`; proteção de pergunta (`query_launch`); IA não converte consulta em lançamento; `duplicateOf()` com contexto; busca de conta ignora "restantes" |
| `app/Services/Assistant/MessageInterpreter.php` | `maskNonMoney()` (anos, datas, horários, documentos); `query_like`; períodos com ano/data; saldo/empresa com número no nome |
| `app/Services/Assistant/PlanningRules.php` | `monthOnly()` com três estados (só um mês / todo mês / não informado) e `budgetMonth()` |
| `app/Services/Assistant/PlanningAssistant.php` | Escopo do limite: pergunta 1/2/3 (`budget_scope`), confirmação exata, limite aplicado; "posso gastar" com contas antigas pagas |
| `app/Services/FinanceService.php` | Pagamento marcado no painel entra no histórico de pagamentos; Resumo inclui contas de outros meses pagas no mês (`caixa`); liberação de avisos após editar/excluir |
| `app/Services/ReportService.php` | Fluxo de caixa: "pago" pelo regime de caixa |
| `public/assets/js/app.js` | Resumo do painel pelo caixa ("Pago em {mês} — inclui X de outros meses") |
| `tests/Feature/CorrecoesHomologacao1114Test.php` | 13 testes novos (abaixo) |
| `tests/Feature/ConsultorFinanceiroTest.php` | O teste antigo "aumente meu limite" com limite só deste mês agora segue a pergunta 1/2/3: era exatamente o defeito |
| `VERSION` | 1.1.14 |

Banco de dados (estrutura), auditoria, WhatsApp (envio/webhook), Asaas, backups, atualizador, planos e preços: **sem alteração**.

## 3. Testes

### 3.1 Testes automatizados — 4 bancos

| Banco | Testes | Passaram | Pulados | Verificações |
|---|---|---|---|---|
| SQLite | 227 | 223 | 4 | 4.538 |
| MariaDB 10.11 | 227 | 226 | 1 | 4.550 |
| MySQL 8.0.46 | 227 | 226 | 1 | 4.550 |
| **Percona 5.7.44** (mesmo motor do HostGator) | 227 | 226 | 1 | 4.550 |

Nenhuma falha. Os testes das versões anteriores continuam passando. Uma única verificação antiga foi ajustada: "Aumente meu limite de lazer para 400 reais" com um limite só deste mês. A 1.1.13 alterava o limite de todo mês sem avisar que o de dezembro continuava valendo, que é o defeito 1.4. Agora o teste responde "2" e confere o limite aplicado.

Os testes pulados dependem de recursos que o banco em questão não tem (por exemplo, triggers de proteção no SQLite). Cada um deles roda nos demais bancos.

**Novos testes 1.1.14** (`CorrecoesHomologacao1114Test`, fluxo real: webhook assinado → regras → IA simulada → assistente, conferindo o banco):

1. **Regime de caixa, cenário exato da homologação**, por conversa ("paguei 100 da energia de outubro" → 1 → "paguei os 150 restantes da energia de outubro"):
   - no banco: outubro continua com competência e vencimento de outubro, pago em 02/12, total R$ 250, histórico de pagamentos R$ 250;
   - números: pagas R$ 2.665, realizado R$ 1.335, previsto R$ 835, iguais no saldo, no resumo, em "posso gastar", no painel e no `Planner`;
   - auditoria íntegra.
2. **Histórico preservado:** lançamento pago antes da 1.1.14, sem registro de pagamento, continua na competência.
3. **Juros, desconto e receita futura** pelo caixa, sem criar lançamentos.
4. **14 perguntas com anos, datas, horários e documentos** pelo WhatsApp: nenhuma cria lançamento (contagem no banco a cada mensagem) e os totais conferem.
5. **IA simulada errando de propósito** ("despesa de 2026"): a pergunta não vira despesa. Uma pergunta com valor só lança depois do SIM; com NÃO, nada é lançado.
6. **9 lançamentos curtos** continuam funcionando, com o valor certo no banco.
7. **29 perguntas e 17 lançamentos** no interpretador (combinações de anos, datas, horários, documentos, nomes com números, "mil", "1.500", "32,90").
8. **Duplicidade com contexto:**
   - energia em aberto de mesmo valor e vencimento, internet paga e internet excluída não bloqueiam a internet nova;
   - a mesma internet de novo avisa e diz qual já existe;
   - reenvio de "mercado 50" protegido;
   - outro vencimento passa direto.
9. **Escopo do limite e alerta, sequência da homologação:**
   - específico 800 com 850 gastos;
   - "mensal 900" → pergunta 1/2/3 → NÃO (nada muda);
   - "somente para dezembro 900" → específico 900 com Limite/Gastos/Disponível R$ 50/94,44%;
   - registro de avisos só com "80";
   - "meus limites" 94,44%;
   - 880 sem aviso; 900 "atingida" uma vez; 910 "estourada" uma vez;
   - desfazer e excluir liberam só o nível que deixou de valer;
   - novo cruzamento avisa de novo.
10. **Opções 1, 2 e 3** com limite específico + recorrente, resposta inválida, "mensal" sem específico, "apenas em janeiro" (cria o de janeiro de 2027). Nenhum lançamento é criado ou apagado.
11. **10 frases de escopo** ("somente para dezembro", "só este mês", "este mês", "apenas em janeiro", "mensal", "todo mês", "mensalmente", "a partir de agora", sem indicação).
12. **Painel:** limite salvo com 94,44%; registro de avisos liberado ao aumentar o limite e ao corrigir o gasto.
13. **Regressão em sequência:**
    - receita, despesa, conta a pagar, conta atrasada, dívidas, receitas do mês, continuidade;
    - pagamento da conta antiga: pagas R$ 300, saldo R$ 3.700, previsto R$ 3.610;
    - desfazer o pagamento: saldo R$ 3.950;
    - auditoria íntegra.

### 3.2 Teste ponta a ponta (Apache + Percona 5.7, atualizador do painel)

Instância Apache + Percona 5.7 com os dados acumulados das homologações anteriores. A data do servidor era 02/12/2026, a mesma da homologação. A instância foi atualizada pelo atualizador do painel. Registro completo em `dist/e2e-1.1.14.log`.

Duas entidades novas, com o cenário da homologação:

- salário de R$ 4.000;
- R$ 2.415 pagos em dezembro;
- energia de outubro de R$ 250 em aberto;
- condomínio de R$ 500 a vencer.

A primeira mostra os defeitos na 1.1.13; a segunda, a 1.1.14.

| Etapa | Resultado |
|---|---|
| 1. Defeitos reproduzidos na **1.1.13** | "Quanto gastei em outubro de 2026?" → **despesa "Quanto outubro" de R$ 2.026,00** (107 → 108 lançamentos); internet de 180 → "Parece repetido" sem conta de internet; "limite **mensal** 900" com limite só de dezembro → confirmou e salvou, mas continuou valendo **R$ 800** |
| 2. Atualização pelo painel | "Pacote válido: 1.1.13 → 1.1.14" · "Nothing to migrate" · auditoria anterior **605 de 605 idênticos** · chaves e configurações **inalteradas** |
| 4. Regime de caixa (cenário exato) | "paguei 100 da energia de outubro" → 1 (parcial) → "paguei os 150 restantes da energia de outubro" → "Marquei como paga". **Banco:** 2 linhas de outubro, total R$ 250, vencimento 15/10, pagas em 02/12; pagas em dezembro **R$ 2.665**. **WhatsApp:** saldo "Despesas pagas R$ 2.665,00 (inclui R$ 250,00 de contas de meses anteriores) · Saldo **R$ 1.335,00** · Sobra prevista **R$ 835,00**"; resumo e "Qto ainda posso gastar?" com os **mesmos números** (disponível R$ 835,00) |
| 5. Consultas | 7 perguntas (outubro de 2026, out/2026, 2025, 15/10/2026, às 14h, boleto 123456789, "quanto foi o mercado 50" → pergunta → NÃO): **133 → 133** lançamentos. "mercado 50" e "uber 30" continuam lançando (133 → 135). Nenhuma chamada à IA |
| 6. Duplicidade | Energia R$ 180 vencendo 15/12 em aberto → internet R$ 180 15/12 **registrada sem aviso** (136 → 137); a mesma internet de novo → "Parece repetido: já existe a conta em aberto Internet — R$ 180,00 (vence 15/12/2026)" → NÃO (137 → 137). A IA (simulada) foi chamada e não alterou o resultado |
| 7. Limites e alerta | Específico de dezembro 800 com 850 gastos → ultrapassado (106,25%); "limite **mensal** 900" → explica e pergunta 1/2/3 → NÃO → continua só "M2026-12 800"; "**somente para dezembro** 900" → confirma "de R$ 800,00 para R$ 900,00" → "Limite aplicado em dezembro de 2026: R$ 900,00 (só este mês)" + **Limite R$ 900,00 · Gastos R$ 850,00 · Disponível R$ 50,00 · 94,44%**; avisos registrados: só **80**; "meus limites" 94,44%; cinema 30 sem aviso; cinema 20 → "atingida (100%)" uma vez; registro final **80, 100** |
| 8. Regressão | linguagem informal; reenvio de "mercado 50" em 1 minuto → "Parece repetido" (proteção mantida); correção sem lançamento novo; conta a pagar de gás; continuidade; meta e "guardei 300" sem lançamento (142 / 142) |
| 9. Auditoria | íntegra (645 registros); anteriores idênticos; chaves inalteradas |
| 10. Reversão e reaplicação | 1.1.14 → **1.1.13** ("Restauração testada: OK", lançamentos inalterados) → **1.1.14** de novo (auditoria íntegra, 655 registros; chaves e lançamentos inalterados; saldo da entidade correto: pagas R$ 3.275 = 2.665 + os gastos lançados no teste) |
| `.env` | Alterado **só durante o teste** (ambiente de homologação e endereço do simulador da IA) e restaurado ao original no fim (conferido com `diff`) |

**Pacote final.** O ZIP entregue foi gerado de novo depois do E2E só para incluir esta documentação. O código é idêntico ao do ZIP testado: diferem apenas `docs/`, `README.md` e os manifestos de checksum, conferido arquivo por arquivo. Esse ZIP final também foi aplicado na instância (reverter para 1.1.13 → atualizar), como mostra o fim de `dist/e2e-1.1.14.log`.

**Observação.** A primeira execução do E2E foi interrompida na etapa 8 por um erro no script de teste: o script foi editado enquanto rodava. Antes disso, o limite real de 30 mensagens por número já tinha bloqueado mensagens, como esperado. A instância foi revertida para a 1.1.13 pelo painel e o E2E completo foi refeito do início. O registro entregue é o da execução completa.

### 3.3 O que foi real e o que foi simulado

| Item | Como foi testado |
|---|---|
| Banco MySQL/Percona 5.7 (o mesmo do HostGator), MariaDB, MySQL 8 e SQLite | **Real** (servidores locais) |
| Atualização e reversão pelo painel, backup e restauração verificada | **Real** (instância Apache local, mesmo ZIP da entrega) |
| Registros no banco (lançamentos, pagamentos, limites, avisos, auditoria) | **Real**: conferidos por consulta SQL no E2E e pelos testes |
| Webhook do WhatsApp com assinatura HMAC | **Real** no formato da Meta, enviado localmente. A **entrega no celular** é simulada: não há acesso à Meta neste ambiente |
| IA (Groq) | **Simulada** na camada HTTP (mesmo formato da API), inclusive errando de propósito. A chave salva não foi usada nem alterada |
| Asaas, e-mail SMTP | **Simulados** nos testes automatizados (sem alteração nesta versão) |
| Cron (`schedule:run`, `wsf:alertas`) | Testes automatizados; sem alteração nesta versão. O agendamento do HostGator deve ser conferido lá |
| Limite de 30 mensagens por número a cada 5 minutos | **Real**. No E2E, o cache foi limpo entre etapas para mandar mais de 30 mensagens seguidas; na primeira execução, sem limpar, o limite bloqueou as mensagens, como esperado |

## 4. Auditoria comercial (revisão)

| Área | Situação | Evidência |
|---|---|---|
| Consistência dos cálculos entre interfaces | ✅ | Uma única regra de caixa para WhatsApp (saldo, resumo, posso gastar, consultor, alertas), painel e relatórios; teste compara as interfaces |
| Integridade financeira | ✅ | Sem duplicar valores; parcial + quitação = valor devido; histórico intocado; auditoria íntegra |
| Proteção contra lançamentos indevidos | ✅ | Perguntas nunca lançam sem SIM; IA não contorna; duplicidade com contexto; reenvio protegido |
| Isolamento entre clientes, permissões | ✅ | `TenancyAndPermissionsTest`, `WhatsAppIntegrationTest` (sem alteração, passando nos 4 bancos) |
| Segurança (webhook, número validado, limite por número, login, 2FA) | ✅ | Testes existentes passando; nenhum mecanismo alterado |
| Auditoria | ✅ | Mecanismo não alterado; cadeia íntegra nos testes e no E2E; registros anteriores idênticos |
| Backups, atualização e reversão | ✅ | E2E 1.1.13 → 1.1.14 → 1.1.13 → 1.1.14 com "Restauração testada: OK" |
| HostGator | ✅ | Percona 5.7, sem terminal, atualizador ZIP; nenhuma migração |
| Integrações externas | ✅ código / 🔧 contas reais | WhatsApp (modelos da Meta), Groq (chave real), Asaas (produção), e-mail: pendências do checklist, sem alteração nesta versão |

## 5. Atualização (HostGator, sem terminal)

1. **Proprietário → Backups → Criar backup** (e baixe uma cópia).
2. Confira o SHA-256 do ZIP com o arquivo `.sha256`.
3. **Proprietário → Atualizações:** envie `ws-financas-1.1.14.zip` → **Analisar** ("Pacote válido: 1.1.13 → 1.1.14") → **Atualizar**.
   - O sistema faz o backup, troca os arquivos e confere o funcionamento. Não há migração ("Nothing to migrate").
   - A versão mínima de origem é a 1.1.1. Uma instalação em versão anterior à 1.1.13 também pode ir direto para a 1.1.14.
4. **Proprietário → Auditoria → Verificar:** "íntegra".

Nenhuma variável do `.env` muda.

## 6. Reversão

**Atualizações → Reverter**, modo **código, dados mantidos**: volta para a 1.1.13. Como não há migração, nenhum dado é tocado. Lançamentos, pagamentos, limites e avisos criados na 1.1.14 continuam válidos na 1.1.13 (lá o saldo volta a ser calculado pela competência).

Para voltar à 1.1.14, atualize de novo com o mesmo ZIP. Os dois caminhos foram executados no E2E.

## 7. Roteiro final de homologação (WhatsApp real)

Use um número validado de um cliente PF com **uma única entidade** (assim o saldo é dessa entidade). Confira cada resultado no painel (Resumo, Lançamentos e Planejamento).

**A. Regime de caixa (cenário da homologação)**

1. Deixe o mês com:
   - receitas de R$ 4.000;
   - despesas pagas em dezembro de R$ 2.415;
   - a energia **de outubro** de R$ 250 em aberto (venc. 15/10);
   - o condomínio de R$ 500 a vencer em dezembro.
2. "paguei 100 da energia de outubro" → **1** (parcial).
3. "paguei 150 da energia de outubro" (ou "paguei os 150 restantes da energia de outubro"):
   - esperado: "Marquei como paga".
4. "qual meu saldo?":
   - Despesas pagas **R$ 2.665,00** (inclui R$ 250,00 de contas de meses anteriores);
   - Saldo **R$ 1.335,00**;
   - Sobra prevista **R$ 835,00**.
5. Confira os mesmos números em "resumo do mês", "Qto ainda posso gastar?" e no **Resumo do painel** (linha "Pago em dezembro…").
6. No painel (Lançamentos), a energia continua **de outubro** (vencimento 15/10), paga em 02/12.

**B. Consultas**

7. Nenhuma das mensagens abaixo pode registrar nada (confira a quantidade de lançamentos antes e depois):
   - "Quanto gastei em outubro de 2026?", "quanto gastei em out/2026?", "quanto gastei em 2025?";
   - "Quanto gastei no dia 15/10/2026?", "quanto gastei às 14h?";
   - "quanto paguei do boleto 123456789?", "qual meu saldo da empresa X 15?".
8. "quanto foi o mercado 50" → pergunta se quer registrar → **NÃO** → nada lançado.
9. "mercado 50" e "uber 30" → lançam normalmente.

**C. Duplicidade**

10. Com uma conta de **energia** de R$ 180 vencendo 15/12 em aberto: "Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026."
    - Esperado: registrada **sem** aviso de repetida, e aparece em "oq tô devendo?".
11. A mesma mensagem de novo → "Parece repetido: já existe a conta em aberto Internet — R$ 180,00 (vence 15/12/2026)" → **NÃO**.

**D. Limites**

12. Com R$ 850 de lazer no mês: "Quero um limite de lazer de 800 reais somente este mês" → SIM → aviso de ultrapassado.
13. "Quero alterar meu limite mensal de lazer para 900 reais":
    - esperado: explica que dezembro tem limite específico e pergunta 1/2/3;
    - responda **NÃO**: nada muda.
14. "Quero alterar meu limite de lazer somente para dezembro para 900 reais":
    - confirma "somente em dezembro de 2026: de R$ 800,00 para R$ 900,00" → SIM;
    - esperado: Limite **R$ 900,00**, Gastos **R$ 850,00**, Disponível **R$ 50,00**, Percentual **94,44%**, com o alerta.
15. "meus limites" → 94,44%.
    - Um gasto de lazer de R$ 30 não repete o aviso.
    - Mais R$ 20 (chega a 900) avisa "atingida" uma vez.
16. Experimente as opções 1, 2 e 3 em outra categoria que tenha limite de todo mês e limite só deste mês.

**E. Regressão**

17. Conferir:
    - contas atrasadas e futuras ("oq tô devendo?"), parcial, quitação de dívida antiga, juros e desconto;
    - "qto entrou esse mês?" → "E qto sobrou agora?";
    - linguagem informal ("gastei 50 conto no mercado"), "corrigir para 30", desfazer;
    - meta e "guardei 300" (não cria lançamento).

**F. Conferências finais**

18. **Proprietário → Auditoria → Verificar.**
19. **Inteligência Artificial → Consumo:** as consultas e os lançamentos claros não usam IA.
