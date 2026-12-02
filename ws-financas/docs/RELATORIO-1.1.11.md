# Relatório — 1.1.11: economia desde a primeira despesa · WS Finanças em Dia

Versão anterior: **1.1.10** · Nova versão: **1.1.11** · Correção pontual, **sem migração** (nenhuma tabela, chave, configuração ou lançamento é alterado).
Pacote: `dist/ws-financas-1.1.11.zip` (SHA-256 em `dist/ws-financas-1.1.11.zip.sha256`) · Log do teste ponta a ponta: `dist/e2e-1.1.11.log`.

---

## 1. Diagnóstico

Na homologação, com **10 despesas (R$ 1.950,00)** lançadas, "Onde posso economizar?" respondia *"Ainda não há despesas suficientes … para sugerir economia"*.

**Causa:** a análise de economia (`Advisor::savings`) usava **somente meses completos** e **descartava o mês em andamento**. O cliente que começou a lançar neste mês ficava com média R$ 0,00 e recebia a recusa, por mais despesas que tivesse. Isso foi reproduzido no E2E: a 1.1.10 recusa com as mesmas 10 despesas, e a 1.1.11 responde.

Problemas relacionados, encontrados na investigação e corrigidos:

| Problema | Efeito na 1.1.10 |
|---|---|
| A economia ignorava o período pedido ("hoje", "esta semana", "de 01/11 a 15/11") | Sempre a média dos meses completos |
| Períodos personalizados não existiam | "quanto gastei de 01/11 a 15/11?" e "gastos dos últimos 15 dias" viravam **lançamento de despesa** |
| "me dê uma estimativa atual" não era entendido no contexto | Resposta genérica ou nova pergunta de entidade |
| Sem IA, "Será que estou gastando demais?" | Caía em "contas a pagar" |
| "relatório mensal" de quem está começando | Mês anterior vazio |
| "relatório de dezembro" | Tratado como relatório **semanal** |
| Relatório mensal | Mostrava só as 5 maiores categorias, sem agrupar os gastos repetidos |

## 2. Correções

### 2.1 Análise de economia desde a primeira despesa
A base da análise é escolhida pelo sistema:
- **Período pedido**: os lançamentos desse período.
- **Sem período, com meses completos**: média mensal desses meses (igual à 1.1.10).
- **Sem período e sem mês completo** (cliente começando): **análise preliminar** do mês em andamento.

A resposta traz:
- despesas, receitas, saldo e comprometimento da renda;
- **gastos por categoria**, em R$ e %, com a quantidade de lançamentos;
- **reduções sugeridas** em R$ e em % das despesas: 20% nas categorias em que costuma haver espaço (alimentação, refeições, delivery, lazer, combustível, transporte, compras, assinaturas, marketing); sem elas, 10% na maior categoria;
- **economia estimada total**, em R$ e %;
- **projeção do mês** (média diária × dias do mês), só com **7 dias ou mais** de lançamentos. Antes disso, a resposta avisa que ainda não dá para projetar com segurança;
- aviso de **histórico curto** quando não há mês completo (médias e comparações entre meses ainda não confiáveis), sem deixar de orientar;
- quando o período pedido não tem despesas mas há outros lançamentos, a resposta diz isso e mostra a análise com o que existe.

Todos os números são calculados pelo sistema a partir dos lançamentos efetivos; despesas pendentes de aprovação não entram.

### 2.2 IA configurada no painel
Com plano com IA, a orientação "🤖" é escrita pela IA a partir de um resumo **agregado**: totais, categorias, reduções, economia estimada, projeção e se a análise é preliminar.

O resumo **não** leva descrições de lançamentos, nomes de entidades, documentos ou telefones. Se o texto da IA trouxer um número que o sistema não calculou, o texto é **descartado** e fica a análise por regras. A conversa livre ("Será que estou gastando demais?") também recebe essas estimativas.

O consumo continua contabilizado por cliente e por fornecedor ("Consultor" e "Conversa").

