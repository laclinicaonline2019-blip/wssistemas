# Homologação — roteiro de aceite antes de comercializar

Ambiente separado (`hml.`), banco próprio, `APP_STAGE=homologation`, Asaas sandbox, WhatsApp com número de teste. Marque cada item.

## Cadastro e acesso
- [ ] Cadastro self-service cria cliente, empresa, administrador e teste grátis
- [ ] Login, bloqueio após 5 senhas erradas, "Esqueci minha senha" chega no e-mail cadastrado e o link funciona uma única vez
- [ ] 2FA obrigatório para o proprietário; opcional para clientes (cadastro com e sem 2FA; desativar exige senha + código); códigos de recuperação funcionam

## Painel (funções do sistema original)
- [ ] Contas do mês, marcar paga, editar, excluir (só esta / esta e as próximas)
- [ ] Atrasadas de meses anteriores aparecem até serem pagas
- [ ] Contas fixas (12 meses) e parceladas (valor dividido, "parcela 1/10")
- [ ] Plano das dívidas: avalanche × bola de neve, "usar mínimas + sobra", gráfico
- [ ] Fechamento e economia, sugestões, análise da IA
- [ ] Lançar rápido com os exemplos da tela
- [ ] Fluxo de caixa (12 meses, dia a dia, contas bancárias) e relatórios com CSV e PDF
- [ ] Celular: todas as abas sem rolagem horizontal

## Multiempresa e permissões
- [ ] Duas empresas, visão consolidada, relatório por empresa
- [ ] Contador só vê as empresas autorizadas e não lança
- [ ] Consulta não lança; financeiro não acessa usuários/assinatura
- [ ] Dois clientes diferentes: nenhum dado cruzado (trocar ids na URL dá 404)

## WhatsApp
- [ ] "Paguei R$ 350 de energia da empresa A." → lançado e confirmado
- [ ] "Recebi R$ 5.000 de um cliente." → pergunta a empresa quando há mais de uma
- [ ] "Cadastre uma conta de R$ 1.200 para pagar dia 20." → pede descrição/confirmação
- [ ] "Quanto tenho para pagar amanhã?" → lista correta
- [ ] DESFAZER e CORRIGIR PARA; mensagem repetida pede confirmação
- [ ] Número não autorizado é recusado; conta suspensa só consulta

## Cobrança
- [ ] Assinar plano (sandbox) → cobrança aparece com Pix/boleto/cartão → pagar no sandbox → ativa automaticamente
- [ ] Vencida → aviso; após carência → suspensa (consulta ok, lançamento bloqueado) → pagar → ativa
- [ ] Proprietário: trocar plano, prorrogar teste, baixa manual, cancelar; histórico registrado

## Operação
- [ ] `php artisan wsf:preflight` sem pendências
- [ ] Cron ativo (Proprietário → Sistema mostra "último sinal")
- [ ] Backup gerado, testado e copiado para fora do servidor; ensaio de restauração feito
- [ ] Auditoria íntegra
- [ ] Importação dos dados locais conferida com os dados reais do sistema antigo

## Atualização 1.1.1 (auditoria) — homologação
Fase 1 (atualização):
- [ ] Antes: anotar o total de registros de auditoria e o hash do último (Sistema → Auditoria / `wsf:audit:verify` da 1.1.0 aponta "quebrada no #4")
- [ ] Atualizar pelo painel (ZIP 1.1.1 em `storage/app/updates/pacotes`); todas as etapas ✓
- [ ] *Sistema → Auditoria → Verificar*: **íntegra**; #4 `backup.criar` e #5 `backup.teste_restauracao` listados "por compatibilidade" com o método
- [ ] Prontidão: "Auditoria: proteções no banco — 6 de 6 triggers"
- [ ] Rotina normal por alguns dias (lançamentos web/WhatsApp, cron, backups); e-mail diário da âncora recebido e conferido no painel
Fase 2 (somente após aprovar a fase 1):
- [ ] `AUDIT_HMAC_KEY` presente no `.env` e guardada fora do servidor
- [ ] *Ativar formato v2*; novos registros aparecem como "íntegro (v2)" na verificação
- [ ] Verificação íntegra com a cadeia mista (v1 + compatibilidade + v2)

Testes automatizados: `php artisan test` (SQLite) e em MariaDB/MySQL — ver README.

## Atualização 1.1.7 (controle de gastos por entidade) — homologação

