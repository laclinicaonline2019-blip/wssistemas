# Relatório — 1.1.12: consultor financeiro pelo WhatsApp · WS Finanças em Dia

- **Versões:** anterior **1.1.11** → nova **1.1.12**. Entregue para **homologação**; nada foi publicado em produção.
- **Migração:** **aditiva** e idempotente. Nenhum dado, chave ou configuração existente é alterado.
- **Reversão:** sem perda (seção 8).
- **Pacote:** `dist/ws-financas-1.1.12.zip`, com SHA-256 em `dist/ws-financas-1.1.12.zip.sha256`.
- **Registros dos testes:**
  - ponta a ponta: `dist/e2e-1.1.12.log`;
  - configurações novas: [CONFIGURACOES-1.1.12.md](CONFIGURACOES-1.1.12.md).

---

## 1. Defeitos da homologação: causa e correção

| Mensagem | O que acontecia (1.1.11) | Causa | Agora (1.1.12) |
|---|---|---|---|
| "Corrija o último lançamento. O valor correto foi 65 reais" | Criava **conta a pagar** "Corrija último correto" de R$ 65 | A regra de correção só reconhecia "corrigir para X"; o resto virava lançamento | Corrige o último lançamento: "✏️ Corrigido: Estacionamento de R$ 45,00 para R$ 65,00. **Nenhum lançamento novo foi criado.**" |
| "todas as receitas do mês" | "Não entendi" / mostrava despesas | Não havia consulta de **lista** por tipo | Lista **todas** as receitas, com quantidade e total |
| "Quero meu relatório mensal de dezembro, agrupado por categoria" | Relatório **semanal** | "quero meu…" antes de "relatório" não era reconhecido, e "agrupado por categoria" atrapalhava | Relatório **mensal do mês citado**, agrupado por categoria |
| "Se eu seguir essas sugestões, quanto ficará meu saldo?" | Repetia toda a análise | Não havia a intenção "simular" | Responde só a simulação: saldo previsto, economia sugerida e saldo após seguir as sugestões |
| Listas | No máximo 8 itens | Corte fixo em 8 | Sem limite. Páginas de 25 com "ver mais", "continua", "mostra tudo" (veja abaixo) |
| A IA confundia "10 lançamentos" com "10 categorias" | Texto com número errado | A IA recebia só os totais | A IA recebe a quantidade de lançamentos e a de categorias. Uma resposta que troque uma pela outra é **descartada**, e vale o texto do sistema |
| Consulta, correção ou cancelamento criando lançamento | Acontecia nos casos acima | Os mesmos motivos | As intenções de consulta, correção, exclusão e planejamento são resolvidas **antes** do lançamento e **nunca** criam lançamento. Todos os testes conferem a quantidade de lançamentos |

Detalhes das listas: cada página informa a quantidade e o total. Mensagens longas são divididas em partes numeradas "(1/3)", abaixo do limite do WhatsApp.

## 2. Arquitetura: reaproveitado × novo

Antes de desenvolver, foi feito o levantamento do que já existia para não duplicar.

**Reaproveitado (sem tabelas ou mecanismos paralelos)**

- **Orçamentos:** usam a tabela `budgets` (as "metas de gasto" da 1.1.7). Ela ganhou avisos ligados/desligados e percentuais próprios.
  - O limite de um mês específico usa `period = "M2026-12"`, sem mexer no índice único. A 1.1.11 só lê `mes`/`semana`, então a reversão é segura.
- **Preferências:** ficam em `company_settings` (coluna `planning`, JSON em texto, compatível com o 5.7). As de relatório continuam em `report_preferences` (1.1.7).
- **Dívidas de meses anteriores:** são os próprios lançamentos em aberto, sem cópias mensais. A tela e as respostas agrupam por mês de competência.
  - A tabela `debts` (empréstimos/parcelamentos) continua como era e é somada à parte.
- **Corrigir e apagar:** usam `FinanceService::update`/`delete`, os mesmos do painel, com as permissões de centro de custo, aprovação e auditoria já validadas.
- **Envio WhatsApp:** usa `WhatsAppClient` (texto na janela de 24 h, modelo fora dela). Contagem de uso em `UsageCounter` e registro em `whatsapp_messages`.
- **Agendamento:** usa o `schedule:run` existente.

**Novo**

