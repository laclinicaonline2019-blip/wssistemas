# Relatório — 1.1.13: atualização corretiva para publicação comercial · WS Finanças em Dia

- **Versões:** anterior **1.1.12** → nova **1.1.13**. Entregue para **homologação**; nada foi publicado em produção.
- **Escopo:** somente correções. Nenhuma funcionalidade nova, e nenhuma alteração de planos, preços, credenciais, chaves ou integrações.
- **Migração:** **nenhuma**. O banco de dados não muda, e a reversão só troca o código.
- **Pacote:** `dist/ws-financas-1.1.13.zip`, com SHA-256 em `dist/ws-financas-1.1.13.zip.sha256`.
- **Registro do teste ponta a ponta:** `dist/e2e-1.1.13.log`.
- **Checklist de publicação:** [CHECKLIST-PUBLICACAO-COMERCIAL.md](CHECKLIST-PUBLICACAO-COMERCIAL.md).

---

## 1. Correções

### 1.1 Contas a pagar registradas como despesas pagas (crítico)

| Mensagem da homologação | 1.1.12 (reproduzido no E2E) | 1.1.13 |
|---|---|---|
| "Minha conta de energia de outubro foi de 250 reais, venceu dia 15 de outubro e ainda não paguei." | **Despesa paga**, data 15/11/2026, descrição "Energia outubro venceu outubro ainda não" | **Conta a pagar** em aberto, vencimento **15/10/2026**, competência outubro, "Energia outubro", com "⏰ Situação: vencida há N dia(s) — continua em aberto até você informar o pagamento." |
| "Conta a pagar de energia elétrica de outubro, 250 reais, vencimento 15/10/2026." | Conta a pagar | Conta a pagar. Se a mesma conta (mesmo valor e vencimento, em aberto) já existe, pergunta antes: "⚠️ Parece repetido" |
| "Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026." | Conta a pagar, descrição "Tenho internet" | Conta a pagar, vencimento 15/12/2026, descrição "Internet" |

**Causas encontradas**

1. A palavra "paguei" bastava para marcar como paga, mesmo com "**ainda não** paguei".
2. "venceu dia 15 de outubro" não era lido como data: a data caía no "dia 15" do mês seguinte.
3. A IA podia trocar a interpretação das regras por "pagar uma conta existente" ou "paga = sim".
4. Palavras como "tenho", "ainda", "venceu" entravam na descrição.

**Correções**

- A frase inteira é interpretada. Indicadores de conta **em aberto** prevalecem sobre a palavra "pagar/paguei":
  - negação: "não paguei", "ainda não paguei", "nem paguei", "sem pagar", "não quitei";
  - compromisso futuro: "a pagar", "para/pra pagar", "tenho que/pra/de pagar", "vou pagar", "preciso pagar", "devo pagar";
  - dívida: "estou/to devendo", "ficou em aberto";
  - vencimento: "a vencer", "vai vencer", "vence amanhã/hoje/dia…";
  - atraso: "conta atrasada", "em atraso", "venceu", "vencida", "em aberto", "pendente" — **somente** quando a frase não afirma o pagamento.
- Afirmações de pagamento continuam pagas: "paguei 250 da conta atrasada de outubro", "já paguei a luz", "acabei de pagar 90 da água" (esta agora com a descrição "Água").
- Datas completas por extenso: "dia 15 de outubro", "15 de outubro de 2026". Sem ano, a data mais próxima: "venceu 15 de dezembro" em janeiro é do ano anterior.
- **A IA não pode marcar como paga** uma conta que o cliente disse não ter pago, nem transformá-la em "pagamento de conta existente". As instruções da IA também foram reforçadas.
- "não paguei a energia de 250" (com valor) cria a conta em aberto. Sem valor ("a energia não foi paga ainda"), continua corrigindo o lançamento existente, como já fazia.
- A conta vencida continua **em aberto nos meses seguintes** até ser paga, sem cópias (mecanismo da 1.1.12, agora com testes a partir das mensagens).

### 1.2 Continuidade da conversa

