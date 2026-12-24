# Banco de dados

**Produção: MySQL 5.7.8+ / MariaDB 10.3+ (HostGator).** Também compatível com PostgreSQL 13+ (VPS).
Charset `utf8mb4_unicode_ci`. Chaves primárias **ULID** (`char(26)`), datas `DATETIME` em UTC
(sem o limite de 2038 do `TIMESTAMP`; exibição no fuso da filial), valores monetários em
**centavos (bigint)**, exclusão lógica (`deleted_at`) em cadastros e **nunca** exclusão física de
dados clínicos.

### Técnicas portáveis de integridade

| Necessidade | PostgreSQL puro | Solução portável adotada |
|---|---|---|
| Único apenas entre não excluídos | índice parcial | coluna gerada `CASE WHEN deleted_at IS NULL THEN … END` + `UNIQUE` (NULLs não colidem) |
| E-mail único sem diferenciar maiúsculas | índice em `lower(email)` | coluna gerada `active_email = lower(email)` + `UNIQUE` |
| Um único "empresa toda" por usuário/perfil | `UNIQUE NULLS NOT DISTINCT` | coluna gerada `branch_key = COALESCE(branch_id,'*')` |
| Mesma empresa entre tabelas | FK composta | FK composta (InnoDB suporta) |
| Auditoria imutável | trigger | cadeia HMAC (sempre) + trigger quando houver privilégio |
| Sem dupla marcação na agenda (Fase 4) | exclusion constraint | índice único (médico, início do slot, ativo) + `SELECT … FOR UPDATE` na grade do dia |

Observação MariaDB: colunas `CHAR` não podem ser usadas diretamente em colunas geradas — por isso
as expressões usam `RTRIM(coluna)`.

## Tabelas implementadas (Fases 1–2)

| Tabela | Descrição | Integridade |
|---|---|---|
| `saas_plans` | Planos comerciais: preços, trial, `limits` (JSONB: max_users, max_branches, max_doctors, storage_mb, ai_enabled, whatsapp_enabled) | `code` único |
| `companies` | Empresa cliente (tenant): razão social, CNPJ, slug, status (`trial/active/suspended/cancelled`), plano, `settings` JSONB | CHECK de status; CNPJ único entre ativas (índice parcial) |
| `branches` | Matriz e filiais | `UNIQUE(company_id, code)`; **uma matriz por empresa** (índice parcial); `UNIQUE(company_id, id)` alvo de FKs compostas |
| `users` | Equipe e Super Admin. Segredo 2FA e códigos de recuperação criptografados; controle de bloqueio | CHECK: super admin ⇔ `company_id IS NULL`; e-mail único case-insensitive (`lower(email)`) |
| `permissions` | Catálogo global sincronizado de `config/permissions.php` | `key` único; `scope` tenant/platform |
| `roles` | Perfis por empresa (`is_system`, `is_locked`) | `UNIQUE(company_id, key)` |
| `role_permission` | N:N perfil × permissão | PK composta |
| `user_role_assignments` | Usuário × perfil × filial (NULL = empresa toda) | **FKs compostas** `(company_id, user_id/role_id/branch_id)`; `UNIQUE NULLS NOT DISTINCT (user_id, role_id, branch_id)` |
| `audit_logs` | Trilha de auditoria (`prev_hash`, `hash` HMAC) | cadeia criptográfica por empresa; trigger de bloqueio quando o banco permitir; sem FKs |
| `audit_chain_heads` | Topo da cadeia por empresa (lock serializa as inserções) | PK `scope` |
| `personal_access_tokens` | Tokens de API (Sanctum) com `expires_at` | token hash único |
| `sessions`, `cache`, `jobs`, `failed_jobs`, `job_batches`, `password_reset_tokens` | Infraestrutura | |

### Fase 3 — cadastros clínicos