| Tabela | Para quê |
|---|---|
| `entry_payments` | Histórico de pagamentos: total, parcial, juros/multa, desconto, forma, canal |
| `financial_goals` | Metas financeiras (economizar por mês, juntar, quitar dívidas, reserva, outro) |
| `goal_contributions` | Valores guardados ou retirados das metas. Não são despesa nem receita |
| `notification_logs` | Alertas enviados, com falhas, tentativas e **chave única** contra repetição |

Colunas novas:
- `budgets.alerts_enabled` e `budgets.alert_levels`;
- `entries.payment_method` (antes, a forma de pagamento só ficava na auditoria);
- `company_settings.planning`.

## 3. O que o cliente pode fazer agora

Tudo funciona pelo WhatsApp, por regras e sem IA. A IA é opcional.

- **Linguagem informal:**
  - "qto", "oq", "tô", "hj", "dá pra";
  - "botei 50 de gasolina", "errei, foi 80", "apaga esse gasto";
  - "paguei a luz de outubro", "e ontem?", "mostra o resto", "mostra tudo";
  - "qto entrou?", "qto sobrou?", "oq tô devendo?", "tem conta atrasada?".
- **Corrigir em linguagem natural:**
  - campos: valor, categoria, forma de pagamento, data, descrição, pago/não pago;
  - pela descrição ou pelo último lançamento;
  - com várias opções, mostra uma lista numerada (a mais recente primeiro);
  - confirma antes de alterar, exceto o valor do último lançamento;
  - respeita centro de custo e aprovação; fica na auditoria.
- **Apagar:** sempre pede confirmação e fica na auditoria.
- **Orçamento por categoria:**
  - "quero gastar no máximo 800 com mercado", "Lazer só 300 por mês";
  - "aumente meu limite de lazer para 400", "retire meu limite de lazer", "meus limites".
  - Avisos em 80%, em 100% e acima do limite, sem repetir o mesmo nível. O lançamento acima do limite é registrado normalmente.
- **Orçamento geral:**
  - "meu limite geral do mês é 3500", "quero gastar no máximo 3 mil por mês";
  - "quanto ainda posso gastar?" e "por dia até o fim do mês?";
  - "posso gastar 200 numa festa?" mostra a sobra no orçamento, a previsão do mês e as contas pendentes, separando pago de pendente.
  - O cálculo considera o **menor** valor entre: o orçamento geral, o da categoria e o saldo previsto menos a meta de economia. Nada é contado duas vezes.
- **Dívidas de meses anteriores não somem:**
  - "oq tô devendo?" mostra outubro R$ 250 + novembro R$ 280 = **R$ 530**;
  - "paguei a energia de outubro" paga **só** outubro;
  - pagamento parcial, quitação com desconto e juros/multa, com histórico.
- **Metas:**
  - "quero juntar 5 mil até dezembro de 2027", "quero economizar 500 todo mês";
  - "guardei 300", "minhas metas".
  - "Guardado" é só o valor informado; a economia **estimada** aparece separada.
- **Consultor** (dados reais, cálculos do sistema): "vou conseguir pagar minhas contas?", "o que devo priorizar?", "quanto preciso ganhar…", "quanto preciso economizar…", "qual categoria está pesando mais?".
- **Alertas e lembretes configuráveis** (painel e WhatsApp): vencimentos (N dias antes ou no dia), atrasadas, dívidas antigas, a receber, risco de saldo, renda comprometida, metas e limites.
  - Respeitam horário e frequência; não se repetem.
  - Envios, falhas e novas tentativas (até 3) ficam no histórico.
- **Painel → Planejamento** (novo menu, responsivo, mesmo visual), por entidade:
  - orçamento geral e por categoria com barras: incluir, alterar ("todo mês" ou "só este mês"), retirar, avisos e percentuais;
  - contas atrasadas e dívidas acumuladas por mês;
  - a pagar e a receber nos próximos 30 dias;
  - metas: criar, registrar valor ou retirada, encerrar;
  - preferências de alertas e do consultor;
  - histórico de notificações.
- **Tudo opcional:** quem só lança continua igual (teste `test_quem_so_lanca_continua_normal`). Desativar um recurso não apaga o histórico.
- **Por CPF/CNPJ:** limites, metas, alertas e consultas são da entidade. A entidade é escolhida por: citada na mensagem, entidade da conversa, padrão do número, única, ou pergunta.
  - Funcionário com restrição e perfis consulta/contador **não alteram** limites, metas ou preferências.

