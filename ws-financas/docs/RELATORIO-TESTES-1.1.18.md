# Relatório de testes — 1.1.18 · WS Finanças em Dia

Resultados reais, executados em 05/12/2026. **Nada foi instalado em produção.**

- **Pacote testado:** `ws-financas-1.1.18.zip`
  ```
  9f8427cf46378ea455da1e14a56d2da517108f940affac73e5be1cff3f3981c0
  ```
- **Site:** `site-comercial-1.1.18.zip`
  ```
  8a84ce80805e3fb24da233486eeb2697b71bba32cd5c02aff17b2711cd2352b3
  ```

## 1. Testes automatizados em 4 bancos

| Banco | Testes | Aprovados | Ignorados | Falhas |
|---|---|---|---|---|
| SQLite | 278 | 274 | 4 (exigem MySQL) | 0 |
| MariaDB 10.11.14 | 278 | 277 | 1 | 0 |
| MySQL 8.0.46 | 278 | 277 | 1 | 0 |
| Percona 5.7.44 (igual à HostGator) | 278 | 277 | 1 | 0 |

Registro: `dist/testes-4-bancos-1.1.18.log`.

### Testes novos da 1.1.18 (`tests/Feature/Contratacao1118Test.php`, 22 testes)

| Item pedido | Teste | Resultado |
|---|---|---|
| Cadastro PF (CPF obrigatório, aceite com versão, data e hora) | `test_cadastro_pessoa_fisica_exige_cpf_e_registra_aceite_versionado` | ✅ |
| Cadastro PJ; CPF/CNPJ e e-mail duplicados recusados | `test_cadastro_pessoa_juridica_e_cpf_cnpj_email_duplicados` | ✅ |
| Contratação mensal e anual com os preços do painel | `test_contratacao_mensal_e_anual_com_precos_do_painel` | ✅ |
| Plano ou modalidade de preço zero não libera acesso | `test_plano_ou_modalidade_de_preco_zero_nao_libera_acesso_sem_pagamento` | ✅ |
| Plano gratuito não pode ser escolhido pelo cliente (chamada direta ao endpoint) | `test_plano_gratuito_nao_pode_ser_escolhido_pelo_cliente_em_assinatura` | ✅ |
| Bloqueio antes do pagamento: navegador, API e WhatsApp | `test_bloqueio_antes_do_pagamento_no_navegador_api_e_whatsapp` | ✅ |
| Ativação do WhatsApp com código único | `test_ativacao_do_whatsapp_no_cadastro_com_codigo_unico` | ✅ |
| Código incorreto, expirado, de outro número e novo código | `test_codigo_incorreto_expirado_outro_numero_e_novo_codigo` | ✅ |
| Número já usado em outra conta | `test_numero_de_whatsapp_duplicado_em_outra_conta` | ✅ |
| Código de validação nunca vira lançamento (bug corrigido) | `test_codigo_de_validacao_antigo_nunca_vira_lancamento` | ✅ |
| Pagamento confirmado libera sozinho; webhook repetido não duplica | `test_pagamento_confirmado_libera_automaticamente_e_webhook_duplicado_nao_repete` | ✅ |
| Pagamento com valor ou cliente divergente não libera | `test_pagamento_divergente_nao_libera` | ✅ |
| Estorno e cancelamento | `test_estorno_do_primeiro_pagamento_e_cancelamento` | ✅ |
| Cortesia por prazo e indeterminada, só pelo proprietário | `test_cortesia_concedida_pelo_proprietario_por_prazo_e_indeterminada` | ✅ |
| Cliente criado pelo proprietário aguarda pagamento, salvo cortesia | `test_cliente_criado_pelo_proprietario_aguarda_pagamento_salvo_cortesia_marcada` | ✅ |
| Envio automático só após a 1ª mensagem + autorização; janela de 24 h, modelos, PARAR | `test_envio_automatico_so_apos_primeira_mensagem_e_autorizacao` | ✅ |
| API pública de planos (somente leitura, sincronizada, sem dados internos) | `test_api_publica_de_planos_somente_leitura_e_sincronizada` | ✅ |
| IA externa desligada por padrão | `test_ia_externa_desligada_por_padrao` | ✅ |
| Termos sem teste grátis e com os dados da empresa do painel | `test_termos_sem_teste_gratis_e_dados_da_empresa_do_painel` | ✅ |
| Exclusão segura de conta de teste | `test_exclusao_segura_de_conta_de_teste` | ✅ |
| Indicadores do painel do proprietário | `test_indicadores_do_painel_do_proprietario` | ✅ |
| Isolamento entre contas na contratação | `test_isolamento_entre_contas_na_contratacao` | ✅ |

Os testes anteriores (WhatsApp, Asaas, auditoria, backup, isolamento, assistente etc.) foram mantidos. Onze arquivos de teste foram ajustados à regra nova: o cadastro termina em "aguardando pagamento" e os testes pagam a primeira fatura antes de usar o sistema.

