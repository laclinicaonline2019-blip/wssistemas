# Checklist de publicação comercial — WS Finanças em Dia (1.1.18)

Use esta lista **depois** da homologação da 1.1.18 aprovada e **antes** de liberar a venda.
Marque cada item. Itens com 🔧 dependem de ação fora do sistema (Meta, Asaas, Groq, HostGator).
Nada aqui altera planos, preços ou credenciais: são conferências.

## A0. Específico da 1.1.18 (contratação com pagamento antecipado)

- [ ] Homologação da 1.1.18 aprovada ([RELATORIO-1.1.18.md](RELATORIO-1.1.18.md), [RELATORIO-TESTES-1.1.18.md](RELATORIO-TESTES-1.1.18.md)).
- [ ] Conferir o SHA-256 de `ws-financas-1.1.18.zip` e `site-comercial-1.1.18.zip`; a origem deve ser "1.1.17 → 1.1.18".
- [ ] **Sistema → Dados da empresa** preenchido: termos e política sem "[A PREENCHER]".
- [ ] Termos e política revisados pelo jurídico (reembolso fora dos 7 dias, plano anual, carência).
- [ ] Sua própria conta: **Clientes → (conta) → Conceder cortesia → indeterminada**.
- [ ] 🔧 `.env` de produção com `WHATSAPP_MODE=cloud` (copie o `.env` antes); depois **Sistema → WhatsApp → Recarregar configuração**, e o painel deixa de mostrar "simulado".
- [ ] 🔧 Modelos (templates) aprovados na Meta e informados em **Sistema → Mensagens automáticas do WhatsApp**.
- [ ] **Planos**: só os planos à venda ativos e com preço (planos de preço zero não são vendidos).
- [ ] **Inteligência Artificial → IA externa**: desligada (padrão) até a decisão.
- [ ] Site: enviar `site-comercial-1.1.18.zip` (com `.htaccess`) e conferir os planos, PF/PJ, Mensal/Anual e os botões "Assine agora".

## A. Atualização e reversão (homologação → produção)

- [ ] Homologação na 1.1.17 aprovada pelo roteiro do [RELATORIO-1.1.17.md](RELATORIO-1.1.17.md), seção 5 (e o da 1.1.16, [RELATORIO-1.1.16.md](RELATORIO-1.1.16.md), seção 7, se ainda não foi feito).
- [ ] Na produção, antes de atualizar: **Proprietário → Backups → Criar backup** e baixar uma cópia.
- [ ] Conferir o SHA-256 do `ws-financas-1.1.17.zip` com o arquivo `.sha256` entregue.
- [ ] **Proprietário → Atualizações**: enviar o ZIP e conferir a origem ("1.1.16 → 1.1.17"; o pacote aceita origem a partir da 1.1.1). As 1.1.16 e 1.1.17 não têm migração.
- [ ] Depois de aplicar: login, Resumo, Lançamentos, Planejamento e WhatsApp respondendo; recarregar com Ctrl+F5 e conferir que abre no **tema claro** (1.1.16); em `/cadastro`, trocar Mensal ↔ Anual e conferir os preços do painel (1.1.17).
- [ ] **Proprietário → Auditoria → Verificar**: "íntegra".
- [ ] Em caso de problema: **Atualizações → Reverter** (a 1.1.17 não tem migração: a reversão só troca o código e volta à 1.1.16).

## B. Segurança e isolamento (testes automatizados reais)

- [ ] Cliente não vê nem altera dados de outro cliente (`TenancyAndPermissionsTest`, `WhatsAppIntegrationTest::test_isolamento_entre_clientes`).
- [ ] Consulta sem contexto de cliente falha fechada (`test_consulta_sem_contexto_falha_fechada`).
- [ ] CPF + vários CNPJs + centros de custo sem misturar (`ControleDeGastosTest`).
- [ ] Funcionário restrito: só centros/empresas permitidos; aprovação de despesas pelo gestor.
- [ ] Contador só acessa empresas autorizadas.
- [ ] Webhook do WhatsApp sem assinatura válida é recusado; número precisa ser validado pelo próprio celular; limite por número.
- [ ] Login com bloqueio por tentativas e mensagem neutra; 2FA obrigatório para o proprietário, opcional para clientes.
- [ ] Recuperação de senha: link para o e-mail cadastrado; e-mail inexistente recebe resposta neutra.
- [ ] Cabeçalhos de segurança e escape contra XSS.
- [ ] Chaves (IA, e-mail) guardadas criptografadas e mascaradas na tela.
- [ ] **Nenhuma mensagem espontânea pelo WhatsApp**, exceto o lembrete de renovação: a proteção central bloqueia e registra qualquer outro envio (`LembretesRenovacao1115Test::test_protecao_central_bloqueia_qualquer_outro_envio_espontaneo`) — 1.1.15.
- [ ] Alertas, contas do dia e relatórios só chegam junto com a resposta à primeira pergunta/lançamento do dia, para quem aceitou, sem repetir (`PlanejamentoAlertasTest`) — 1.1.15.

## C. Integridade financeira

