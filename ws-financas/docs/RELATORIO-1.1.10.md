# Relatório — 1.1.10: correção da integração da IA no fluxo real do WhatsApp · WS Finanças em Dia

Versão anterior em homologação: **1.1.9** · Nova versão: **1.1.10** · Atualização **sem migração** de banco (nenhuma tabela alterada).
Pacote: `dist/ws-financas-1.1.10.zip` (SHA-256 em `dist/ws-financas-1.1.10.zip.sha256`) · Log do teste ponta a ponta: `dist/e2e-1.1.10.log`.

---

## 1. Diagnóstico: por que a IA ficava em zero

Mensagem do teste real: *"Hoje abasteci meu carro e paguei cento e vinte reais no Pix. Registre esse gasto."*

| # | Causa encontrada | Efeito |
|---|---|---|
| 1 | A IA só era chamada quando as regras devolviam **"desconhecido"**. Qualquer palavra conhecida ("paguei") fazia as regras "acharem" que entenderam. | A IA nunca era acionada em frases naturais, só em mensagens totalmente estranhas. |
| 2 | "paguei" levava direto à intenção **pagar conta existente**, mesmo com "Registre esse gasto". | Gasto novo tratado como baixa de conta. |
| 3 | Valores **por extenso** ("cento e vinte reais") não eram lidos. | Sem valor → "pagar" sem conta → resposta errada, e ainda sem IA. |
| 4 | Não havia **grau de certeza** das regras: o sistema não sabia quando "duvidar" de si mesmo. | Nenhum ponto de decisão regras × IA. |
| 5 | Se o plano do cliente for **sem IA** (ou a IA estiver desligada, ou sem fornecedor ativo), o motivo não aparecia em lugar nenhum. | Impossível saber, pelo painel, por que a IA não foi usada. |

Contabilização (tokens, custo por cliente e por fornecedor) **já estava correta** na 1.1.9 — o contador estava em zero porque a IA simplesmente não era chamada. Na 1.1.10 há um único ponto de contagem (`AiInterpreter::call`), comprovado nos testes e no E2E.

## 2. Correções efetuadas

### 2.1 Leitura do português sem IA (custo zero) — `PtText` (novo)
- Valores por extenso: "cento e vinte" → 120; "dois mil e quinhentos" → 2.500; "um milhão"; "vinte e cinco reais e cinquenta centavos" → 25,50; "trinta e nove e noventa" → 39,90.
- Proteções: "dois cafés", "um cliente" não viram valor; em "5 mil" o "mil" é do algarismo.
- Erros de digitação e abreviações: pguei, gastey, resebi, comprey, hj, onti, 120 conto, 50 pila, 30 rs, gasosa, conbustivel…
- Forma de pagamento reconhecida e retirada da descrição: Pix, cartão de crédito/débito, dinheiro, boleto, transferência/TED. Aparece na resposta ("💳 Pagamento: Pix") e é guardada nos detalhes do lançamento.

### 2.2 Decisão regras × IA — `MessageInterpreter` e `Assistant`
- As regras agora informam **certeza** (alta/baixa). Certeza baixa quando: valor veio por extenso, frase longa (> 9 palavras), "paguei" sem conta clara, sem valor, valor ambíguo, ou consulta genérica.
- **Comandos simples continuam só nas regras** (sim, não, números de lista, ajuda, desfazer, corrigir, pendentes, aprovar, rejeitar, criar centro de custo, relatório, "100 almoço", "qual meu saldo?"…): **0 chamadas à IA**.
- Certeza baixa ou intenção desconhecida → **IA é chamada** com o histórico curto, as empresas autorizadas e os centros de custo do cliente.
- **Gasto novo × pagamento de conta**: "Registre esse gasto", "abasteci", "comprei"… = despesa nova; "paguei a conta de luz" = baixa de conta existente (busca por conta em aberto). Se não houver conta, o sistema pergunta em vez de errar.
- **A IA não inventa valores**: o valor da IA só é aceito se o próprio sistema o encontrou no texto. Regras e IA concordam (mesmo tipo e valor) → lança direto com opção DESFAZER; discordam → pede confirmação SIM/NÃO.
- **Esclarecimentos**: falta valor → pergunta o valor (aceita "trezentos e cinquenta"); falta empresa → lista as empresas; falta centro de custo → lista os centros + "Despesas gerais"; dúvida da IA → pergunta de esclarecimento.
- **Contexto da conversa** (30 min, por número): perguntas como "e no mês passado?" reaproveitam a última consulta.
- **Conversa natural e economia personalizada**: "Será que estou gastando demais?" → a IA responde com **totais calculados pelo sistema** (meses, categorias, contas vencidas, metas, recorrentes). Todo número da resposta é conferido contra esses dados (`Advisor::numbersAllowed`); se aparecer valor que o sistema não calculou, a resposta da IA é descartada e vai a análise do próprio sistema.
- Todos os cálculos continuam no sistema; a IA nunca grava, altera ou apaga lançamentos.