1. *Proprietário → Planos*: os planos por faixa (Pessoal, até 3, 8, 15, 25, 50, Personalizado) aparecem **inativos e com preço zero** — defina preços e ative os que forem à venda.
2. *Empresas e contas*: cadastre o CPF do titular e as empresas; em cada uma, centros de custo, categorias próprias e metas (mensal/semanal).
3. *Usuários* e *WhatsApp*: funcionário com aprovação (e limite), empresas e centros permitidos; valide o número pelo código.
4. WhatsApp: `100 almoço`, `250 combustível`, `1500 aluguel`, `Recebi 3500 de um cliente`, `Paguei 180 de energia`; do funcionário, uma despesa acima do limite → `PENDENTES` / `APROVAR 1` pelo administrador.
5. *Resumo*: confira cada entidade (semana/mês, metas, categorias, centros de custo, recomendações).
6. *Relatórios automáticos*: escolha semanal/mensal e canal. Para testar sem esperar a segunda-feira, no Cron Jobs do cPanel crie **uma execução única** de `php artisan wsf:reports semanal` (ou peça pelo WhatsApp: `relatório`).
7. *Importar*: envie um extrato (OFX/CSV/Excel/PDF), confira a prévia e importe; reenvie o mesmo arquivo → tudo marcado como "já importada".

## Atualização 1.1.8 (número oficial do WhatsApp) — homologação

1. *Proprietário → Sistema e backups → WhatsApp oficial*: informe o número da homologação e use "testar o link".
2. Cliente → *WhatsApp*: o número aparece; cadastre um celular; no celular, "Validar pelo WhatsApp" → enviar → "validado".
3. Confira o botão "Abrir assistente financeiro no WhatsApp" (WhatsApp e Resumo) e mande `100 almoço`.
4. Sem número cadastrado: o cliente vê o aviso e nenhum link aparece.

## Atualização 1.1.9 (IA com vários fornecedores) — homologação

1. *Proprietário → Inteligência Artificial*: Groq ativo, chave, modelo `openai/gpt-oss-20b` → **Testar conexão** (deve mostrar "OK — … respondeu em … ms"). Principal = Groq.
2. *Planos e preços*: no plano de teste, "Vender também com IA" e o preço com IA (0 = grátis). Crie um plano Grátis se for usar.
3. Cadastro de cliente escolhendo "com inteligência artificial"; outro "sem IA".
4. WhatsApp (cliente com IA): "Onde posso economizar?", "Quais são meus maiores gastos?", "Compare minhas despesas dos últimos três meses", "Como melhorar a saúde financeira da minha empresa?" — números do sistema + "🤖 Orientação". Cliente sem IA: mesmas respostas, sem a orientação.
5. Centros de custo: "criar centro de custo Obra 15"; "250 combustível centro de custo Obra 15"; centro que não existe → pergunta "Despesas gerais".
6. Acompanhe consumo, erros e custo em *Inteligência Artificial*.

## Atualização 1.1.18 (contratação com pagamento antecipado) — homologação

1. Faça um backup (**Proprietário → Backups**) e atualize pelo painel com `ws-financas-1.1.18.zip` ("Pacote válido: 1.1.17 → 1.1.18"). A migração só cria 5 tabelas novas; `.env`, chaves, planos, preços e lançamentos não mudam.
2. Mantenha `BILLING_MODE=mock`, ou use o Asaas **sandbox** com chave de sandbox. Nunca use credenciais de produção na homologação.
3. Em janela anônima, pelo celular: **Assine agora → Criar minha conta (PF ou PJ) → plano mensal/anual → Ativar meu WhatsApp** (envie a mensagem com o código) **→ Ir para o pagamento**.
   - Antes de pagar, confira que `/app` volta para a contratação e que o WhatsApp só orienta o pagamento.
4. Confirme o pagamento:
   - pelo sandbox do Asaas;
   - ou com **Proprietário → Clientes → (conta) → Faturas → Baixa manual**.

   A tela muda sozinha para "Acesso liberado".
5. Roteiro completo, configurações manuais e reversão: [RELATORIO-1.1.18.md](RELATORIO-1.1.18.md), seções 3 e 4. Resultados: [RELATORIO-TESTES-1.1.18.md](RELATORIO-TESTES-1.1.18.md).

## Atualização 1.1.17 (preço por modalidade no cadastro) — homologação

1. Faça um backup (**Proprietário → Backups**) e atualize pelo painel com `ws-financas-1.1.17.zip` ("Pacote válido: 1.1.16 → 1.1.17"). Não há migração; nenhuma chave, configuração, plano, preço ou lançamento é alterado.
2. Em `/cadastro` (janela anônima), troque **Mensal ↔ Anual** e confira que cada plano, com e sem IA, mostra o preço daquela modalidade cadastrado em **Proprietário → Planos e preços**, sem recarregar, e que a linha "Valor da cobrança" acompanha.
3. Opcional (Asaas sandbox): uma conta de teste com plano anual deve gerar no Asaas assinatura **Anual** com o valor anual do painel. Roteiro completo: seção 5 de [RELATORIO-1.1.17.md](RELATORIO-1.1.17.md).