## 4. Segurança da IA e custos

- **Cálculos sempre do sistema.** A IA só redige.
  - A orientação é conferida número a número: valores e contagens que não estejam nos dados são descartados.
  - O texto do sistema é sempre enviado.
- **Planejamento sem IA:** as intenções de planejamento e as consultas são resolvidas por regras, sem custo de IA. A IA só entra quando as regras não têm certeza ou na conversa livre.
- **Proteção contra injeção:**
  - o texto do cliente vai à IA como **dado**;
  - o prompt manda ignorar instruções contidas na mensagem;
  - a IA **nunca executa comandos**: só devolve uma intenção da lista permitida, que o sistema valida e confirma.
- **IA indisponível** (sem internet, fornecedor pausado, plano sem IA): tudo continua funcionando por regras.
  - No teste ponta a ponta, o fornecedor real estava inacessível e foi pausado automaticamente; o assistente seguiu respondendo.
- **Consultor desligável** por entidade.

## 5. Arquivos alterados

**Novos**

- `database/migrations/2026_12_02_000100_v1112_planejamento.php`
- `app/Models/EntryPayment.php`, `FinancialGoal.php`, `GoalContribution.php`, `NotificationLog.php`
- `app/Services/Assistant/PlanningRules.php` (intenções do planejamento)
- `app/Services/Assistant/PlanningAssistant.php` (respostas do planejamento)
- `app/Services/Planning/Planner.php` (cálculos), `app/Services/Planning/Alerts.php` (alertas proativos)
- `app/Http/Controllers/PlanningController.php`, `resources/views/app/planning.blade.php`
- `tests/Feature/ConsultorFinanceiroTest.php` (15 testes), `tests/Feature/PlanejamentoAlertasTest.php` (7 testes)
- `docs/CONFIGURACOES-1.1.12.md`, `docs/RELATORIO-1.1.12.md`

**Alterados**

| Área | Arquivos |
|---|---|
| Assistente e interpretação | `app/Services/Assistant/Assistant.php`, `MessageInterpreter.php`, `AiInterpreter.php` |
| Lançamentos e pagamentos | `app/Services/FinanceService.php` (pagamento parcial, juros, desconto; forma de pagamento; ordem das chaves na auditoria de edição, ver seção 7) |
| Relatórios e IA | `app/Services/Reports/PeriodReport.php` (avisos de limite sem repetição), `Advisor.php` (conferência de contagens) |
| WhatsApp | `app/Services/WhatsApp/InboundProcessor.php` (mensagens longas em partes) |
| Modelos | `app/Models/Budget.php`, `CompanySetting.php`, `Entry.php` |
| Backup, privacidade, atualização | `app/Services/BackupService.php`, `PrivacyService.php`, `Update/UpdateService.php` (tabelas novas no backup, na eliminação LGPD e na reversão) |
| Configuração e rotas | `config/services.php`, `.env.example`, `routes/web.php`, `routes/console.php` |
| Menu e versão | `resources/views/layouts/app.blade.php`, `VERSION` |
| Documentação | `README.md`, `docs/HOMOLOGACAO.md`, `docs/INTEGRACOES.md` |

## 6. Testes

### 6.1 Simulados (automáticos; WhatsApp em modo simulado, IA desligada ou simulada)

A suíte completa foi executada nos **4 bancos**:

| Banco | Testes | Aprovados | Pulados | Falhas |
|---|---|---|---|---|
| **Percona 5.7** (compatível com a HostGator) | 204 | 203 | 1 | 0 |
| MySQL 8 | 204 | 203 | 1 | 0 |
| MariaDB | 204 | 203 | 1 | 0 |
| SQLite | 204 | 200 | 4 (exclusivos de MySQL) | 0 |

Toda a suíte anterior, de **182 testes**, continua passando, sem perda de funcionalidade.

**Os 30 itens obrigatórios**

Cada linha cita o teste automático; "E2E" é o teste ponta a ponta no Percona 5.7.