### 2.3 Painel do proprietário — Inteligência Artificial
- **Simulador do assistente**: escolhe o cliente, digita a mensagem e vê o fluxo real (regras → IA → resposta), com o motivo ("regras sem certeza → IA", "plano sem IA", "IA desligada", "sem fornecedor") e a chamada feita. Roda em transação desfeita: **nada é gravado**.
- Aviso de **clientes cujo plano não inclui IA** (motivo mais comum de "IA em zero").
- **Diagnóstico por mensagem** no log do webhook: `{"usada":true|false,"motivo":"ia|regras|plano_sem_ia|ia_desligada|sem_fornecedor"}` — sem conteúdo da mensagem.
- Novas funcionalidades no consumo: "Conversa e análises" e "Simulador do painel".

### 2.4 Fornecedores
Groq, OpenAI, Google Gemini, Anthropic Claude e DeepSeek mantidos, com principal + secundário, pausa automática em falhas/limite (429), tempo limite e registro de uso por cliente e fornecedor (tokens e custo). Nenhuma mudança na configuração já salva.

## 3. Segurança, isolamento e LGPD
- Isolamento entre clientes/empresas mantido: a IA recebe só as empresas que **aquele usuário** pode ver; se sugerir uma empresa não autorizada, a sugestão é descartada.
- Funcionários continuam sujeitos às permissões e às aprovações de despesa.
- **Minimização de dados enviados ao fornecedor**:
  - telefone, e-mail, CPF/CNPJ e números longos mascarados antes do envio (`AiPrivacy`);
  - pessoa física enviada como "Pessoal" (sem nome);
  - na conversa, só **totais agregados** e o tipo de entidade — sem descrições de lançamentos e sem o nome da empresa;
  - histórico enviado à IA: só as mensagens do cliente e um **resumo neutro** do assunto ("respondeu: saldo · neste mês") — nunca o texto das respostas (falha encontrada e corrigida durante os testes, ver item 5).
- Os registros de uso guardam só números (tokens, custo, tempo, status) — nunca o conteúdo.
- Chaves continuam cifradas e mascaradas no painel (••••AbCd). O desvio de endereço do fornecedor (`WSF_IA_URL_GROQ`, usado só no teste) é **ignorado em produção**.
- Auditoria, WhatsApp, Asaas, backups e banco: sem alteração de mecanismo.

## 4. Testes realizados

### 4.1 Suíte automatizada — 4 bancos
| Banco | Resultado |
|---|---|
| SQLite | 167 testes: 163 ok, 4 pulados (específicos de MySQL) |
| MariaDB | 167 testes: 166 ok, 1 pulado |
| MySQL 8 | 167 testes: 166 ok, 1 pulado |
| Percona 5.7 (igual à HostGator) | 167 testes: 166 ok, 1 pulado |

Mais 4 testes unitários novos (`PtTextTest`, sem banco), também aprovados. **Total: 171.**

Novos testes de integração (`IaFluxoRealTest`, 10 testes) usam o **`AiGateway` real** com respostas HTTP simuladas — não apenas o teste de conexão:
1. A mensagem do teste real aciona a IA, vira **despesa** de R$ 120,00 paga via Pix, e o uso é contado para o cliente e o fornecedor (tokens e custo).
2. A mesma mensagem com plano **sem IA**: as regras sozinhas já leem "cento e vinte reais" e registram o gasto; motivo `plano_sem_ia` registrado, nada contado.
3. Comandos simples: zero chamadas à IA.
4. Gasto novo × pagamento de conta existente ("paguei a conta de luz" dá baixa na conta em aberto).
5. Pergunta complementar ("e no mês passado?") usa o contexto, sem IA.
6. Conversa natural com os totais do sistema; resposta da IA com número inventado é descartada.
7. Esclarecimento e valor perguntado quando falta.
8. Fornecedor principal fora (429) → secundário assume no fluxo real; uso contado no secundário.
9. Funcionário restrito: a IA só recebe as empresas autorizadas; o histórico não leva o texto das respostas; o contexto é separado por número.
10. Simulador do painel aciona a IA e não grava nada.

Em `WhatsAppIntegrationTest`, novo teste: regras sem certeza acionam a IA; concordância → lança com DESFAZER; discordância → confirmação SIM/NÃO; valor da IA que não está no texto é recusado.

Regressão: todos os testes anteriores (WhatsApp, Asaas, auditoria v1/v2, backup, atualização/rollback, importação, aprovações, planos, segurança) passaram sem alteração de comportamento.

### 4.2 Ponta a ponta (Apache + Percona 5.7, atualização pelo painel) — `dist/e2e-1.1.10.log`
Webhook do WhatsApp **assinado** como a Meta envia → regras → IA chamada **por HTTP** (simulador local da API Groq, porque este ambiente não tem internet) → resposta gravada.