| Tabela | Descrição | Integridade |
|---|---|---|
| `company_sequences` | Sequências por empresa (nº de prontuário) | PK `(company_id, name)`; incremento sob `SELECT … FOR UPDATE` |
| `specialties` | Especialidades da clínica (padrões criados no provisionamento) | `UNIQUE(company_id, name)` |
| `doctors` | Médicos: CRM/UF, CPF, contato, apresentação, vínculo opcional com `users` | CRM/UF único por empresa entre não excluídos; um usuário ↔ no máximo um médico; FK composta para `users` |
| `doctor_specialty` | Médico × especialidade (+ RQE) | FKs compostas (mesma empresa) |
| `doctor_branch` | Unidades onde o médico atende | FKs compostas |
| `patients` | Paciente: nº de prontuário, nome civil/social, CPF, RG, CNS, nascimento, sexo, identidade de gênero, mãe, contatos, endereço, `search_name` normalizado, status, anonimização | CPF único por empresa entre não excluídos (NULL permitido); `UNIQUE(company_id, record_number)`; sem exclusão física |
| `patient_contacts` | Responsável legal / emergência / outros | FK composta; CHECK de tipo |
| `patient_insurances` | Carteirinhas (convênio, plano, número, validade, principal) — `insurance_company_id` será ligado na Fase 9 | FK composta |
| `patient_consents` | Consentimentos LGPD (finalidade, versão do termo, canal, quem registrou, IP) — cada concessão/revogação é um novo registro imutável | FK composta |

Índices: `audit_logs(company_id, created_at)`, `(company_id, auditable_type, auditable_id)`,
`(company_id, user_id, created_at)`, `(action, created_at)`; `users(company_id, status)`.

### Fase 4 — agenda e fila

| Tabela | Descrição | Integridade |
|---|---|---|
| `rooms` | Salas/consultórios por unidade (especialidade/médico preferencial, equipamentos, situação) | `UNIQUE(branch_id, name, number)`; FKs compostas |
| `doctor_services` | Tipos de atendimento do médico (consulta, retorno, teleconsulta…), duração, **valor particular**, aceita particular/convênio | `UNIQUE(doctor_id, name)` |
| `schedule_templates` | Grade: um registro por período semanal (dia, início/fim no fuso da unidade, duração do horário, **limite de pacientes do período**, **encaixes**, sala, especialidade do período, vigência) | CHECK fim > início; sobreposição do mesmo médico (em qualquer unidade) bloqueada no serviço |
| `schedule_blocks` | Férias, congressos, manutenção — do médico ou da unidade inteira | CHECK fim > início |
| `holidays` | Feriados da empresa ou de uma unidade | |
| `appointments` | Agendamentos: protocolo (AGaa000000), início/fim (UTC), status, encaixe, canal, pagador, carteirinha, **valor no momento do agendamento**, chave de idempotência, marcos (confirmação, chegada, início, término, cancelamento + motivo) | **índice único (médico, início) somente para agendamentos ativos não-encaixe** (coluna gerada `holds_slot`); `UNIQUE(company_id, protocol)`; `UNIQUE(company_id, idempotency_key)`; CHECK de status |
| `queue_tickets` | Senhas: tipo/prefixo, número sequencial **por unidade/dia/tipo**, prioridade, status, sala/médico, marcos de chegada/chamada/início/fim | `UNIQUE(branch_id, service_date, prefix, number)` |
| `queue_calls` | Histórico de chamadas exibido no painel (código, **nome reduzido**, sala, médico) | |
| `doctors.daily_limit` | Limite diário de pacientes do médico (todas as unidades) | |

**Anti-dupla-marcação (camadas):** (1) o motor de disponibilidade só oferece horários realmente livres;
(2) a reserva roda em transação com `SELECT … FOR UPDATE` na linha do médico, revalidando horário,
limite do período, limite diário e encaixes; (3) o índice único do banco impede dois agendamentos ativos
no mesmo início. Testado com processos paralelos reais (`ConcurrentBookingTest`).

### Fase 5 — prontuário e bases clínicas