## Atualização 1.1.16 (nova identidade visual) — homologação

1. Faça um backup (**Proprietário → Backups**) e atualize pelo painel com `ws-financas-1.1.16.zip` ("Pacote válido: 1.1.15 → 1.1.16"). Não há migração; nenhuma chave, configuração, plano, preço ou lançamento é alterado.
2. Recarregue com **Ctrl+F5** e siga o roteiro da seção 7 de [RELATORIO-1.1.16.md](RELATORIO-1.1.16.md):
   - o sistema abre **claro**, mesmo com o aparelho em modo escuro;
   - o botão de tema troca para o escuro e a escolha fica salva;
   - cartões do Planejamento e do Resumo legíveis nos dois temas;
   - menu ☰ no celular e no tablet, sem rolagem lateral;
   - painel do proprietário, login, cadastro e página inicial com a nova identidade;
   - um lançamento e uma consulta, para confirmar que o funcionamento não mudou.
3. Confira a auditoria (**Verificar**) e o [CHECKLIST-PUBLICACAO-COMERCIAL.md](CHECKLIST-PUBLICACAO-COMERCIAL.md).
4. Se precisar voltar: **Atualizações → Reverter** volta à 1.1.15 (visual anterior) sem apagar dados. Para reaplicar, atualize de novo com o mesmo ZIP.

## Atualização 1.1.15 (lembretes de renovação + fim das mensagens espontâneas) — homologação

1. Faça um backup (**Proprietário → Backups**) e atualize pelo painel com `ws-financas-1.1.15.zip` ("Pacote válido: 1.1.14 → 1.1.15"). A migração só cria a tabela `whatsapp_contact_prefs`. Nenhuma chave, configuração ou lançamento é alterado.
2. Siga o roteiro da seção 7 de [RELATORIO-1.1.15.md](RELATORIO-1.1.15.md):
   - nenhuma mensagem espontânea;
   - "📌 Avisos do dia" com a resposta à primeira pergunta, uma vez por dia;
   - lembrete de renovação ("Verificar e enviar agora", com a janela aberta);
   - cancelamento ao confirmar o pagamento;
   - desativação pelo titular.
3. 🔧 Aprove na Meta o modelo de utilidade de renovação (seção 3.4 do relatório) e informe o nome em **Proprietário → Lembretes de renovação**.
4. Confira a auditoria (**Verificar**) e o [CHECKLIST-PUBLICACAO-COMERCIAL.md](CHECKLIST-PUBLICACAO-COMERCIAL.md).
5. Se precisar voltar: **Atualizações → Reverter** volta à 1.1.14 sem apagar dados. Na 1.1.14, as rotinas de alertas voltam a enviar sozinhas. Para reaplicar, atualize de novo com o mesmo ZIP.

## Atualização 1.1.14 (corretiva — homologação real pelo WhatsApp) — homologação

1. Faça um backup (**Proprietário → Backups**) e atualize pelo painel com `ws-financas-1.1.14.zip` ("Pacote válido: 1.1.13 → 1.1.14"). Não há migração; nenhuma chave, configuração ou lançamento é alterado.
2. Siga o roteiro com o WhatsApp real da seção 7 de [RELATORIO-1.1.14.md](RELATORIO-1.1.14.md): regime de caixa (energia de outubro paga em dezembro: pagas R$ 2.665, realizado R$ 1.335, previsto R$ 835), consultas com anos e datas sem criar lançamentos, duplicidade da internet, limite só de dezembro (94,44%) e regressão.
3. Confira a auditoria (**Verificar**) e o [CHECKLIST-PUBLICACAO-COMERCIAL.md](CHECKLIST-PUBLICACAO-COMERCIAL.md), incluindo as pendências externas (modelos da Meta, chave real da Groq, Asaas de produção, e-mail).
4. Se precisar voltar: **Atualizações → Reverter** (código, dados mantidos) volta à 1.1.13 sem tocar no banco. Para reaplicar, atualize de novo com o mesmo ZIP.

## Atualização 1.1.13 (corretiva — publicação comercial) — homologação