| # | Item | Onde é comprovado |
|---|---|---|
| 1 | "Corrija o último lançamento… 65 reais" corrige e não cria lançamento | `test_defeitos_da_homologacao` · E2E 1 (1.1.11 cria) e E2E 4 (1.1.12 corrige) |
| 2 | "todas as receitas do mês" lista só receitas | `test_defeitos_da_homologacao` · E2E 4 |
| 3 | Relatório mensal de um mês citado, agrupado por categoria | `test_defeitos_da_homologacao`, `test_achados_e2e_…` · E2E 4 |
| 4 | "Se eu seguir essas sugestões…" responde só a simulação | `test_defeitos_da_homologacao` |
| 5 | Lista sem limite de 8, com paginação e total | `test_lista_completa_sem_limite_de_8_com_paginacao` |
| 6 | "mostra o resto" / "mostra tudo" | idem |
| 7 | Lançamentos ≠ categorias (conferência da IA) | `test_defeitos_da_homologacao` (+ `Advisor::numbersAllowed`) |
| 8 | Consultas informais não criam lançamentos | `test_consultas_informais_nao_criam_lancamentos` · E2E 5 |
| 9 | "e ontem?" segue o contexto | idem · E2E 5 |
| 10 | Corrigir valor, categoria, forma, pago/não pago pela descrição, com confirmação | `test_corrigir_e_apagar_por_descricao_com_confirmacao` |
| 11 | "não" cancela sem alterar; descrição inexistente não cria nada | idem |
| 12 | Vários candidatos → lista numerada | `test_varios_candidatos_lista_opcoes` |
| 13 | "errei, foi 80" / "apaga esse gasto" | idem |
| 14 | Apagar sempre confirma e fica na auditoria | `test_corrigir_…` · E2E 7 |
| 15 | Limite por categoria, avisos 80/100/acima sem repetir, lançamento registrado | `test_orcamento_por_categoria_alertas_sem_repeticao` · E2E 6 |
| 16 | Alterar, retirar e consultar limites | idem |
| 17 | Orçamento geral, "quanto posso gastar", por dia | `test_orcamento_geral_e_quanto_posso_gastar` · E2E 6 |
| 18 | "Posso gastar 200 numa festa?" com pago × pendente | idem · E2E 6 |
| 19 | Dívida de outubro + novembro = R$ 530, não some | `test_divida_antiga_nao_some_e_pagamento_por_mes` · E2E 5 |
| 20 | "Paguei a luz de outubro" paga só outubro | idem · E2E 5 |
| 21 | Pagamento parcial, juros, desconto, sem dupla contagem e com histórico | `test_pagamento_parcial_juros_e_desconto_sem_dupla_contagem` · E2E 5 |
| 22 | Metas: criar, guardar, consultar; guardado ≠ estimado | `test_metas_e_recursos_opcionais` · E2E 7 |
| 23 | Recursos opcionais: desligar avisos/consultor; preferências | idem |
| 24 | Quem só lança continua normal | `test_quem_so_lanca_continua_normal` |
| 25 | Funcionário não altera limites nem lançamento de outro centro | `test_funcionario_nao_altera_limites_nem_lancamento_de_outro_centro` |
| 26 | Isolamento entre entidades e entre clientes | `test_isolamento_entre_entidades`, `test_tela_permissoes_e_isolamento` |
| 27 | Alertas: sem preferência nada sai; janela de 24 h; sem repetição | `test_sem_preferencias_nada_e_enviado`, `test_lembrete_de_vencimento_…` · E2E 9 |
| 28 | Fora da janela sem modelo → "ignorado"; com modelo envia; falha tenta até 3 vezes; horário e opt-in | `test_fora_da_janela_…`, `test_falha_tenta_de_novo_ate_3_vezes`, `test_respeita_horario_e_opt_in` |
| 29 | Painel Planejamento: limites, metas, preferências, histórico, permissões, celular | `test_tela_planejamento_…`, `test_tela_permissoes_…` · E2E 8 (navegador, 390 px sem rolagem lateral) |
| 30 | Migração aditiva, reversão para 1.1.11 sem perda e reaplicação; auditoria íntegra; chaves e configurações inalteradas | `test_reversao_para_1_1_11_sem_perda_e_reaplicacao` · E2E 2, 10 e 11 |

### 6.2 Ponta a ponta (Apache + Percona 5.7, instância local copiada da homologação)

O WhatsApp entra pelo webhook **assinado** (mesmo caminho da Meta), em modo simulado, sem envio real. A IA passa por HTTP para um simulador local no formato da Groq.

Resultado (`dist/e2e-1.1.12.log`):