| Tabela | Descrição | Integridade |
|---|---|---|
| `cid_codes` | CID-10 global (código, descrição, restrição de sexo, versão, `is_sample`) | `UNIQUE(version, code)` |
| `cid_favorites` | Favoritos de CID por usuário | `UNIQUE(user_id, cid_code_id)` |
| `medications` | `company_id` NULL = base global (somente leitura para clínicas); preenchido = cadastro da clínica. Princípio ativo, apresentação, concentração, via, posologia padrão, **tipo de controle** (none, antimicrobial, A1–C5) | escopo "global ou própria empresa" |
| `patient_allergies` | Substância, reação, gravidade, situação (inativar mantém o histórico) | FKs compostas |
| `triages` | Sinais vitais, risco, queixa; **imutável** | triggers de bloqueio (quando permitido) |
| `encounters` | Atendimento: médico, paciente, agendamento (opcional), status `draft/finalized`, rascunho JSON + **revisão** (autosave otimista), versão vigente | `UNIQUE(company_id, appointment_id)` |
| `encounter_versions` | Versões **imutáveis** (original/adendo): conteúdo, diagnósticos, justificativa, autor, `prev_hash` + `hash` (HMAC-SHA256 encadeado) | `UNIQUE(encounter_id, version)`; triggers de bloqueio |
| `encounter_diagnoses` | Diagnósticos por versão com **cópia** de código e descrição (relatórios) | imutável |

**Imutabilidade em camadas:** (1) a aplicação recusa alterar/excluir versões; (2) triggers no banco
(PostgreSQL sempre; MySQL/MariaDB quando o usuário tem privilégio — na HostGator geralmente não);
(3) cadeia HMAC verificada a cada visualização — qualquer alteração direta no banco aparece como
"FALHA DE INTEGRIDADE" na tela e em `integrity.ok=false` na API.

### Fase 6 — documentos e anexos

| Tabela | Descrição | Integridade |
|---|---|---|
| `medical_documents` | Receitas, controle especial, registro de notificação, atestados, exames, relatórios. Conteúdo JSON com **cabeçalho congelado** (clínica, médico/CRM/RQE, paciente) no momento da emissão; número sequencial; grupo (emitidos juntos); validade; situação; impressões; campos de assinatura ICP-Brasil | `UNIQUE(company_id, number)`, `UNIQUE(verification_code)`; CHECK de tipo/situação; **imutável** (só situação, contadores e assinatura mudam); selo HMAC `content_hash` |
| `patient_files` | Anexos (PDF/imagens) em disco privado: categoria, título, nome original, tipo detectado, tamanho, SHA-256, situação `active/archived` | nunca excluído; limite `storage_mb` do plano |

### Fase 7 — financeiro

| Tabela | Descrição | Integridade |
|---|---|---|
| `financial_categories` | Plano de contas (receita/despesa) | `UNIQUE(company_id, type, name)` |
| `receivables` | Contas a receber: origem (agendamento/manual/online), valor, desconto, recebido, vencimento, situação | CHECK `desconto + recebido ≤ valor`; `UNIQUE(company_id, appointment_id)` (uma cobrança por consulta) |
| `payables` | Contas a pagar com parcelamento (`installment_group`, `installment/installments`) | CHECK `pago ≤ valor` |
| `cash_sessions` | Caixa do operador: abertura, fundo de troco, esperado × declarado por forma, diferença, conferência | **um caixa aberto por operador** (coluna gerada `open_user` + índice único) |
| `financial_transactions` | **Livro imutável**: direção, tipo (recebimento, pagamento, sangria, suprimento, estorno), forma, valor, vínculos, NSU, campos do gateway (Fase 8) | `UNIQUE(reversal_of)` (um estorno por lançamento); trigger bloqueia UPDATE/DELETE quando o banco permite |

### Fase 8 — pagamentos online e split