- **Defeito:** "E qto sobrou agora?" depois de "qto entrou?" respondia as receitas (R$ 4.000,00) em vez do saldo.
- **Causa:** a continuação ("E …?") herdava a intenção anterior mesmo com uma pergunta nova e clara.
- **Correção:** quando a mensagem tem uma intenção de consulta ou planejamento identificada com **alta confiança**, ela prevalece sobre o contexto. O contexto só completa o que falta ("E ontem?", "E mês passado?").
- "Qto tenho?" / "quanto eu ainda tenho" passam a responder o saldo.

### 1.3 Alerta imediato ao criar ou alterar um orçamento

- **Defeito:** limite de lazer de R$ 800 definido com R$ 700 já gastos (87,5%) não gerava aviso.
- **Correção:** ao salvar o limite (WhatsApp **e** painel), os gastos já existentes do mês são conferidos na hora:
  - "⚠️ Atenção: Limite de Lazer já está em 87,5% — R$ 700,00 de R$ 800,00 (87,5%) em dezembro de 2026. Disponível: R$ 100,00.";
  - atingido: "🚨 Atenção: … já atingido";
  - ultrapassado: "🚨 Atenção: … já ultrapassado — … passou R$ X. Novos gastos continuam sendo registrados normalmente."
- Os níveis já atingidos ficam registrados com **a mesma chave** dos avisos dos lançamentos. Os lançamentos seguintes **não repetem** o mesmo nível e continuam avisando os próximos (100% e "estourada"), como aprovado na homologação.
- Respeita "avisos de limite desligados" (geral e por limite).

### 1.4 Ajustes menores encontrados nos testes

| Item | Correção |
|---|---|
| "Muda meu limite de lazer para 600 reais" tentava corrigir um lançamento | Mensagens com "limite/orçamento/teto" alteram o **limite** |
| Saldo sem distinção clara | Resposta separa **✅ Realizado** (já entrou e já saiu → "Saldo: …") de **📊 Previsto** (contas do mês pela competência, a pagar pelo vencimento, mais as atrasadas de meses anteriores → "Sobra prevista: …"). Os números são os mesmos da 1.1.12 |
| Mesma conta mandada com outro nome | Conta em aberto com mesmo valor e mesmo vencimento pede confirmação ("Parece repetido") antes de lançar |

**Conceitos usados nas respostas**

- **Saldo realizado:** dinheiro que já entrou menos o que já foi pago.
- **Saldo previsto:** inclui as contas a pagar do mês e as atrasadas.
- **Competência:** o mês a que a conta pertence (energia **de outubro**).
- **Vencimento:** a data de pagamento (15/10).

## 2. Arquivos alterados

| Arquivo | Alteração |
|---|---|
| `app/Services/Assistant/MessageInterpreter.php` | `unpaidMarks()` (contas em aberto), datas por extenso, descrição sem palavras de contexto, "qto tenho" = saldo, "acabei de pagar" |
| `app/Services/Assistant/Assistant.php` | IA não sobrepõe conta em aberto; intenção clara prevalece sobre o contexto; situação "vencida"; saldo realizado × previsto; duplicidade de conta em aberto |
| `app/Services/Assistant/AiInterpreter.php` | Instrução do campo `paid` (só verdadeiro se a frase afirma o pagamento) |
| `app/Services/Assistant/PlanningRules.php` | "não paguei X de 250" não é correção; "muda meu limite" é orçamento |
| `app/Services/Assistant/PlanningAssistant.php` | Alerta imediato ao salvar o limite (WhatsApp) |
| `app/Services/Planning/Planner.php` | `immediateAlert()` com a mesma chave de repetição dos avisos |
| `app/Http/Controllers/PlanningController.php` | Alerta imediato ao salvar o limite (painel) |
| `tests/Feature/CorrecoesHomologacao1113Test.php` | 10 testes novos (abaixo) |
| `VERSION` | 1.1.13 |

Banco de dados, auditoria, WhatsApp (envio/webhook), Asaas, backups, atualizador, planos e preços: **sem alteração**.

## 3. Testes

### 3.1 Testes automatizados — 4 bancos

