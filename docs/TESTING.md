# Testes

```bash
# MySQL/MariaDB (padrão, igual à produção) — ver .env.testing
php artisan test
# PostgreSQL
DB_CONNECTION=pgsql DB_PORT=5432 DB_USERNAME=postgres DB_PASSWORD= php artisan test
vendor/bin/pint --test     # estilo
composer audit             # vulnerabilidades em dependências
```

Os testes rodam contra **bancos reais** (o CI roda a suíte inteira em MariaDB 10.6 e PostgreSQL 16,
com PHP 8.3): FKs compostas, colunas geradas únicas, cadeia de auditoria e locks fazem parte do
comportamento verificado. Cada teste roda em transação (RefreshDatabase).

## Cobertura atual (219 testes; 1–3 ignorados conforme o banco)

| Suíte | O que garante |
|---|---|
| `Auth/ApiAuthenticationTest` | token, mensagens neutras, bloqueio por tentativas, rate limit, usuário bloqueado, clínica suspensa, expiração de token, logout, 2FA (anti-replay, recuperação de uso único), Argon2id |
| `Auth/WebAuthenticationTest` | login/logout web, desafio 2FA e expiração, troca de senha obrigatória, senha fraca, 2FA obrigatório pela clínica, Super Admin → painel da plataforma |
| `Tenancy/TenantIsolationTest` | **empresa A não lê/altera/bloqueia nada da B** (404), `company_id` do cliente ignorado, perfis/filiais de outra empresa rejeitados, header de filial alheia, auditoria isolada, escopo falha fechado, imutabilidade de `company_id`, FK composta no banco |
| `Access/PermissionTest` | recepção/médico sem acesso administrativo, gestor de filial restrito à filial, **escalonamento de privilégio bloqueado**, auto-alteração proibida, último admin preservado, perfil protegido, plataforma × clínica, limites do plano, troca de senha inicial |
| `Audit/AuditTrailTest` | usuário/IP/antes/depois/request-id, segredos nunca na trilha, **cadeia HMAC íntegra e detecção de adulteração/exclusão**, trigger append-only (quando o banco permite), filtros e exportação |
| `Platform/PlatformTest` | provisionamento completo, CNPJ inválido, suspensão revoga acesso, health/metrics, instalador CLI idempotente |
| `Platform/WebInstallerTest` | instalador web oculto sem token, token inválido, instalação completa e autodesativação |
| `Security/SecurityHeadersTest` | CSP/headers, no-store, token CSRF, injeção tratada como dado, escape de HTML |
| `Web/WebPagesTest` | todas as telas renderizam, formulários web, menu por permissão, troca de filial, telas da plataforma |
| `Patients/PatientTest` | nº de prontuário sequencial por empresa, normalização, CPF válido/único por empresa, **duplicidade com confirmação**, **responsável obrigatório para menor**, busca sem acento/CPF/telefone/prontuário, CPF mascarado em listas, acesso auditado, **isolamento entre clínicas**, permissões por perfil, consentimentos imutáveis com histórico, **exportação e anonimização LGPD** (sem PII na trilha), proibição de exclusão física, telas web, CEP via servidor |
| `Doctors/DoctorTest` | especialidades padrão, médico com especialidades/RQE/unidades/usuário, CRM único por empresa, vínculos de outra empresa rejeitados, limite do plano, **gestor de filial restrito às suas unidades**, permissões de especialidades, telas web, busca global respeitando permissões |
| `Scheduling/BookingTest` | disponibilidade real, **mesmo horário não pode ser marcado duas vezes** (serviço e banco), duração que ocupa vários horários, **limite do período** e próximo horário, limite diário, **encaixes** (permissão e limite), feriado, bloqueio, horário passado/fora da grade, conflito do paciente, médico fora da unidade, regras de convênio, cancelamento libera horário, remarcação mantém protocolo, **idempotência**, grades sobrepostas entre unidades, bloqueio lista afetados, isolamento entre clínicas e filiais |
| `Scheduling/ConcurrentBookingTest` | **concorrência real com processos paralelos** (8 × mesmo horário → 1 sucesso; 8 horários × limite 2 → 2 sucessos). Verificado que o teste falha sem o lock |
| `Scheduling/QueueTest` | senha na chegada com tipo sugerido (60+ → prioridade), numeração por dia/tipo, chamar próxima priorizando, rechamar, iniciar/finalizar atualizando o agendamento, **painel com nome reduzido e token** (rotação invalida; token nunca vai à auditoria), isolamento, telas web e impressão |
| `Clinical/EncounterTest` | pré-preenchimento pela triagem, **autosave com revisão (aba antiga não sobrescreve)**, finalização exige conteúdo mínimo, **versão finalizada imutável** (aplicação e trigger), **adendo mantém o original**, **cadeia de hash detecta adulteração no banco**, somente o médico autor, diagnósticos com cópia do texto e um principal, recepção sem acesso, acesso auditado sem conteúdo clínico, isolamento entre clínicas, atendimento avulso |
| `Clinical/ClinicalCatalogTest` | importação da CID-10 no formato DATASUS (ISO-8859-1), busca sem acento/por código, favoritos primeiro, base global de medicamentos somente leitura e cadastros isolados por clínica, importação CSV de medicamentos, triagem imutável/validada, alergia duplicada bloqueada |
| `Clinical/ClinicalWebTest` | fluxo web completo do médico (iniciar → autosave → finalizar → adendo), telas de triagem/medicamentos/plataforma, dados clínicos ocultos para a recepção |
| `Documents/DocumentTest` | **receita separada pela Portaria 344/98** (simples, controle especial com validade, registro de notificação), quantidade/notificação obrigatórias, **documento imutável e adulteração detectada** (inclusive na validação pública), texto do atestado com dias por extenso, **CID só com autorização**, data retroativa bloqueada, permissões por perfil (recepção reimprime mas não emite), **cancelamento só pelo emitente**, contagem de vias, A4/A5/térmica/PDF, térmica proibida para controle especial, validação pública com iniciais, isolamento entre clínicas e atendimento de outro médico |
| `Documents/DocumentWebTest` | emissão web dos 4 tipos (linhas em branco ignoradas, exames por linha), telas, cancelamento, menu por permissão, **anexos privados com tipo detectado pelo conteúdo**, download auditado, arquivar sem apagar, **limite de armazenamento do plano**, isolamento |
| `Finance/FinanceTest` | cobrança gerada na chegada (uma vez) e cancelada com o agendamento, dinheiro exige caixa aberto, valor acima do saldo, **desconto só com permissão**, recebimento parcial e quitação, recibo por extenso, **fechamento cego com diferença e conferência por outra pessoa** (justificativa obrigatória, operador não confere o próprio caixa), sangria sem saldo, **estorno restaura saldo** (sem estorno duplo nem estorno de estorno), **livro imutável** (aplicação e banco), parcelamento com centavos, data retroativa limitada, fluxo por categoria, permissões por perfil, isolamento entre clínicas, telas, máscara de valor e CSV |
| `Payments/PaymentTest` | cobrança MOCK **idempotente**, página pública com dados mínimos, baixa só pelo fluxo do webhook (com tarifa), recebimento online não estornável manualmente, **webhook sem token/token errado recusado**, **evento repetido não duplica**, evento de cobrança desconhecida ignorado, **ASAAS**: corpo da cobrança, split nativo com `walletId`, "webhook diz pago mas API diz pendente" não dá baixa, split sobre o líquido, credenciais criptografadas e fora da auditoria, CPF obrigatório; **valor divergente e pagamento em duplicidade vão para revisão**; estorno pelo gateway reverte livro e split; repasse interno, fechamento e devolução após estorno; **sincronização periódica** recupera webhook perdido; **Cielo**: link, notificação com token, negado não baixa, pago baixa; permissões e isolamento entre clínicas |
| `Payments/CieloSplitTest` | **split Cielo online**: venda `SplittedCreditCard` com `SubordinateMerchantId` e valor do médico, só o PaymentToken chega ao servidor, baixa após consulta, split nativo (origem Cielo online); cartão negado não baixa e pode tentar de novo; formato inválido recusado; notificação com token + estorno (void) reverte livro e split; **maquininha com split** exige cartão + NSU + subordinado e não entra no repasse; telas de configuração |
| `Insurance/InsuranceTest` | **guia criada na chegada** com valor da tabela; conferência e lote; **XML TISS validado no XSD oficial da ANS** (consulta e SP/SADT) e hash do epílogo recalculado; **XML inválido (CBO fora da tabela TISS) não fecha o lote**; conta a receber do convênio com prazo; lote/guia faturados imutáveis; retorno com **glosa** (motivo obrigatório, valor ≤ guia), pagamento fora do caixa, **repasse por convênio**, recurso e recuperação, aceite da glosa sem movimentar dinheiro; estorno manual bloqueado; validade da carteirinha na data, credenciamento e convênio inativo na agenda; autorização prévia (senha) obrigatória; coparticipação como cobrança particular; tabela sobreposta, procedimento sem preço, guia de consulta com item único, lote com convênio misturado; cancelamento de lote; carteirinha usada mantida/mascarada (LGPD); permissões por perfil, isolamento entre clínicas, telas, importação CSV ISO-8859-1 e API |
| `Portal/PortalTest` | convite com **token só em hash** e e-mail, ativação (senha forte, aceite), link de uso único, login por CPF/e-mail com mensagem neutra, sessão recarregada em processo novo, **bloqueio por tentativas**, bloqueio pela clínica derruba a sessão, portal desativado (404), anonimização bloqueia; **paciente só vê os próprios dados** (documento/consulta/arquivo de outro → 404), registro de notificação e arquivo não liberado ocultos, PDF e downloads auditados com ator paciente, pagamentos e recibo, CPF mascarado; **agendamento online** (antecedência, horário ocupado, clique duplo, nunca encaixe), confirmação, **cancelamento só até o prazo**, cancelamento auditado como paciente; isolamento entre clínicas, sessão da equipe no mesmo navegador, "esqueci a senha" neutro, configurações |
| `Messaging/MessagingTest` | modelo do WhatsApp com parâmetros na ordem e token; **consentimento** (e-mail como alternativa; sem consentimento = não enviada; revogação); **lembretes** 24 h/2 h sem duplicar, não manda 24 h a quem marcou em cima da hora, botões com payload; webhook: verificação GET, **assinatura obrigatória**, status fora de ordem, "1" confirma e responde, evento repetido ignorado; botão de outro paciente ignorado, cancelamento no prazo (sem modelo duplicado) e fora do prazo (aviso), texto livre → conversa + notificação, **janela de 24 h**; falha temporária com nova tentativa e falha definitiva com aviso; credenciais criptografadas e ocultas, MOCK sem envio real, link do portal pelo WhatsApp, permissões e isolamento |
| `Performance/QueryScalingTest` | telas principais (painel, agenda, pacientes, contas a receber, conversas, relatório, fila) com consultas fixas ao crescer de 3 para 28 registros, e menos de 80 consultas por tela |
| `Security/AdvancedSecurityTest` | varredura: PDF limpo aceito (`basic`), PDF com JavaScript (inclusive nome escapado), `/Launch`, imagem poliglota e EICAR recusados e auditados, extrato com EICAR recusado, ClamAV indisponível com *fail closed*/*fail open*; **retenção** só sobre dados operacionais (prontuário intacto), WhatsApp mantido por padrão e removido quando a clínica define prazo, validação dos prazos; central de segurança (admin sem 2FA, login com falha) e permissão; faixas da Cloudflare; **isolamento entre clínicas** em conciliação, mídia da IA, fechamentos e faturas (consulta e ação) |
| `Billing/SubscriptionTest` | teste grátis → fatura 7 dias antes (uma só, e-mail) → **em atraso** com aviso → **bloqueada** após 10 dias: equipe não entra, administrador entra só na assinatura (API 402) → "já paguei" sem pagamento → pagamento MOCK **reativa na hora** e renova o período; **upgrade proporcional** (R$ 50,00 por 15 de 30 dias), **downgrade agendado** aplicado na renovação, downgrade acima dos limites recusado, permissão; **cancelamento no fim do período** (anula fatura, desfazer, encerra sem apagar dados, login bloqueado); **ASAAS**: cliente pelo CNPJ, cobrança, webhook com token errado, "webhook diz pago mas API não", valor menor não baixa, evento duplicado, confirmação; plataforma: MRR, prorrogação de teste, acesso negado à clínica |
| `Reports/ReportsTest` | permissões por relatório (médico: clínico sim, operacional não); agendamentos com taxa de faltas; **CSV** (BOM, `;`, proteção contra fórmula), **Excel** (OOXML válido, dinheiro numérico, sem fórmulas) e **PDF**; exportações auditadas; receitas por categoria, por forma, aging, produção por médico; **CID agregado** só da versão vigente e sem nome de paciente; limite de período; **fechamento**: mês aberto recusado, prévia, fechamento com repasse em contas a pagar, splits liquidados, hash íntegro, não fecha duas vezes, médico vê só os seus, PDF, contestação com motivo → v2 e v1 substituída sem repasse em dobro, confirmação auditada, **adulteração detectada** |
| `Banking/BankReconciliationTest` | OFX brasileiro (SGML, Windows-1252, vírgula/ponto, saldo) e CSV (crédito/débito, saldo ignorado, formatos de valor, cabeçalho inválido); reimportação sem duplicar; **automática só sem ambiguidade** (PIX, cartão com NSU dias depois; dois PIX iguais ficam para conferência); mesmo lançamento não vai para duas linhas; livro inalterado; **repasse do gateway** (recebimentos − tarifa) e soma errada recusada; lançar tarifa/rendimento fora do caixa na data do extrato; ignorar com motivo; desfazer com histórico; permissões; isolamento entre clínicas; **Open Finance (Pluggy)** com paginação, credenciais criptografadas e releitura sem duplicar pelo comando |
| `Ai/MediaTest` | imagem pela API oficial (download com token) **lida pelo Claude via SDK** (bloco de imagem + structured outputs com schema fechado, regras de só transcrever), arquivo em disco privado, conferência pendente, aviso à equipe, resumo NÃO VERIFICADO no histórico e resposta da IA; **áudio transcrito pela OpenAI** (multipart, modelo, pt, chave de áudio) e respondido; emergência em áudio sem chamar o modelo; comprovante com alerta e sem baixa; download que falha; permissões; download auditado e sem cache; anexar à ficha (uma vez), conferir, descartar com motivo; **Ler com IA** num arquivo da ficha; IA desligada; formato não aceito; Z-API com URL de mídia + MOCK |
| `Messaging/UnofficialWhatsAppTest` | **Z-API**: aceite do risco obrigatório e auditado, credenciais criptografadas e ocultas, lembrete enviado como texto com `Client-Token`, webhook sem token recusado, grupo/próprio número ignorados, "1" confirma, evento repetido, status lida, resposta da equipe sem janela de 24 h, conexão desconectada, volta à API oficial limpa o aceite; **Evolution API**: só HTTPS, envio com `apikey`, `messages.upsert` e `messages.update`, conexão aberta |
| `Ai/AiReceptionistTest` | **agendamento em duas etapas** pelo webhook (horários reais, valor, confirmação na mesma resposta recusada, consulta canal "IA"), identificação na primeira resposta, só médicos da própria clínica, evento repetido ignorado, registro de chamadas e ações; **emergência** (SAMU, sem chamar o modelo), conversa com a equipe sem IA, devolver/assumir, "atendente", resposta manual pausa a IA, consentimento revogado; identificação com CPF mascarado no registro e limite de 3 tentativas, vínculo da conversa, cadastro novo e CPF existente; erro e recusa do provedor → equipe; IA desligada; **Claude pelo SDK oficial** (requisição real simulada: cache no prefixo, ferramentas, esforço, fallback, `tool_result`); **ChatGPT** (*function calling*, chave e modelo da clínica); configuração com chave criptografada e oculta, permissão, MOCK ponta a ponta |
| `Unit/*` | CNPJ, mascaramento da auditoria |

## Fase 18 — testes completos

### Ponta a ponta no navegador (`tests/e2e`)

Sete cenários usando **só a interface**, como um usuário real, sobre a base de demonstração (dados fictícios):

| Cenário | O que faz |
|---|---|
| `recepcao` | cadastra paciente, agenda no primeiro horário livre da Dra. Carla, registra a chegada (senha) e abre a fila |
| `medico` | inicia o atendimento, preenche prontuário com CID, finaliza e emite pedido de exames (impressão) |
| `financeiro` | abre o caixa, recebe a consulta (PIX), exporta relatório em Excel, importa extrato OFX e concilia a tarifa |
| `whatsapp` | conversa MOCK: pedido de agendamento (IA responde), foto de pedido de exame (lida, não verificada), conferência, "atendente" pausa a IA |
| `portal` | recepção gera o link, paciente cria a senha, vê documentos e agenda online |
| `gestao` | painel, relatório, central de segurança, IA, assinatura; super admin barrado sem 2FA |
| `marketing` | perfil, seis agentes MOCK, aprovação e gravação do vídeo no navegador |

```bash
php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
PHP_CLI_SERVER_WORKERS=8 php artisan serve --port=8080 &
node tests/e2e/run.mjs                       # todos (ou: node tests/e2e/run.mjs medico portal)
RECORD=videos SLOW=350 node tests/e2e/run.mjs  # grava um vídeo por cenário
```

Falhas também quebram por erro de JavaScript na página ou resposta HTTP 5xx; a captura de tela da falha é salva.

### Desempenho (`Performance/QueryScalingTest`)

Mede o número de consultas ao banco das telas principais com 3 e com 28 pacientes/agendamentos/contas/conversas
e exige crescimento praticamente zero (sem "N+1"). Encontrou e corrigiu o relatório de agendamentos
(121 → 13 consultas). Resultado atual: painel 26, agenda 19, pacientes 7, contas a receber 10, conversas 10,
relatório 13, fila 10 — fixos, independentemente do volume.

### Carga (`tests/load/load.mjs`)

`N` requisições por tela com `C` simultâneas, usuário logado; mostra p50/p95/máx, req/s e erros
(`P95_LIMIT_MS` faz falhar acima de um limite). Referência no servidor embutido do PHP com 8 processos e caches
de configuração/rotas/telas (bem mais lento que LiteSpeed/PHP-FPM da hospedagem), 60 req/tela, 8 simultâneas:

| Tela | p50 | p95 | req/s | erros |
|---|---|---|---|---|
| Painel | 391 ms | 419 ms | 20 | 0 |
| Agenda | 447 ms | 528 ms | 17 | 0 |
| Pacientes | 316 ms | 338 ms | 25 | 0 |
| Contas a receber | 239 ms | 292 ms | 32 | 0 |
| Conversas | 254 ms | 290 ms | 31 | 0 |
| Relatório de agendamentos | 340 ms | 364 ms | 24 | 0 |
| Fila | 304 ms | 332 ms | 26 | 0 |

Repita na **homologação** (mesmo plano da produção) para obter números reais.

### CI

O GitHub Actions roda: estilo (Pint), `composer audit`, PHPUnit em MariaDB **e** PostgreSQL, e depois os seis
cenários ponta a ponta + a carga de referência (vídeos e logs ficam como artefato por 7 dias). O pacote para a
HostGator só é gerado se tudo passar.

### Fases 19–20 — prontidão e backup (`Platform/BackupReadinessTest`)

- Backup do banco gerado pelo próprio PHP e **restaurado de verdade** com o cliente `mysql` em um banco vazio
  (`aivexa_restore`, criado no CI): mesmas contagens nas tabelas principais e linha de paciente idêntica.
  No PostgreSQL, `pg_dump` é exercitado.
- Criptografia AES-256-GCM: arquivo começa com o cabeçalho próprio, conteúdo não aparece em claro, decifra com a
  senha certa e falha com a errada.
- Retenção mantém só os N backups mais recentes; painel exclusivo do Super Admin; download auditado; nomes fora
  do padrão (inclusive `../`) → 404.
- `aivexa:preflight` falha com debug ligado e sem HTTPS em produção; o sinal de vida do cron vira "ok".

## Antes de cada versão

1. `php artisan test` em MariaDB e PostgreSQL (o CI faz).
2. `node tests/e2e/run.mjs` contra um banco de demonstração recém-semeado (o CI faz).
3. Na homologação: `php artisan aivexa:preflight`, o roteiro de [HOMOLOGACAO.md](HOMOLOGACAO.md) e a carga de referência.