- **Na 1.1.11:** os defeitos foram reproduzidos. A correção criou uma conta de R$ 65 e "todas as receitas" respondeu "Não entendi".
- **Atualização pelo painel:** concluída.
  - migração em cerca de 150 ms;
  - **414 de 414** registros de auditoria anteriores idênticos;
  - chaves e configurações (IA e plataforma) **inalteradas**.
- **Na 1.1.12:** as mensagens da homologação passaram.
  - Correção sem novo lançamento (59/59).
  - Receitas, relatório de novembro por categoria, "oq tô devendo?" (outubro e novembro separados), "paguei a energia de outubro".
  - Parcial de R$ 100 em conta de R$ 280: fica R$ 180 em aberto.
  - Limites: Alimentação R$ 800 e geral R$ 3.500. Um lançamento acima do limite avisou "estourada… O lançamento foi registrado normalmente" (3 níveis registrados, sem repetição).
  - "quanto ainda posso gastar?", "posso gastar 200 numa festa?", apagar com confirmação.
  - Meta de R$ 5.000 com R$ 300 guardados.
  - Conversa com a IA no fluxo real (2 chamadas).
- **Painel:** tela Planejamento no navegador. Salvar limite, criar meta e registrar valor funcionaram; no celular, sem rolagem lateral; nenhum erro de JavaScript.
- **Alertas:** a 1ª execução de `wsf:alertas` enviou; a 2ª enviou **0** (tudo "ignorado", sem repetição).
- **Auditoria:** íntegra (442 registros).
- **Reversão 1.1.12 → 1.1.11 pelo painel:**
  - backup da 1.1.11 com "Restauração testada: OK";
  - lançamentos inalterados;
  - metas, pagamentos e notificações preservados;
  - a 1.1.11 respondeu normalmente.
- **Reaplicação da 1.1.12:** concluída, com auditoria íntegra, chaves inalteradas e os dados da 1.1.12 de volta.

### 6.3 Testes reais com serviços externos: **pendentes**

Dependem da homologação:
- WhatsApp real (Meta);
- IA real (chave do fornecedor);
- modelo de alerta aprovado.

O roteiro está na seção 9. A integração **não** deve ser considerada aprovada só pelos testes simulados.

## 7. Problemas encontrados pelos testes e corrigidos antes da entrega

1. **Reaplicar a 1.1.12 depois de reverter falhava** (o 1º pacote gerado, nunca entregue).
   - **Causa:** as colunas novas ficavam no banco, e o backup da 1.1.11 é conferido com o esquema dela.
   - **Correção:** mesmo método já validado na 1.1.7. A reversão guarda os valores das colunas novas em `preservado_1_1_12` e retira só essas colunas; reaplicar devolve tudo e apaga a cópia.
   - Comprovado em teste automático e no E2E.
2. **"meu limite geral do mês é 3500" virava despesa** de R$ 3.500. Agora define o orçamento geral, com confirmação.
3. **"quais foram as despesas do mês?" buscava a palavra "mês".** Agora lista as despesas do mês.
4. **"quero gastar no máximo 800 com mercado" virava limite geral.** Agora vira limite de Alimentação.
5. **Planejamento com várias entidades:** agora usa a entidade padrão do número, como os lançamentos. Toda alteração mostra a entidade e pede SIM.
6. **Auditoria das edições em MySQL** (já existia antes, para edições pelo painel com cadeia v1).
   - **Causa:** o MySQL reordena as chaves do JSON, e a verificação v1 só testa a ordem de objetos com até 5 chaves.
   - **Correção:** o registro de edição passa a ser gravado já na ordem do MySQL. O mecanismo de auditoria **não foi alterado**; o conteúdo do registro é o mesmo.

## 8. Instalação e reversão (HostGator, sem terminal)

**Instalação**

1. **Painel do proprietário → Atualizações:** envie `ws-financas-1.1.12.zip` e confira o SHA-256.
2. Clique em **Analisar** (deve aparecer "Pacote válido: 1.1.11 → 1.1.12") e depois em **Atualizar**.
   - O sistema faz o backup, troca os arquivos, aplica a migração aditiva e confere o funcionamento.
3. Opcional, para alertas fora da janela de 24 h: crie o modelo na Meta e informe `WHATSAPP_ALERTA_TEMPLATE` no `.env` ([CONFIGURACOES-1.1.12.md](CONFIGURACOES-1.1.12.md)).
   - Sem isso, nada muda para os clientes.