1. Faça um backup (**Proprietário → Backups**) e atualize pelo painel com `ws-financas-1.1.13.zip`. Não há migração; nenhuma chave, configuração ou lançamento é alterado.
2. Siga o roteiro com o WhatsApp real da seção 7 de [RELATORIO-1.1.13.md](RELATORIO-1.1.13.md): contas a pagar (as 3 mensagens da homologação), continuidade ("E qto sobrou agora?"), alerta imediato do orçamento (lazer 800 com 700 gastos = 87,5%) e regressão.
3. Confira a auditoria (**Verificar**) e o [CHECKLIST-PUBLICACAO-COMERCIAL.md](CHECKLIST-PUBLICACAO-COMERCIAL.md), incluindo as pendências externas (modelos da Meta, chave real da Groq, Asaas de produção, e-mail).
4. Se precisar voltar: **Atualizações → Reverter** (código, dados mantidos) volta à 1.1.12 sem tocar no banco. Para reaplicar, atualize de novo com o mesmo ZIP.

## Atualização 1.1.12 (consultor financeiro pelo WhatsApp) — homologação

1. Atualize pelo painel com `ws-financas-1.1.12.zip`.
   - A migração é aditiva. Nenhuma chave, configuração ou lançamento é alterado.
   - O backup é feito antes da troca.
2. Siga o roteiro com o WhatsApp real da seção 9 de [RELATORIO-1.1.12.md](RELATORIO-1.1.12.md):
   - defeitos da homologação;
   - listas completas;
   - linguagem informal;
   - corrigir e apagar;
   - orçamento por categoria e geral;
   - dívidas de meses anteriores e pagamento parcial;
   - metas;
   - alertas;
   - permissões.
3. No painel, abra **Planejamento**: limites, dívidas por mês, a pagar e a receber, metas, preferências e histórico de notificações.
4. Alertas fora da janela de 24 h exigem o modelo aprovado `WHATSAPP_ALERTA_TEMPLATE` ([CONFIGURACOES-1.1.12.md](CONFIGURACOES-1.1.12.md)). Sem ele, ficam como "ignorado" no histórico.
5. Se precisar voltar: **Atualizações → Reverter** (código, dados mantidos). Para reaplicar, basta atualizar de novo com o mesmo ZIP; os valores da 1.1.12 são devolvidos.

## Atualização 1.1.11 (economia desde a primeira despesa) — homologação

1. Atualize pelo painel com `ws-financas-1.1.11.zip` (sem migração; nenhuma chave, configuração ou lançamento é alterado).
2. Com o cliente de teste (10 despesas neste mês), mande pelo WhatsApp: **"Onde posso economizar?"** → "🔎 Análise preliminar", gastos por categoria, "✂️ … Reduzir 20% economizaria cerca de R$ …", "💰 Economia estimada", "📅 Projeção do mês" (ou o aviso de menos de 7 dias) e "ℹ️ Histórico curto". Com plano com IA, aparece também "🤖 Orientação".
3. Em seguida: **"me dê uma estimativa atual"** (mesma entidade, sem perguntar de novo) e **"e nesta semana?"**.
4. Períodos: "onde economizar hoje?", "como reduzir meus gastos desta semana?", "sugestões de economia de 01/12 a 05/12", "quanto gastei nos últimos 15 dias?" — nenhuma delas pode virar lançamento.
5. **"relatório mensal"** → gastos agrupados por categoria e "Gastos que se repetiram no mês"; sem lançamentos no mês anterior, mostra o mês em andamento com o aviso.
6. *Inteligência Artificial → Consumo*: as orientações aparecem como "Consultor" para o cliente.

## Atualização 1.1.10 (IA no fluxo real) — homologação

1. *Proprietário → Inteligência Artificial*: confira o aviso de clientes em plano **sem IA** (para eles a IA nunca é acionada). O cliente de teste precisa estar em plano **com IA**.
2. **Simulador do assistente** (mesma tela): escolha o cliente e envie "Hoje abasteci meu carro e paguei cento e vinte reais no Pix. Registre esse gasto." → deve mostrar **IA: acionada (regras sem certeza → IA)**, a chamada à Groq com tokens e a resposta "Despesa registrada…". Nada é gravado.
3. **WhatsApp real** (celular do cliente): mande a mesma mensagem → "✅ Despesa registrada" com Combustível, R$ 120,00 e "💳 Pagamento: Pix". Em *Inteligência Artificial → Consumo*, a chamada aparece para o cliente; em *Uso WhatsApp/IA*, o uso de IA do cliente sobe.
4. Diagnóstico: *Sistema e backups → WhatsApp — diagnóstico* (ou `storage/logs/whatsapp-AAAA-MM-DD.log`) mostra, por mensagem, `webhook.ia {"usada":true|false,"motivo":"..."}` — `plano_sem_ia`, `sem_fornecedor`, `regras` (sem custo) ou `ia`.
5. Teste também: "quanto gastei de combustível este mês?" e depois "e no mês passado?"; "Será que estou gastando demais?"; "fui ao dentista e paguei" (pede o valor) → "trezentos e cinquenta".