| Tabela | Descrição | Integridade |
|---|---|---|
| `payment_gateways` | Gateway da clínica: provedor, modo (mock/sandbox/produção), credenciais e token de webhook **criptografados** | `UNIQUE(company_id, provider, mode)`; CHECK de provedor/modo |
| `payment_customers` | Cliente do paciente no gateway (ex.: `cus_…` do ASAAS) | `UNIQUE(gateway_id, patient_id)` |
| `payment_charges` | Cobrança: valor, forma, situação, ID no gateway, link, PIX, token público, pago/líquido, recebimento lançado, snapshot do split, motivo de revisão | `UNIQUE(company_id, idempotency_key)`, `UNIQUE(gateway_id, provider_charge_id)`, `UNIQUE(public_token)` |
| `payment_webhook_events` | Avisos recebidos (sem dados do pagador) | **`UNIQUE(provider, provider_event_id)`** — webhook idempotente |
| `split_rules` | Regra de repasse por médico (percentual em centésimos de % ou valor fixo), tipo de atendimento e pagador | CHECK percentual ≤ 100% |
| `payment_splits` | Parte do médico por recebimento: nativo (já liquidado) ou interno (a repassar), conta a pagar do fechamento | `UNIQUE(transaction_id, doctor_id)` |
| `doctors.asaas_wallet_id` | Carteira ASAAS do médico (split nativo) | |
| `doctors.cielo_subordinate_id` | ID de subordinado (SubordinateMerchantId) do médico no split Cielo | 8.1 |
| `payment_splits.source` | Origem do split nativo: `asaas`, `cielo_api`, `cielo_terminal` | 8.1 |
| `payment_gateways.provider` | + `cielo_api` (API E-commerce com split) | 8.1 |
| `financial_transactions.kind` | + `fee` (tarifa do gateway) | |

### Fase 9 — convênios e faturamento TISS

| Tabela | Descrição | Integridade |
|---|---|---|
| `insurers` | Convênio: registro ANS, CNPJ, código do prestador, versão TISS, prazo de pagamento | `UNIQUE(company_id, name)`; nunca excluído |
| `insurance_plans` | Planos do convênio | `UNIQUE(insurer_id, name)` |
| `insurer_doctor` | Médicos credenciados (vazio = todos) | PK `(insurer_id, doctor_id)` |
| `procedures` | Procedimentos TUSS (tabela 22) ou próprios | `UNIQUE(company_id, table_code, code)`; CHECK de tabela/tipo |
| `insurance_price_tables` / `insurance_price_items` | Tabela de valores (geral ou por plano, com vigência) e valor por procedimento, autorização prévia e coparticipação | `UNIQUE(price_table_id, procedure_id)`; CHECK valor > 0 e % ≤ 100 |
| `insurance_authorizations` | Autorização prévia: senha, nº guia operadora, validade, negativa | CHECK de situação |
| `insurance_guides` | Guia (consulta/SP-SADT) com **cópia** de carteirinha, CBO e dados TISS; valores pago/glosa; situação da glosa | `UNIQUE(company_id, number)`, **`UNIQUE(company_id, appointment_id)`** (uma guia por atendimento), CHECK pago + glosa ≤ total; imutável após faturar |
| `insurance_guide_items` | Procedimentos da guia (cópia de código/descrição/valor) | CHECK total = unitário × qtde |
| `insurance_batches` | Lote: nº sequencial, tipo, competência, XML TISS (imutável), hash, validação, protocolo, conta a receber | `UNIQUE(company_id, number)`, CHECK pago + glosa ≤ total |
| `patient_insurances` | + `insurer_id`, `plan_id`, `is_active` | FKs compostas para convênio/plano |
| `doctor_services.procedure_id` · `branches.cnes` · `split_rules.insurer_id` · `receivables.insurance_guide_id` | procedimento faturado · CNES · repasse por convênio · cobrança particular do atendimento misto | CHECK regra de convênio só com pagador "convênio" |

### Fase 10 — portal do paciente

| Tabela | Descrição | Integridade |
|---|---|---|
| `patient_accounts` | Acesso do paciente ao portal: e-mail (login alternativo ao CPF), senha (Argon2id), situação, bloqueio por tentativas, último acesso | `UNIQUE(company_id, patient_id)`, `UNIQUE(company_id, email)`; CHECK de situação |
| `patient_account_tokens` | Links de ativação/redefinição: **somente o SHA-256** do token, expiração, uso único | `UNIQUE(token_hash)` |
| `patient_files.visible_to_patient` | Arquivo liberado no portal (padrão: não) | |