| Etapa | Resultado |
|---|---|
| Atualização 1.1.9 → 1.1.10 pelo painel | Concluída, sem migração; 255/255 registros de auditoria idênticos; lançamentos inalterados |
| Chave Groq no painel + testar conexão | OK; chave mascarada; requisição com Bearer, modelo openai/gpt-oss-20b |
| **Mensagem do teste real** | **IA acionada (1 chamada)** → centro de custo perguntado → **Despesa R$ 120,00 · Combustível · Abastecimento do carro · Pix · Veículos · paga** |
| Conteúdo enviado à IA | Mensagem do cliente, sem telefone; `reasoning_effort=low`; resposta em JSON estruturado |
| Consumo | Registrado: groq · interpretar · 310+72 tokens · cliente Grupo E2E; contador do cliente atualizado |
| Diagnóstico do webhook | `{"usada":true,"motivo":"ia"}` |
| "100 almoço", "qual meu saldo?", "quanto gastei de combustível este mês?", "e no mês passado?" | **0 chamadas à IA**, respostas corretas, contexto funcionando |
| "Será que estou gastando demais?" | IA acionada → empresa perguntada → resposta da IA com base nos totais; **sem descrições, sem nome da empresa, sem texto de respostas anteriores** no envio |
| "fui ao dentista… registra pra mim" → "trezentos e cinquenta" → centro → SIM | Valor perguntado e lido por extenso; **Despesa R$ 350,00 · Saúde** registrada |
| Simulador do painel | IA acionada, motivo exibido; **21/21 lançamentos — nada gravado** |
| Auditoria | Íntegra (268 registros); anteriores 255/255 idênticos |
| Reversão 1.1.10 → 1.1.9 e reaplicação | OK; backup verificado; auditoria íntegra (279) |

Observação: no roteiro, "100 almoço" caiu na proteção contra lançamento repetido porque o mesmo lançamento já existia de uma rodada anterior no mesmo dia — comportamento correto.

## 5. Falhas encontradas durante os testes (e corrigidas)
| Falha | Correção |
|---|---|
| A mensagem real virava "pagar conta" sem valor e sem IA | Valores por extenso, gasto novo × pagamento, grau de certeza e decisão regras × IA |
| "Gastei 5 mil" virava valor errado (o "mil" era convertido de novo) | O "mil" depois de algarismo fica com o algarismo |
| "trinta e nove e noventa" virava 129 | Leitura de reais e centavos (39,90) |
| A retirada de datas tirava os acentos da descrição ("Almoco") | Retirada preservando acentos |
| A IA sugeria empresa não autorizada para o funcionário, e o sistema perguntava a empresa | Sugestão fora das empresas autorizadas é descartada |
| **Privacidade**: o histórico enviado à IA levava o texto das respostas (descrições de lançamentos, nomes de empresas) — encontrado no E2E | Histórico só com as mensagens do cliente + resumo neutro do assunto |
| A verificação de "IA disponível" vinha antes da do plano | Ordem: plano → IA ligada → fornecedor |

## 6. Como validar na homologação (após instalar)
1. Painel → Atualizações → enviar `ws-financas-1.1.10.zip` (confira o SHA-256) → aplicar. Sem migração.
2. Painel → Inteligência Artificial: confirme a chave Groq e clique **Testar conexão**.
3. Confira que o plano do cliente de teste é **"com IA"** (o painel mostra o aviso se não for).
4. **Simulador** (mesma tela): cliente de teste + a mensagem do teste real → deve mostrar "IA: acionada (regras sem certeza → IA)" e a chamada à Groq.
5. **WhatsApp real**: envie a mesma mensagem do número autorizado → deve responder com a despesa de R$ 120,00 via Pix (ou perguntar o centro de custo/empresa, se houver mais de um).
6. Painel → Inteligência Artificial → Consumo: o uso deve aparecer para o cliente, com tokens.
7. Log do WhatsApp (diagnóstico): linha `webhook.ia` com `"usada":true,"motivo":"ia"`.
8. Comandos simples ("qual meu saldo?") não devem gerar consumo.

**A integração só deve ser considerada aprovada com os passos 4 a 7**, não apenas com o teste de conexão.

## 7. Pendências para produção
1. **Plano dos clientes**: só clientes em plano **com IA** usam a IA; confira os planos e preços com/sem IA.
2. **WhatsApp/Meta**: resolver o erro de envio da conta (código 10 "Paid Message Account" / 131042 — forma de pagamento da conta do WhatsApp Business no Gerenciador da Meta). Sem isso, as respostas não chegam ao cliente, mesmo com a IA funcionando.
3. Instância de produção separada, com seu próprio webhook, número e configurações (homologação ≠ produção).
4. Asaas em modo produção (chave e webhook de produção).
5. Trocar a senha do e-mail Titan que circulou durante os testes.
6. E-mail de suporte e razão social definitivos (rodapé, política de privacidade).
7. Revisão jurídica da Política de Privacidade (menciona o uso de fornecedores de IA).
8. Nome de exibição e verificação da empresa na Meta.
9. **Limites da Groq gratuita** (erro 429 em picos): configurar um **fornecedor secundário** no painel (ex.: OpenAI ou Gemini) para assumir automaticamente.
10. Validar na homologação os passos do item 6 com a **Groq real** (aqui foi usado um simulador da API, porque este ambiente não tem acesso à internet).

## 8. Reversão
Painel → Atualizações → **Reverter** volta para a 1.1.9 com o backup automático (testado no E2E). Como não há migração, a reversão não mexe no banco.