- [ ] Contas a pagar ("ainda não paguei", "vence", "conta a pagar") ficam **em aberto** — 1.1.13.
- [ ] Contas atrasadas continuam em aberto nos meses seguintes, sem cópias.
- [ ] Pagamento total, parcial, com juros/multa e com desconto, sem contar duas vezes.
- [ ] Lançamento repetido pede confirmação ("Parece repetido") e diz qual já existe; conta de outra natureza (internet × energia) não é bloqueada — 1.1.14.
- [ ] Consultas, correções e exclusões nunca criam lançamento; anos, datas, horários e documentos não viram valor ("Quanto gastei em outubro de 2026?") — 1.1.14.
- [ ] Regime de caixa: conta antiga paga neste mês entra nas despesas pagas do mês; saldo realizado e previsto iguais no WhatsApp, painel e relatórios (cenário 2.665 / 1.335 / 835) — 1.1.14.
- [ ] Limite só deste mês × todo mês: "somente dezembro" altera só dezembro; havendo dúvida, pergunta 1/2/3; mostra o limite aplicado e o alerta com 94,44% — 1.1.14.
- [ ] Valores guardados em metas não viram receita nem despesa.
- [ ] Cadeia de auditoria íntegra (`AuditChainTest`: adulteração, exclusão, bifurcação detectadas).

## D. Integrações externas 🔧 (pendências fora do sistema)

| Item | Situação nos testes | O que falta fazer |
|---|---|---|
| **WhatsApp Cloud API (Meta)** | Fluxo testado de ponta a ponta com webhook assinado e envio **simulado** | 🔧 Confirmar número oficial verificado, webhook apontando para o domínio de produção, token permanente |
| **Modelo de utilidade da Meta — renovação (1.1.15)** | Sem modelo → lembrete fora da janela de 24 h fica "não enviado" e aparece no histórico (testado) | 🔧 Criar e aprovar na Meta um modelo da categoria **Utilidade** com 5 variáveis ({{1}} plano, {{2}} vencimento, {{3}} dias restantes, {{4}} valor, {{5}} link) e informar o nome em **Proprietário → Lembretes de renovação** (texto sugerido no [RELATORIO-1.1.15.md](RELATORIO-1.1.15.md), seção 3) |
| **Modelos de alerta/lembrete/relatório (1.1.12)** | Não são mais usados: desde a 1.1.15 esses avisos só seguem com a resposta ao cliente | Nada a fazer (as variáveis `WHATSAPP_ALERTA_TEMPLATE`, `WHATSAPP_REMINDER_TEMPLATE` e `WHATSAPP_RELATORIO_TEMPLATE` podem continuar como estão) |
| **Groq (IA)** | Acionamento pela mensagem testado com Groq **simulado na camada HTTP** | 🔧 Testar com a chave real no painel (Proprietário → Inteligência Artificial → Testar) **e** mandar uma mensagem ambígua real pelo WhatsApp, conferindo o consumo registrado |
| **Asaas** | Webhook de pagamento, inadimplência, suspensão e reativação testados com gateway **simulado**; lembrete de renovação consulta as cobranças (só leitura) antes de enviar e se cancela com o pagamento (API simulada na camada HTTP) | 🔧 Confirmar chave de produção, URL e token do webhook no Asaas, e fazer uma cobrança real de baixo valor (ou sandbox) de ponta a ponta |
| **E-mail (SMTP)** | Envio testado com servidor simulado | 🔧 Enviar recuperação de senha real para uma caixa externa (Gmail/Outlook) e conferir spam/SPF/DKIM |

## E. Rotinas agendadas e notificações

- [ ] Cron do HostGator: `php artisan schedule:run` a cada minuto (com o caminho do PHP 8.3 do cPanel).
- [ ] Proprietário → Saúde do sistema: último `schedule:run` recente.
- [ ] `wsf:renovacao` (minuto 7 de cada hora): **Proprietário → Lembretes de renovação** ativo, dias 30/15/2/1, a partir das 9h; histórico com enviados, falhas, cancelados (pago) e não enviados — 1.1.15.
- [ ] `wsf:alertas` e `wsf:reminders` **não** estão mais na agenda (continuam como comandos, sem enviar nada) — 1.1.15.
- [ ] Relatórios semanais/mensais: e-mail para quem aceitou; pelo WhatsApp, entregues junto com a resposta à primeira pergunta do período.

## F. Backups

- [ ] Backup criptografado automático ativo e uma restauração **verificada** feita em homologação.
- [ ] Cópia externa (download) guardada fora do HostGator.

## G. Desempenho, consumo de IA e HostGator

- [ ] Visual 1.1.16: tema claro padrão, escuro só por escolha, contraste WCAG AA e menus sem rolagem lateral (`IdentidadeVisual1116Test` + 186 telas no teste visual do relatório) — 1.1.16.
- [ ] Mensagens claras resolvidas por regras, sem IA (a maioria); a IA só entra em dúvida (testado).
- [ ] Pausa automática da IA ao atingir a reserva configurada (testado).
- [ ] PHP 8.3, extensões exigidas e `storage/` gravável (o instalador confere).
- [ ] MySQL/Percona 5.7: suíte completa e E2E executados no 5.7 (veja o relatório).

## H. Comercial (sem alterações nesta versão)

- [ ] Planos e preços conferidos na tela do proprietário (**não alterados** pelas 1.1.15, 1.1.16 e 1.1.17), incluindo os **preços anuais** com e sem IA, que agora aparecem no cadastro ao escolher "Anual".
- [ ] Cobrança: valor e ciclo enviados ao Asaas conferidos contra a modalidade (`CadastroPrecoModalidade1117Test`) — 1.1.17.
- [ ] Política de privacidade e termos publicados.
- [ ] Canal de suporte definido.
