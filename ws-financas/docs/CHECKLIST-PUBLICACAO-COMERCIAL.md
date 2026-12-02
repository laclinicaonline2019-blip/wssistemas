# Checklist de publicação comercial — WS Finanças em Dia (1.1.14)

Use esta lista **depois** da homologação da 1.1.14 aprovada e **antes** de liberar a venda.
Marque cada item. Itens com 🔧 dependem de ação fora do sistema (Meta, Asaas, Groq, HostGator).
Nada aqui altera planos, preços ou credenciais: são conferências.

## A. Atualização e reversão (homologação → produção)

- [ ] Homologação na 1.1.14 aprovada pelo roteiro do [RELATORIO-1.1.14.md](RELATORIO-1.1.14.md), seção 7.
- [ ] Na produção, antes de atualizar: **Proprietário → Backups → Criar backup** e baixar uma cópia.
- [ ] Conferir o SHA-256 do `ws-financas-1.1.14.zip` com o arquivo `.sha256` entregue.
- [ ] **Proprietário → Atualizações**: enviar o ZIP, conferir "1.1.13 → 1.1.14", aplicar.
- [ ] Depois de aplicar: login, Resumo, Lançamentos, Planejamento e WhatsApp respondendo.
- [ ] **Proprietário → Auditoria → Verificar**: "íntegra".
- [ ] Em caso de problema: **Atualizações → Reverter** (a 1.1.14 não tem migração; a reversão só troca o código).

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
| **Modelos de mensagem da Meta** | Sem modelo → alerta fora da janela fica "ignorado" (testado) | 🔧 Criar e aprovar os modelos e preencher `WHATSAPP_ALERTA_TEMPLATE`, `WHATSAPP_REMINDER_TEMPLATE`, `WHATSAPP_RELATORIO_TEMPLATE` (veja [CONFIGURACOES-1.1.12.md](CONFIGURACOES-1.1.12.md)) |
| **Groq (IA)** | Acionamento pela mensagem testado com Groq **simulado na camada HTTP** | 🔧 Testar com a chave real no painel (Proprietário → Inteligência Artificial → Testar) **e** mandar uma mensagem ambígua real pelo WhatsApp, conferindo o consumo registrado |
| **Asaas** | Webhook de pagamento, inadimplência, suspensão e reativação testados com gateway **simulado** | 🔧 Confirmar chave de produção, URL e token do webhook no Asaas, e fazer uma cobrança real de baixo valor (ou sandbox) de ponta a ponta |
| **E-mail (SMTP)** | Envio testado com servidor simulado | 🔧 Enviar recuperação de senha real para uma caixa externa (Gmail/Outlook) e conferir spam/SPF/DKIM |

## E. Rotinas agendadas e notificações

- [ ] Cron do HostGator: `php artisan schedule:run` a cada minuto (com o caminho do PHP 8.3 do cPanel).
- [ ] Proprietário → Saúde do sistema: último `schedule:run` recente.
- [ ] `wsf:alertas` (minuto 12 de cada hora) sem repetição: Planejamento → Histórico de notificações.
- [ ] Relatórios semanais/mensais só para quem aceitou.

## F. Backups

- [ ] Backup criptografado automático ativo e uma restauração **verificada** feita em homologação.
- [ ] Cópia externa (download) guardada fora do HostGator.

## G. Desempenho, consumo de IA e HostGator

- [ ] Mensagens claras resolvidas por regras, sem IA (a maioria); a IA só entra em dúvida (testado).
- [ ] Pausa automática da IA ao atingir a reserva configurada (testado).
- [ ] PHP 8.3, extensões exigidas e `storage/` gravável (o instalador confere).
- [ ] MySQL/Percona 5.7: suíte completa e E2E executados no 5.7 (veja o relatório).

## H. Comercial (sem alterações nesta versão)

- [ ] Planos e preços conferidos na tela do proprietário (**não alterados** pela 1.1.14).
- [ ] Política de privacidade e termos publicados.
- [ ] Canal de suporte definido.