| Banco | Testes | Passaram | Pulados | Verificações |
|---|---|---|---|---|
| SQLite | 214 | 210 | 4 | 4.145 |
| MariaDB 10.11 | 214 | 213 | 1 | 4.157 |
| MySQL 8.0.46 | 214 | 213 | 1 | 4.157 |
| **Percona 5.7.44** (mesmo motor do HostGator) | 214 | 213 | 1 | 4.157 |

Nenhuma falha. Os 204 testes da 1.1.12 continuam passando sem alteração nas suas verificações; os 10 novos são da 1.1.13.

Os testes pulados dependem de recursos que o banco em questão não tem (por exemplo, triggers de proteção no SQLite). Cada um deles roda nos demais bancos.

**Novos testes 1.1.13** (`CorrecoesHomologacao1113Test`, fluxo real: webhook assinado → regras → IA simulada → assistente):

1. As 3 mensagens da homologação criam contas **em aberto**, com vencimento e competência corretos, e a 2ª pede confirmação de repetida.
2. 15 expressões de conta em aberto e 5 de pagamento feito.
3. IA simulada **errando de propósito** (diz "paga" / "pagar conta existente"): as contas continuam em aberto.
4. Conta atrasada continua em aberto dois meses depois; pagar a de outubro não paga a de novembro; parcial; juros; duplicidade.
5. Desconto em conta atrasada.
6. Saldo realizado × previsto.
7. Continuidade: "qto entrou?" → "E qto sobrou agora?" (saldo), "Qto sobrou?", "E agora?", "Qto tenho?", "Qto gastei ontem?", "E mês passado?", "Qto ainda posso gastar?", "Se eu economizar 200, quanto sobra?", e "gastei 40 de uber" depois das perguntas (intenção nova não é atropelada).
8. Alerta imediato 87,5% pelo WhatsApp, sem repetir o nível; estouro avisado no lançamento; limite reduzido já ultrapassado; limite com folga sem aviso.
9. Alerta imediato pelo painel.
10. Regressão do que foi aprovado: linguagem informal, receitas, lista de despesas, saldo, correção sem duplicar, limite por categoria e geral, 80%, consultas, metas e "guardei" sem criar lançamento, auditoria íntegra.

### 3.2 Teste ponta a ponta (Apache + Percona 5.7, atualizador do painel)

Instância Apache + Percona 5.7 com dados acumulados das homologações anteriores, atualizada pelo **mesmo ZIP** desta entrega (registro completo em `dist/e2e-1.1.13.log`).

| Etapa | Resultado |
|---|---|
| 1. Defeito reproduzido na 1.1.12 | "ainda não paguei" → **despesa paga**, data 15/11, descrição "Energia outubro venceu outubro ainda não"; "E qto sobrou agora?" → receitas; limite de lazer 800 com 700 gastos → **sem aviso** |
| 2. Atualização pelo painel | "Pacote válido: 1.1.12 → 1.1.13" · "Nothing to migrate" · auditoria anterior **509 de 509 idênticos** · chaves e configurações **inalteradas** |
| 3–4. Contas a pagar, com a IA simulada **errando de propósito** ("paga") | 3 mensagens: energia **em aberto**, vence 15/10, "vencida há 48 dia(s)"; a 2ª (mesma conta) → "Parece repetido" → NÃO; internet **em aberto**, vence 15/12. A IA foi chamada e **não** conseguiu marcar como paga. Reenvio da mesma conta → "Parece repetido" (89 → 89 lançamentos). "paguei a energia de outubro" → paga só ela |
| 5. Continuidade | "qto entrou?" → "E qto sobrou agora?" = **Saldo** (realizado × previsto); "Qto tenho?" = saldo; "E mês passado?" = saldo de novembro; "Qto ainda posso gastar?"; nenhuma consulta criou lançamento (89 / 89) |
| 6. Alerta imediato | "⚠️ Atenção: Limite de Lazer já está em 87,5% — R$ 700,00 de R$ 800,00"; "bar 50" sem repetir; "festa 100" → "estourada… registrado normalmente"; registro: 80, 100, acima (uma vez cada) |
| 7. Regressão | informal, correção sem duplicar, lista de despesas, meta e "guardei 300" sem lançamento (92 / 92) |
| 8. Auditoria | íntegra (535 registros); anteriores idênticos; chaves inalteradas |
| 9. Reversão e reaplicação | 1.1.13 → **1.1.12** (lançamentos inalterados, "Restauração testada: OK", WhatsApp respondendo) → **1.1.13** de novo (auditoria íntegra, chaves e lançamentos inalterados) |