### 2.3 Períodos
- **Por nome**: hoje, ontem, esta semana, semana passada, este mês, mês passado e mês pelo nome.
- **Personalizados**: "de 01/11 a 15/11", "entre 10/11 e 20/11", "de 05/11 até hoje", "desde 10/11", "últimos 15 dias", "últimas 2 semanas". O intervalo vai até 366 dias, e a virada de ano é tratada.
- Valem para economia, maiores gastos e consultas de gastos e recebimentos.
- Perguntas com período **não viram lançamento**.

### 2.4 Continuidade da conversa
- "me dê uma estimativa atual", "e a projeção?" e "quanto daria?" continuam a conversa anterior com a análise da **mesma entidade**, sem perguntar de novo e sem gastar IA para interpretar.
- "e hoje?" e "e nesta semana?" mudam só o período.
- Uma nova pergunta de consultoria ("quais são meus maiores gastos?", "estou gastando demais?") reaproveita a entidade da conversa por 30 minutos. A entidade também pode ser trocada pelo nome ("na Loja Centro").
- O contexto é por número e só usa entidades que **aquele número** pode ver.

### 2.5 Funcionamento sem IA
Se o plano não tem IA, a IA está desligada, não há fornecedor ou o fornecedor está fora do ar, perguntas como "estou gastando demais?" e "estimativa de economia" recebem a análise por regras.

### 2.6 Relatório mensal agrupado
- No relatório **mensal**: **todas** as categorias agrupadas, com valor, % e quantidade de lançamentos, mais a seção **"Gastos que se repetiram no mês"** (ex.: "Almoço — 3× — R$ 300,00").
- "relatório do mês" e "relatório de dezembro" mostram o mês citado.
- Se o período anterior não tem lançamentos, o relatório mostra o período em andamento, com aviso.
- O relatório semanal continua igual.

## 3. Segurança, isolamento e privacidade
- Clientes, CPF e CNPJs continuam isolados: a análise é sempre de uma entidade visível para o número ou usuário. O funcionário restrito a uma filial não vê nem cita as demais. Isso está coberto pelo teste `test_isolamento_entre_clientes_e_entidades`.
- Permissões e aprovações continuam como antes: despesas pendentes não entram nos totais.
- A IA recebe só agregados, sem descrições nem nomes; isso é verificado nos testes e no E2E.
- Chaves de IA, configurações da plataforma, lançamentos e auditoria ficaram **idênticos** após atualizar, reverter e reaplicar (impressões digitais no E2E).

## 4. Testes

### 4.1 Suíte automatizada — 4 bancos
| Banco | Resultado |
|---|---|
| SQLite | 182 testes: 178 ok, 4 pulados (específicos de MySQL) |
| MariaDB | 182 testes: 181 ok, 1 pulado |
| MySQL 8 | 182 testes: 181 ok, 1 pulado |
| Percona 5.7 (igual à HostGator) | 182 testes: 181 ok, 1 pulado |

Testes novos:

**`EconomiaPreliminarTest`** (8 testes, fluxo real webhook → regras → IA via HTTP simulado):
- as 10 despesas de R$ 1.950,00 sem histórico geram análise preliminar com economia estimada de R$ 190,00 (9,7%), projeção de R$ 6.045,00 e aviso de histórico curto, sem IA;
- uma única despesa já gera orientação, com aviso de que a projeção ainda não é confiável;
- os períodos hoje, semana, personalizado e mês sem despesas são respeitados, e perguntas com período não viram lançamento;
- com IA: orientação personalizada só com números do sistema e sem descrições nem nomes; continuidade ("me dê uma estimativa atual", "e nesta semana?", maiores gastos, conversa depois do relatório); número inventado descartado; consumo contado só para o cliente;
- sem IA e com o fornecedor fora do ar, as regras continuam orientando;
- isolamento entre clientes, entidades e funcionário restrito;
- relatório mensal agrupado, mês pelo nome e período em andamento.

**`PeriodoPersonalizadoTest`** (3 testes):
- os períodos personalizados, incluindo virada de ano e data inválida;
- os lançamentos continuam iguais;
- economia com período e relatório por mês.