### Fase 11 — WhatsApp e notificações

| Tabela | Descrição | Integridade |
|---|---|---|
| `messaging_channels` | Número de WhatsApp da clínica: provedor (meta/mock), modo, Phone Number ID, credenciais e token de verificação **criptografados**, modelos por finalidade | `UNIQUE(phone_number_id)`; CHECK provedor/modo |
| `message_threads` | Conversa por telefone: paciente identificado, janela de 24 h, não lidas | `UNIQUE(channel_id, phone)` |
| `messages` | Caixa de saída/entrada (WhatsApp/e-mail): finalidade, modelo, parâmetros, texto, status, tentativas, próxima tentativa | **`UNIQUE(company_id, dedupe_key)`** (aviso nunca duplica), **`UNIQUE(provider_message_id)`** (webhook idempotente) |
| `staff_notifications` / `staff_notification_reads` | Avisos internos por unidade/permissão e leitura por usuário | |

### Fase 12 — recepcionista virtual (IA)

| Tabela | Descrição | Integridade |
|---|---|---|
| `ai_configs` | Por clínica: provedor (claude/openai/mock), modelo, **chave própria criptografada**, nome da assistente, informações da clínica, opções (agendar, cancelar, pré-pagamento, esforço, limites) | `UNIQUE(company_id)`; CHECK provedor |
| `ai_sessions` | Estado da IA em cada conversa: ativa/com a equipe (motivo), paciente identificado, rascunho de agendamento, tentativas de identificação, respostas e tokens | `UNIQUE(thread_id)`; FK composta para conversa e paciente; CHECK status |
| `ai_requests` | Cada chamada ao modelo: provedor, modelo, tokens de entrada/saída/cache, motivo de parada, latência, erro | índice `(company_id, created_at)` |
| `ai_tool_calls` | Cada ação da IA: ferramenta, entrada (**CPF mascarado**, nascimento oculto), resultado, erro | FK composta para a sessão |

### Fase 13 — áudio, imagem e OCR

| Tabela | Descrição | Integridade |
|---|---|---|
| `ai_media` | Arquivo recebido no WhatsApp ou lido da ficha: tipo (áudio/imagem/PDF), arquivo privado (caminho, SHA-256, tamanho), legenda, transcrição, tipo de documento e dados extraídos (JSON), provedor/modelo, erro, **conferência** (pendente/conferido/descartado, por quem, quando, observação), arquivo da ficha vinculado | FK composta para paciente; CHECK origem/tipo/status; nunca excluído |
| `ai_configs.transcription_api_key` | Chave da OpenAI para áudio, **criptografada** | |
| `messaging_channels.risk_accepted_*` | Aceite do risco do WhatsApp não oficial (quem/quando) | CHECK provedor inclui `zapi`, `evolution` |

### Fase 14 — conciliação bancária

| Tabela | Descrição | Integridade |
|---|---|---|
| `bank_accounts` | Conta bancária (banco, agência, conta, unidade), forma de extrato (manual ou Open Finance/Pluggy), credenciais **criptografadas**, última sincronização/erro | CHECK provedor |
| `bank_statements` | Cada importação (OFX/CSV/Open Finance): período, saldo informado, total e novos, quem importou | |
| `bank_statement_lines` | Lançamento do extrato (crédito +, débito −), histórico, referência, situação (a conciliar/conciliado/ignorado), quem resolveu | **`UNIQUE(bank_account_id, dedupe_key)`** (sem duplicar); CHECK valor ≠ 0 |
| `bank_line_matches` | Vínculo linha × lançamento do livro (manual/automático/criado), desfazer com `undone_at` | **um lançamento só em UMA linha ativa** (índice único sobre coluna gerada); FKs compostas |