### 3.3 O que foi real e o que foi simulado

| Item | Como foi testado |
|---|---|
| Banco MySQL/Percona 5.7 (o mesmo do HostGator), MariaDB, MySQL 8 e SQLite | **Real** (servidores locais) |
| Atualização e reversão pelo painel, backup e restauração verificada | **Real** (instância Apache local, mesmo ZIP da entrega) |
| Webhook do WhatsApp com assinatura HMAC | **Real** no formato da Meta, enviado localmente. A **entrega no celular** é simulada: não há acesso à Meta neste ambiente |
| IA (Groq) | **Simulada** na camada HTTP (mesmo formato da API). A chave salva não foi usada nem alterada |
| Asaas, e-mail SMTP | **Simulados** nos testes automatizados (sem alteração nesta versão) |
| Cron (`schedule:run`, `wsf:alertas`) | Comandos executados de verdade na instância local. O agendamento do HostGator deve ser conferido lá |

## 4. Auditoria comercial (revisão)

Resultado da revisão. Os itens marcados como "teste" têm testes automatizados que passaram nesta entrega, nos 4 bancos.

| Área | Situação | Evidência |
|---|---|---|
| Isolamento entre clientes | ✅ | Teste: `TenancyAndPermissionsTest`; consulta sem contexto falha fechada; banco impede vincular lançamento a empresa de outro cliente |
| CPF, vários CNPJs, centros de custo | ✅ | Teste: `ControleDeGastosTest` (entidade e centro perguntados, sem misturar) |
| Permissões de funcionários e aprovação | ✅ | Teste: funcionário restrito, limite, aprovação pelo gestor; restrito não altera limites |
| Integridade financeira | ✅ | Testes 1.1.12 + 1.1.13; auditoria íntegra após o E2E |
| Proteção contra lançamentos indevidos | ✅ | Consultas/correções nunca criam lançamento; repetidos pedem confirmação; IA não sobrepõe "não paguei" |
| WhatsApp | ✅ código / 🔧 Meta | Assinatura, validação do número, limite por número, janela de 24 h. Pendente: modelos aprovados na Meta |
| IA (Groq) | ✅ código / 🔧 chave real | Acionamento no fluxo real com fornecedor simulado; pausa automática; números sempre do banco |
| Asaas | ✅ código / 🔧 conta real | Teste com gateway simulado: inadimplência, suspensão, reativação por webhook. Não alterado |
| Cron e notificações | ✅ | Teste: alertas sem repetição, horário, opt-in, sem modelo = "ignorado" |
| Backups e restauração | ✅ | Teste: backup criptografado e restauração verificada; E2E "Restauração testada: OK" |
| Autenticação e recuperação de senha | ✅ | Teste: bloqueio, 2FA, link para o e-mail cadastrado, resposta neutra |
| Desempenho e consumo de IA | ✅ | Mensagens claras sem IA; a IA só entra na dúvida (E2E: 0 chamadas nas consultas) |
| HostGator | ✅ | Percona 5.7, sem terminal, atualizador ZIP; nenhuma migração nesta versão |
| Atualização e reversão | ✅ | E2E 1.1.12 → 1.1.13 → 1.1.12 → 1.1.13 sem perda |

**Pendências externas** (dependem de você, fora do sistema):