**Regressão:** todos os testes anteriores (WhatsApp, IA, Asaas, auditoria, backups, atualização e reversão, importação, aprovações, planos, segurança) passaram sem alteração.

### 4.2 Ponta a ponta — `dist/e2e-1.1.11.log`
Ambiente: Apache + Percona 5.7, atualização pelo painel, mensagens pelo webhook assinado e IA chamada por HTTP (simulador local da API Groq, porque este ambiente não tem internet).

| Etapa | Resultado |
|---|---|
| Entidade nova, sem histórico, com as 10 despesas (R$ 1.950,00) | Criada |
| **1.1.10**: "Onde posso economizar?" | ❌ "Ainda não há despesas suficientes…" (defeito reproduzido) |
| Atualização 1.1.10 → 1.1.11 pelo painel | Concluída, sem migração; auditoria 309/309 idêntica; **chaves e configurações inalteradas; lançamentos inalterados** |
| **1.1.11**: mesma pergunta | ✅ Análise preliminar, categorias, reduções, **economia estimada R$ 190,00 (9,7%)**, aviso de projeção (menos de 7 dias) e de histórico curto, "🤖 Orientação" |
| Enviado à IA | Totais, economia estimada e "preliminar"; **sem** descrições e **sem** nome da entidade |
| "me dê uma estimativa atual" / "e hoje?" / "quais são meus maiores gastos?" | Mesma entidade, sem perguntar de novo |
| "quanto gastei nos últimos 15 dias?" / "de 01/11 a 30/11?" | Respondidas; **nenhum lançamento criado** (32/32) |
| "relatório mensal empresa Nova" | Gastos agrupados por categoria, "Almoço — 3× — R$ 300,00", mês em andamento com aviso |
| "Será que estou gastando demais?" (após o relatório) | Conversa com a IA na mesma entidade |
| Consumo | 4 orientações registradas para o cliente (Groq) |
| Auditoria | Íntegra; registros anteriores idênticos; chaves e lançamentos inalterados |
| Reversão 1.1.11 → 1.1.10 e reaplicação | OK; backup verificado; na 1.1.10 volta o comportamento antigo; na 1.1.11 reaplicada a análise volta; auditoria íntegra; chaves inalteradas |

## 5. Como validar na homologação
1. Painel → Atualizações → enviar `ws-financas-1.1.11.zip` (confira o SHA-256) → aplicar. Não há migração.
2. Pelo WhatsApp do cliente com as 10 despesas: **"Onde posso economizar?"** → análise preliminar com economia estimada e "🤖 Orientação".
3. **"me dê uma estimativa atual"**, **"e nesta semana?"**, **"quais são meus maiores gastos?"**: sem perguntar a entidade de novo.
4. **"onde economizar hoje?"**, **"sugestões de economia de 01/12 a 05/12"**, **"quanto gastei nos últimos 15 dias?"**: nenhuma pode virar lançamento.
5. **"relatório mensal"**: gastos agrupados por categoria e repetidos.
6. Painel → Inteligência Artificial → Consumo: o uso aparece como "Consultor" para o cliente.

## 6. Pendências e observações
- A projeção do mês só aparece com 7 dias ou mais de lançamentos no mês. Antes disso, o sistema informa e continua orientando.
- As reduções (20% e 10%) são **estimativas** baseadas nos lançamentos do cliente; o texto diz "cerca de" e "estimativa" e não promete economia garantida.
- As consultas de gastos sem entidade citada continuam somando **todas as empresas** visíveis (comportamento anterior, mantido).
- Continuam valendo as pendências para produção do relatório 1.1.10: cobrança da Meta (código 10), instância e webhook de produção, Asaas produção, fornecedor de IA secundário, revisão da política de privacidade e demais itens.

## 7. Reversão
Painel → Atualizações → **Reverter** volta à 1.1.10 com o backup automático (testado no E2E). Sem migração, nada no banco é alterado.