### Fase 15 — relatórios e fechamento médico × clínica

| Tabela | Descrição | Integridade |
|---|---|---|
| `doctor_closings` | Demonstrativo mensal por médico: retrato JSON (atendimentos, recebimentos, convênios, repasse), **SHA-256 do JSON canônico**, parte do médico, repasse a pagar e conta a pagar gerada, quem fechou, resposta do médico (confirmado/contestado) | `UNIQUE(company_id, doctor_id, period, version)`; correção = nova versão (anterior "substituída"); CHECK status |

Relatórios não criam tabelas: são consultas sobre os dados existentes (com escopo da clínica e das unidades do usuário).

### Fase 16 — SaaS comercial (assinaturas)

| Tabela | Descrição | Integridade |
|---|---|---|
| `subscriptions` | Uma por clínica: plano, ciclo (mensal/anual), situação (teste, ativa, em atraso, bloqueada, cancelada), fim do teste, período pago `[início, fim)`, troca agendada, cancelamento no fim do período, cliente no gateway | `UNIQUE(company_id)`; CHECK ciclo/situação |
| `subscription_invoices` | Faturas da plataforma (renovação, upgrade proporcional, avulsa): período, valor, vencimento, situação, cobrança no gateway (link), pagamento (gateway ou manual) | **`UNIQUE(renewal_key)`** (uma renovação por período — cron idempotente); `UNIQUE(provider_charge_id)`; CHECK valor > 0 |
| `platform_webhook_events` | Webhooks do gateway da plataforma | **`UNIQUE(provider, event_id)`** (sem processar duas vezes) |

## Modelo alvo (fases seguintes)

Convenção: toda tabela de clínica tem `company_id` + (quando aplicável) `branch_id`, FKs compostas
para garantir mesma empresa, e é consultada via `BelongsToCompany`.

- **Cadastros (restantes):** `patient_documents`, `files` (Fase 6).
- **Clínico:** `medical_records`, `medical_record_versions` (imutável, hash encadeado),
  `vital_signs`, `diagnoses`, `cid_codes` (versão da tabela CID), `medications`,
  `prescriptions`, `prescription_items`, `medical_certificates`, `exam_requests`,
  `issued_documents` (snapshot + hash do documento emitido/impresso).
- **Financeiro:** `financial_accounts`, `accounts_receivable`, `accounts_payable`,
  `cash_registers`, `cash_movements`, `cash_closings` (esperado × informado × diferença ×
  justificativa), `payments`, `payment_transactions`, `payment_splits`, `split_rules`,
  `payouts`, `payment_links`, `bank_accounts`, `bank_transactions`, `bank_reconciliations`,
  `monthly_closings`.
- **Comunicação/IA:** `notifications`, `message_templates`, `messages`,
  `whatsapp_conversations`, `ai_conversations`, `ai_messages`, `ai_tool_calls`, `ai_usage`.
- **Integrações:** `integration_credentials` (criptografado), `webhook_endpoints`,
  `webhook_deliveries` (retry/idempotência), `inbound_webhook_events` (`provider_event_id` único).
- **SaaS:** `subscriptions`, `subscription_invoices`, `usage_counters`.

## Migrations

```bash
php artisan migrate            # aplica
php artisan migrate:status
php artisan aivexa:permissions:sync --roles   # após alterar o catálogo
```

Migrations nunca são editadas depois de publicadas em produção — sempre uma nova migration.

### Fase 21 — marketing

| Tabela | Descrição | Integridade |
|---|---|---|
| `marketing_profiles` | Contexto de marketing da empresa | `UNIQUE(company_id)` |
| `marketing_campaigns` | Campanha, situação, decisão e `approved_hash` | CHECK de situação; aprovada/divulgada exige hash e aprovador |
| `marketing_steps` | Entrega de cada agente, fontes, ajuste pedido, erro | `UNIQUE(campaign_id, agent)`; FK composta |
| `marketing_images`, `marketing_results` | Fotos do vídeo (disco privado) e números por período | FK composta |