1. **Meta:** aprovar os modelos de mensagem e preencher `WHATSAPP_ALERTA_TEMPLATE`, `WHATSAPP_REMINDER_TEMPLATE` e `WHATSAPP_RELATORIO_TEMPLATE`. Sem eles, avisos fora da janela de 24 h ficam como "ignorado".
2. **Groq:** testar a chave real no painel e uma mensagem real que acione a IA.
3. **Asaas:** confirmar chave e webhook de produção, com uma cobrança real ou em sandbox.
4. **E-mail:** recuperação de senha real chegando a uma caixa externa (SPF/DKIM).

## 5. Atualização (HostGator, sem terminal)

1. **Proprietário → Backups → Criar backup** (e baixe uma cópia).
2. Confira o SHA-256 do ZIP com o arquivo `.sha256`.
3. **Proprietário → Atualizações:** envie `ws-financas-1.1.13.zip` → **Analisar** ("Pacote válido: 1.1.12 → 1.1.13") → **Atualizar**.
   - O sistema faz o backup, troca os arquivos e confere o funcionamento. Não há migração ("Nothing to migrate").
4. **Proprietário → Auditoria → Verificar:** "íntegra".

Nenhuma variável do `.env` muda.

## 6. Reversão

**Atualizações → Reverter**, modo **código, dados mantidos**: volta para a 1.1.12. Como não há migração, nenhum dado é tocado. Lançamentos, limites, metas e notificações criados na 1.1.13 continuam válidos na 1.1.12.

Para voltar à 1.1.13, atualize de novo com o mesmo ZIP. Os dois caminhos foram executados no E2E.

## 7. Roteiro final de homologação (WhatsApp real)

Use um número validado de um cliente PF. Para cada passo, confira o resultado no painel (Lançamentos e Planejamento).

**A. Contas a pagar**

1. "Minha conta de energia de outubro foi de 250 reais, venceu dia 15 de outubro e ainda não paguei."
   - Esperado: "Conta a pagar registrada", vencimento 15/10/2026, "vencida há N dia(s)". No painel: **em aberto**.
2. "Conta a pagar de energia elétrica de outubro, 250 reais, vencimento 15/10/2026."
   - Esperado: "Parece repetido". Responda **NÃO** (é a mesma conta). Em outra entidade, ou sem a primeira, é lançada como conta a pagar.
3. "Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026." → conta a pagar, vence 15/12/2026, descrição "Internet".
4. Teste também: "tenho que pagar o condomínio 500 dia 20", "estou devendo 150 pro dentista", "internet 120 vence amanhã", "conta atrasada de água 90". Todas ficam **em aberto**.
5. "oq tô devendo?" → a de outubro aparece como atrasada.
6. Pagamentos:
   - "paguei a energia de outubro" → só outubro;
   - "paguei 100 da internet" → **1** (parcial);
   - "paguei 95 da água" de uma conta de 90 → juros/multa;
   - "paguei 80 da água" → **2** (desconto).
7. Mande de novo a mesma conta → "Parece repetido" → **NÃO**.

**B. Continuidade**

8. "qto entrou esse mês?" → "E qto sobrou agora?": deve vir o **Saldo**, não as receitas.
9. "Qto sobrou?", "E agora?", "Qto tenho?", "E ontem?", "E mês passado?", "Qto ainda posso gastar?", "Se eu economizar 200, quanto sobra?". Nenhuma pode criar lançamento.

**C. Orçamento**

10. Com R$ 700 de lazer no mês: "Quero gastar no máximo 800 reais com lazer por mês" → SIM.
    - Esperado: "⚠️ Atenção: Limite de Lazer já está em 87,5%…".
11. "bar 50" → sem repetir o aviso de 80%. "festa 100" → "estourada… registrado normalmente".
12. No painel (Planejamento), salve um limite já comprometido: a mensagem verde mostra o aviso.

**D. Regressão**

13. "gastei 50 conto no mercado", "corrigir para 30", "quais minhas despesas?", "qual meu saldo?".
14. "quero juntar 5 mil até dezembro de 2027" → SIM, depois "guardei 300": não cria lançamento.

**E. Conferências finais**

15. **Proprietário → Auditoria → Verificar.**
16. **Inteligência Artificial → Consumo:** compare as chamadas com as mensagens ambíguas.