## 2. Homologação local: atualização pelo painel em Percona 5.7, com `APP_ENV=production`

A homologação é uma cópia local da 1.1.17, em `https://teste.wsfinancasemdia.com.br`, com Apache local e banco Percona 5.7. O WhatsApp e o Asaas estão em modo simulado: **nenhuma credencial de produção foi usada**.

Registro completo: `dist/e2e-1.1.18.log`. A primeira execução, com o banco ainda sem as tabelas novas, está em `dist/e2e-1.1.18-execucao1.log`.

### Atualização 1.1.17 → 1.1.18

| Conferência | Resultado |
|---|---|
| Análise do pacote | "Pacote válido: 1.1.17 → 1.1.18" |
| Integridade (SHA-256) | 12.675 arquivos conferidos |
| Migração | `2026_12_06_000100_v1118_contratacao` DONE |
| Estrutura das tabelas existentes | **inalterada**; só as 5 tabelas novas foram criadas |
| Contas com hash de CPF/CNPJ (anti-duplicidade) | 13 de 13 |
| `.env` | **idêntico** ao original (comparação byte a byte) |
| Chaves, configurações, planos e preços | inalterados |
| Lançamentos (153) | inalterados (soma e hash) |
| Assinaturas existentes (incluindo testes grátis em andamento) | inalteradas |
| Auditoria | só acrescentou registros; verificação "íntegra" |

### API pública e site

| Conferência | Resultado |
|---|---|
| Planos exibidos | Básico, Profissional e Empresarial, com preço mensal e anual iguais ao banco |
| Plano "Grátis" (ativo no banco de homologação) | **não aparece** |
| Dados internos (ids, chaves, custos) | nenhum |
| CORS | só `https://wsfinancasemdia.com.br` |
| Escrita (`POST`) | 405 |

No site, PF/PJ e Mensal/Anual renderizam sem erros no celular e no computador (prints `previa-site-*`).

### Cadastro no celular (390 × 844)

O teste percorreu: dados PF → plano Profissional **anual** vindo do link do site → WhatsApp → pagamento.

| Passo | Resultado |
|---|---|
| Modalidade anual pré-selecionada | sim |
| Código gerado e botão `wa.me` com a mensagem pronta | `WSF-AJ9NMS` |
| Botão "Simular" em produção | **oculto** |
| Mensagem do cliente pelo webhook assinado (HMAC com o App Secret da homologação, sem exibi-lo) | 200 → "✅ WhatsApp ativado" |
| Lançamentos criados pela mensagem do código | **0** |
| Antes do pagamento: `/app`, `/app/api/mes`, `/app/resumo` | **402** (bloqueado) |
| Cobrança | "R$ 699,00", igual ao preço anual do painel |
| Aceites registrados | `termos@2026-12-1.1.18` e `privacidade@2026-12-1.1.18` |
| Consentimento das mensagens automáticas | registrado |
| Baixa da fatura (proprietário) | assinatura `active` até 04/12/2027 |
| Tela de contratação | mudou sozinha para **"✅ Acesso liberado!"** |
| `/app` | 200 |

### Reversão e reaplicação

| Conferência | Resultado |
|---|---|
| Reverter (só código) | volta à 1.1.17; login funciona |
| Conta paga | continua ativa |
| Lançamentos | inalterados |
| Reaplicar a 1.1.18 | concluída |
| Auditoria | íntegra |
| Configurações, planos, preços e estrutura | inalterados |
| `.env` | idêntico |
| API | 200 |

Prints em `dist/prints-1.1.18/`:
- `h1` a `h7`: homologação;
- `u3`: execução da atualização;
- `previa-*`: ambiente de prévia.

## 3. Revisão de segurança (acesso sem pagamento)

| Via | Como foi verificado | Resultado |
|---|---|---|
| Navegador | testes + homologação | redireciona para a contratação |
| API | testes + homologação | 402 |
| WhatsApp | testes | só orientação; nenhum lançamento ou consulta |
| `POST /app/assinatura` com plano grátis | teste novo | recusado (**falha encontrada e corrigida nesta revisão**) |
| Cadastro com plano grátis ou anual de preço zero | teste novo | recusado ou trocado para o mensal pago (**falha encontrada e corrigida**) |
| Simuladores de pagamento e de WhatsApp | homologação com `APP_ENV=production` | ocultos/404 |
| Webhook de pagamento com valor ou cliente divergente | teste | não libera |
| Webhook repetido | teste | não duplica |
| Isolamento entre contas | teste | sem vazamento |

## 4. O que não foi testado aqui (depende de você)

- **Pagamento real no Asaas** (sandbox ou produção): o fluxo foi testado com o gateway simulado e com respostas do Asaas simuladas nos testes. Recomendado: um pagamento no **sandbox** na homologação real (`teste.wsfinancasemdia.com.br`).
- **Envio real pela Meta:** depende de `WHATSAPP_MODE=cloud` e dos modelos aprovados.
- **Revisão jurídica** dos termos e da política.