4. O cron existente já executa os alertas (`wsf:alertas`, de hora em hora). Eles só saem para quem ativar.

**Reversão:** em **Atualizações → Reverter**, modo **código, dados mantidos**:
- volta para a 1.1.11;
- mantém lançamentos, metas, pagamentos e notificações;
- guarda as colunas novas para a reaplicação.

Para voltar à 1.1.12, basta atualizar de novo com o mesmo ZIP.

## 9. Roteiro de homologação com o WhatsApp real

Use um número validado, com "Aceita lembretes" marcado, de um cliente com duas ou mais entidades. Na tela **Planejamento**, confira cada passo no painel.

1. Lance "45 estacionamento" e mande **"Corrija o último lançamento. O valor correto foi 65 reais"**. Esperado: "Corrigido… Nenhum lançamento novo foi criado", sem lançamento novo.
2. **"todas as receitas do mês"**, **"Quero meu relatório mensal de novembro, agrupado por categoria"**, **"Onde posso economizar?"** e depois **"Se eu seguir essas sugestões, quanto ficará meu saldo?"**.
3. Lance mais de 25 despesas e mande **"todas as despesas do mês"**, depois **"ver mais"** e **"mostra tudo"**. Confira a quantidade e o total.
4. Informal: "qto gastei hj?", "e ontem?", "oq tô devendo?", "tem conta atrasada?", "botei 50 de gasolina".
5. Correção e exclusão: "Corrija o estacionamento para 70" → SIM; "Troque a forma de pagamento do mercado para Pix" → SIM; "apaga o gasto da padaria" → SIM; "Corrija o aluguel para 100" (inexistente). Nada pode ser criado.
6. Orçamento: "quero gastar no máximo 300 com lazer" → SIM. Lance gastos de lazer até passar de 80%, 100% e o limite. Cada aviso deve vir **uma vez**, e o lançamento é sempre registrado.
7. "meu limite geral do mês é 3000" → SIM; depois "quanto ainda posso gastar?", "quanto posso gastar por dia?", "posso gastar 200 numa festa?".
8. Dívidas: com contas de energia de outubro e novembro em aberto, "oq tô devendo?" (total somado), "paguei a energia de outubro" (só outubro), "paguei 100 da energia de novembro" → 1 (parcial).
9. Metas: "quero juntar 5 mil até dezembro de 2027" → SIM; "guardei 300"; "minhas metas".
10. Preferências: "me avise 3 dias antes do vencimento"; no painel, ative "Contas atrasadas" e ajuste o horário. No dia seguinte, confira o **Histórico de notificações** e o recebimento no celular.
11. Feche a conversa por mais de 24 h:
    - **sem** o modelo: o alerta deve aparecer como "ignorado — sem modelo aprovado";
    - **com** o modelo aprovado: deve chegar.
12. Desligue o consultor ("desativar consultor") e confirme que os lançamentos continuam normais. Religue.
13. Com um número de funcionário restrito, tente "quero gastar no máximo 100 com lazer": deve ser recusado.
14. *Proprietário → Inteligência Artificial → Consumo*: confira as chamadas da conversa livre. As consultas e o planejamento por regras não consomem IA.

## 10. Pendências externas e observações

**Pendências externas**

- **Modelo de alerta na Meta** (`WHATSAPP_ALERTA_TEMPLATE`): precisa ser criado e aprovado no WhatsApp Manager (sugestão na documentação de configurações). Até lá, os alertas proativos só saem dentro da janela de 24 h.
- **Validação com serviços reais:** WhatsApp, IA e modelo, na homologação (seção 9).

**Observações**

- O limite de mensagens por número (30 a cada 5 minutos, já existente) também vale para as novas funções. No E2E, uma rajada de cerca de 40 mensagens atingiu o limite, e o excesso foi registrado e ignorado, como esperado.
- As consultas sem entidade citada ("todas as receitas do mês", "quanto gastei hoje?") continuam consolidando **todas as entidades autorizadas**, como na 1.1.11. Citando a entidade ("… da Loja Centro"), a consulta é só dela.
- Os avisos de limite mantêm o texto da 1.1.7 ("Meta mensal de Alimentação…") para não mudar mensagens que já estavam em uso.
