<p align="center"><img src="public/assets/img/logo.webp" width="360" alt="WS Finanças em Dia — Seu dinheiro em dia."></p>

# WS Finanças em Dia — plataforma SaaS

Gestão financeira por assinatura para pessoas físicas e empresas: o **painel WS Finanças** (mesmo visual e funções do sistema original) agora com banco de dados, várias empresas por cliente, usuários com permissões, **assistente no WhatsApp oficial**, cobrança recorrente pelo **Asaas** e painel comercial do proprietário.

**Stack:** PHP 8.3 · Laravel 13 · MySQL/MariaDB · JavaScript/CSS próprios (sem build) · roda na **HostGator compartilhada** (sem SSH, sem processos permanentes) e migra para VPS só trocando o `.env`.

## Documentação
| | |
|---|---|
| [ARQUITETURA.md](docs/ARQUITETURA.md) | análise do sistema atual, arquitetura, recursos preservados e novos, planos, **serviços externos e custos** |
| [INSTALACAO-CPANEL.md](docs/INSTALACAO-CPANEL.md) | **instalação e atualização só pelo cPanel e navegador** (sem terminal): instalador web, atualizações pelo painel com backup e reversão, proteções, limitações |
| [HOSTGATOR.md](docs/HOSTGATOR.md) | compatibilidade do plano, instalação passo a passo, cron, homologação, atualização, migração para VPS |
| [INTEGRACOES.md](docs/INTEGRACOES.md) | WhatsApp Business (Cloud API), Asaas, IA |
| [MIGRACAO.md](docs/MIGRACAO.md) | importar os dados do armazenamento local do sistema antigo |
| [SEGURANCA.md](docs/SEGURANCA.md) · [BACKUP.md](docs/BACKUP.md) | controles de segurança, LGPD, backups e restauração |
| [AUDITORIA.md](docs/AUDITORIA.md) | trilha de auditoria: formatos v1/v2, verificação, âncora diária, chave, proteções no banco, recuperação, limitações |
| [HOMOLOGACAO.md](docs/HOMOLOGACAO.md) | roteiro de aceite antes de comercializar |

## Desenvolvimento local
```bash
composer install
cp .env.example .env    # ajuste DB_* (ou DB_CONNECTION=sqlite)
php artisan key:generate
php artisan wsf:install --name="Dono" --email=dono@exemplo.com
php artisan db:seed --class=DemoSeeder   # opcional: cliente@demo.wsfinancas.local / Demo@12345
php artisan serve
```

## Testes
```bash
php artisan test                         # SQLite em memória
DB_CONNECTION=mysql DB_DATABASE=wsf_test DB_USERNAME=... DB_PASSWORD=... php artisan test   # MySQL/MariaDB
vendor/bin/pint --test
```
Os testes cobrem: instalador web (código, CSRF, APP_KEY, bloqueio, fluxo completo com MySQL), `.env` à prova de injeção, validação e assinatura de pacotes de atualização, interpretação das mensagens (incluindo os exemplos do briefing), isolamento entre clientes e empresas (inclusive no banco), contador com empresas autorizadas, papéis, WhatsApp (assinatura do webhook, número não autorizado, confirmação, duplicidade, reentrega, desfazer/corrigir, plano e suspensão), cobrança (teste → atraso → suspensão → webhook Asaas → reativação, idempotência, baixa manual, limites, cancelamento + eliminação LGPD), recuperação de senha por e-mail, 2FA obrigatório, cabeçalhos/XSS, importação local sem duplicar, backup criptografado com restauração verificada, auditoria (JCS/RFC 8785, compatibilidade v1 dos registros reordenados pelo MySQL, transição v1→v2, adulteração, exclusão, bifurcação, rebaixamento, chave trocada, âncora, triggers, restauração sem perda), relatórios CSV/PDF e carregamento de todas as telas.

## Pacote de instalação e atualização
```bash
deploy/build-zip.sh 1.1.18 1.1.1   # → dist/ws-financas-1.1.18.zip (versão, versão mínima de origem)
WSF_UPDATE_SIGNING_KEY=... deploy/build-zip.sh 1.1.0   # assinado (chaves: php deploy/assinar-pacote.php gerar-chaves)
```
O mesmo ZIP serve para instalar (extrair no cPanel) e para atualizar pelo painel: arquivos na raiz, `vendor/` incluído,
manifesto `wsf-update.json` e `CHECKSUMS.sha256`; nunca contém `.env`, dados de `storage`, testes ou caches.

## 1.1.18 (contratação com pagamento antecipado)
- Sem teste grátis: a conta nasce **aguardando pagamento** e o acesso é liberado sozinho na confirmação do pagamento. Antes disso, navegador, API e WhatsApp ficam bloqueados, sem exceção. A cortesia é concedida só pelo proprietário.
- Cadastro em etapas para celular: dados (PF/PJ) → plano (preços mensal/anual do painel) → ativação do WhatsApp (código enviado pelo próprio cliente) → pagamento (Asaas) → liberação.
- WhatsApp: o sistema nunca inicia a conversa. Envios automáticos só com autorização, dentro da janela de 24 h ou com modelo aprovado. PARAR / RECEBER AVISOS. Diagnóstico do modo "simulado".
- IA externa desligada por padrão (estrutura mantida). API pública de planos para o site comercial. Termos e política com versão registrada no aceite. Indicadores e exclusão segura de contas de teste.
- Migração **somente aditiva** (5 tabelas novas). Relatório: [docs/RELATORIO-1.1.18.md](docs/RELATORIO-1.1.18.md). Testes: [docs/RELATORIO-TESTES-1.1.18.md](docs/RELATORIO-TESTES-1.1.18.md).

## 1.1.17 (preço por modalidade no cadastro)
- Página de cadastro: ao trocar a cobrança entre **mensal** e **anual**, o campo Plano mostra na hora o preço daquela modalidade, inclusive nos planos com e sem IA, sempre com os valores do painel do proprietário. Nenhum preço fica fixo no código.
- Trava antes do Asaas: o valor e o ciclo (`MONTHLY`/`YEARLY`) enviados têm de ser o preço do painel para a modalidade e a opção escolhidas; se não forem, nada é enviado e o fato vai para a auditoria.
- Sem migração. Planos, preços, chaves e integrações intocados.
- Relatório, testes e roteiro: [docs/RELATORIO-1.1.17.md](docs/RELATORIO-1.1.17.md).

## 1.1.16 (nova identidade visual)
- **Tema claro como padrão** para todos (não segue mais o modo escuro do aparelho). Tema escuro só por escolha, no botão de tema, com contrastes corrigidos.
- Paleta: azul `#2563EB`, verde `#059669`, fundo `#F1F5F9`, cartões brancos, textos `#1E293B`/`#475569`, vermelho para despesas e erros, laranja para avisos. Contraste **WCAG AA** em todas as 186 telas testadas (antes: 84 com falhas, a pior com 1,18 : 1 nos cartões do Planejamento).
- Cartões financeiros com ícone, número grande em uma linha e cor por significado. Barras de orçamento azul → laranja (80%) → vermelho (estourou).
- Menu lateral com ícones no computador e menu deslizante ☰ no tablet e no celular: nenhum menu rola de lado (antes: 114 telas).
- Sem migração. Cálculos, banco, permissões, integrações, auditoria, planos e preços intocados.
- Relatório, testes e roteiro: [docs/RELATORIO-1.1.16.md](docs/RELATORIO-1.1.16.md).

## 1.1.15 (lembretes de renovação + fim das mensagens espontâneas)
- **Proteção central**: o WhatsApp só envia resposta ao número que escreveu, ou o lembrete de renovação. Qualquer outro disparo é bloqueado e registrado.
- **Avisos do dia**: alertas do Planejamento, contas a pagar do dia e relatórios automáticos não são mais disparados pelo sistema. Seguem junto com a resposta à **primeira pergunta ou ao primeiro lançamento do dia**, uma única vez, para quem aceitou, e continuam visíveis no painel. Relatórios por e-mail seguem como antes.
- **Lembretes de renovação da assinatura** (30, 15, 2 e 1 dia antes, a partir das 9h no fuso do cliente):
  - só se a renovação não estiver confirmada;
  - consulta ao Asaas antes de cada envio, sem criar cobrança;
  - cancelamento automático ao confirmar o pagamento;
  - sem duplicidade e sem retroativos;
  - só para o titular, que pode desativar;
  - texto na janela de 24 h, senão o modelo de utilidade aprovado na Meta.
- Configuração e histórico em **Proprietário → Lembretes de renovação**.
- Migração **aditiva** (tabela `whatsapp_contact_prefs`). Planos, preços, credenciais e integrações intocados.
- Relatório, regras, testes e roteiro: [docs/RELATORIO-1.1.15.md](docs/RELATORIO-1.1.15.md).

## 1.1.14 (corretiva — falhas da homologação real pelo WhatsApp)
Somente correções; nenhuma funcionalidade nova, nenhuma migração, nenhum dado antigo alterado, planos/preços/credenciais intocados.
- **Regime de caixa**: conta de outro mês paga agora entra nas despesas pagas do mês do pagamento (saldo realizado e previsto), com a mesma regra no WhatsApp, no painel e nos relatórios. Competência, vencimento e data do pagamento ficam separados; lançamentos antigos não mudam.
- **Consultas nunca criam lançamentos**: anos, datas, horários e números de documento não são valores ("Quanto gastei em outubro de 2026?" não vira despesa de R$ 2.026); pergunta com valor só lança com SIM; a IA não contorna a proteção.
- **Duplicidade com contexto**: compara a natureza da conta (internet ≠ energia), ignora excluídas/recusadas e diz qual lançamento já existe; reenvio continua protegido.
- **Limite só deste mês × todo mês**: entende "somente dezembro", "este mês", "todo mês", "mensalmente"; havendo limite específico, pergunta o que alterar (1/2/3) e mostra o limite aplicado.
- **Alerta imediato** com limite, gastos, disponível e percentual (94,44%); avisos liberados quando o nível deixa de ser atingido (limite alterado, gasto excluído/corrigido), sem repetição.
- Relatório, testes, atualização/reversão e roteiro: [docs/RELATORIO-1.1.14.md](docs/RELATORIO-1.1.14.md) · checklist comercial: [docs/CHECKLIST-PUBLICACAO-COMERCIAL.md](docs/CHECKLIST-PUBLICACAO-COMERCIAL.md).

## 1.1.13 (corretiva — preparação para a publicação comercial)
Somente correções; nenhuma funcionalidade nova, nenhuma migração, planos/preços/credenciais intocados.
- **Contas a pagar**: "ainda não paguei", "tenho que pagar", "vence amanhã", "conta a pagar", "estou devendo"… ficam **em aberto** (antes podiam virar despesa paga). A IA não consegue marcar como paga o que o cliente disse não ter pago. Datas por extenso ("venceu dia 15 de outubro") viram o vencimento. A mesma conta mandada de novo pede confirmação.
- **Continuidade**: "E qto sobrou agora?" responde o saldo; uma pergunta nova e clara não é atropelada pelo contexto. Saldo mostra **realizado** e **previsto** separados.
- **Alerta imediato** ao criar/alterar um limite já comprometido (WhatsApp e painel), sem repetir o aviso nos lançamentos.
- Relatório, testes, atualização/reversão e roteiro: [docs/RELATORIO-1.1.13.md](docs/RELATORIO-1.1.13.md) · checklist comercial: [docs/CHECKLIST-PUBLICACAO-COMERCIAL.md](docs/CHECKLIST-PUBLICACAO-COMERCIAL.md).

## Novidades da 1.1.12 (consultor financeiro pelo WhatsApp — tudo opcional)
- Defeitos da homologação corrigidos:
  - "Corrija o último lançamento. O valor correto foi 65 reais" corrige, sem criar conta;
  - "todas as receitas do mês";
  - relatório mensal do mês citado, agrupado por categoria;
  - "Se eu seguir essas sugestões…" responde só a simulação;
  - listas sem o limite de 8, com "ver mais" e "mostra tudo";
  - lançamentos ≠ categorias.
- Linguagem informal ("qto", "oq tô devendo?", "e ontem?", "errei, foi 80", "apaga esse gasto"). Consultas, correções e exclusões **nunca** criam lançamentos.
- Corrigir e apagar em linguagem natural, com confirmação, lista de opções, permissões e auditoria.
- **Orçamento** por categoria e geral, mensal ou só de um mês:
  - avisos em 80%, 100% e acima, sem repetir;
  - "quanto ainda posso gastar?", "por dia" e "posso gastar 200 numa festa?".
- **Dívidas de meses anteriores** não somem: "paguei a energia de outubro" paga só outubro. Pagamento parcial, juros e desconto, com histórico.
- **Metas financeiras**: o guardado informado fica separado da economia estimada.
- **Alertas e lembretes** configuráveis por entidade: janela de 24 h, modelo da Meta, sem repetição, histórico.
- Nova tela **Planejamento** no painel.
- Migração aditiva; reversão para a 1.1.11 sem perda.
- Relatório: [docs/RELATORIO-1.1.12.md](docs/RELATORIO-1.1.12.md) · configurações: [docs/CONFIGURACOES-1.1.12.md](docs/CONFIGURACOES-1.1.12.md).

## Novidades da 1.1.11 (economia desde a primeira despesa)
- "Onde posso economizar?" responde desde a 1ª despesa: análise preliminar do mês, gastos por categoria, reduções sugeridas e economia estimada em R$ e %, projeção do mês (com 7+ dias de lançamentos) e aviso quando o histórico ainda é curto. Antes, sem um mês completo, respondia que não havia despesas suficientes.
- Período pedido respeitado (hoje, semana, mês, mês pelo nome, "de 01/11 a 15/11", "últimos 15 dias", "desde 10/11"); perguntas com período personalizado não viram lançamento.
- Continuidade: "me dê uma estimativa atual", "e nesta semana?" seguem a conversa anterior na mesma entidade; sem IA, perguntas como "estou gastando demais?" recebem a análise por regras.
- Relatório mensal com todos os gastos agrupados por categoria (com quantidade) e os que se repetiram; "relatório do mês"/"de dezembro" = mês citado; para quem está começando, o período em andamento.
- Relatório: [docs/RELATORIO-1.1.11.md](docs/RELATORIO-1.1.11.md).

## Novidades da 1.1.10 (IA no fluxo real do WhatsApp)
- A IA passa a ser acionada sempre que as regras não têm certeza (antes, só quando não entendiam nada) — corrige "paguei cento e vinte no Pix, registre" tratado como pagamento de conta.
- Valores por extenso, erros de digitação, abreviações, datas e formas de pagamento; despesa nova × pagamento de conta existente; valor perguntado quando falta; contexto ("e no mês passado?"); conversa e análises com os dados do cliente.
- Simulador do assistente no painel do proprietário e motivo do uso/não uso da IA em cada mensagem.
- Relatório: [docs/RELATORIO-1.1.10.md](docs/RELATORIO-1.1.10.md).

## Novidades da 1.1.9 (IA com vários fornecedores)
- *Proprietário → Inteligência Artificial*: Groq, OpenAI, Google Gemini, Anthropic Claude e DeepSeek; chave criptografada, modelo, teste de conexão, principal e reserva, consumo, erros e custo estimado.
- Planos **com IA e sem IA** (dois preços por plano) e planos **grátis** (sem cobrança no Asaas); sem limite de uso de IA por cliente.
- WhatsApp: "onde posso economizar?", "maiores gastos", "compare os últimos 3 meses", "saúde financeira" — números do sistema, IA só redige; centros de custo criados pelo WhatsApp e "Despesas gerais" quando o centro citado não existe.
- Relatório: [docs/RELATORIO-1.1.9.md](docs/RELATORIO-1.1.9.md).

## Novidades da 1.1.8 (número oficial do WhatsApp)
- Número oficial cadastrado pelo proprietário (*Sistema e backups → WhatsApp oficial*), exibido aos clientes; botões "Validar pelo WhatsApp" (mensagem com o código já preenchida) e "Abrir assistente financeiro no WhatsApp"; aviso claro quando não configurado.
- Relatório: [docs/RELATORIO-1.1.8.md](docs/RELATORIO-1.1.8.md).

## Novidades da 1.1.7 (controle de gastos por entidade)
- **Resumo** simplificado por CPF/CNPJ: receitas, despesas, saldo, comparação com o período anterior, metas, categorias, centros de custo e recomendações.
- **WhatsApp**: pergunta a entidade e o **centro de custo** (ou identifica pelo nome); avisos de **meta** mensal/semanal; `relatório`, `pendentes`, `aprovar 1`.
- **Funcionários**: empresas e centros de custo permitidos, **aprovação de despesas** (com limite) por administrador/gestor; pendente não é despesa efetiva; responsável registrado.
- **Relatórios automáticos** semanais (segunda) e mensais (dia 1º), um por entidade, por e-mail e/ou WhatsApp — escolhidos no cadastro.
- **Planos por faixa** de empresas (CPF do titular incluído), plano Pessoal e pedido de plano personalizado; mudança só com autorização.
- **Importação de extrato** OFX, CSV, Excel (.xlsx) e PDF (com texto), com prévia e sem duplicar.
- Relatório: [docs/RELATORIO-1.1.7.md](docs/RELATORIO-1.1.7.md).

## Novidades da 1.1.6 (2FA opcional para clientes e português completo)
- Verificação em duas etapas: obrigatória para o proprietário da plataforma; **opcional para clientes** — escolha no cadastro, ativar/desativar em *Segurança* (desativar exige senha + código). `WSF_2FA_CLIENTE_OBRIGATORIO=true` volta a exigir para administradores de cliente.
- Todas as mensagens do Laravel em português (`lang/pt_BR`): validação (ex.: "A senha deve conter pelo menos um caractere especial."), redefinição de senha, login e o layout dos e-mails.
- Relatório: [docs/RELATORIO-1.1.6.md](docs/RELATORIO-1.1.6.md).

## Novidades da 1.1.5 (segurança dos e-mails)
- Nenhuma credencial do `.env` (senha do e-mail, do banco, APP_KEY, chaves e tokens) sai em e-mail: o nome do sistema, do remetente e a marca são conferidos na inicialização e cada mensagem é inspecionada antes do envio — com credencial, o envio é bloqueado.
- *Sistema e backups → E-mail* e *Prontidão* apontam o campo do `.env` que contém credencial, sem mostrar o valor.
- Relatório: [docs/RELATORIO-SEGURANCA-EMAIL-1.1.5.md](docs/RELATORIO-SEGURANCA-EMAIL-1.1.5.md).

## Novidades da 1.1.4 (e-mail)
- Falha de SMTP não gera mais erro 500 em "Esqueci minha senha", no convite de cliente nem no cadastro de usuário: o registro é feito, o aviso aparece e o erro vai para o log com uma dica (sem a senha).
- *Sistema e backups → E-mail*: configuração conferida sem mostrar a senha, **Enviar e-mail de teste** e o último resultado; *Clientes → reenviar convite*.
- Tempo limite do SMTP (`MAIL_TIMEOUT`, padrão 15 s) abaixo do limite de execução do PHP da hospedagem.
- Relatório: [docs/RELATORIO-EMAIL-1.1.4.md](docs/RELATORIO-EMAIL-1.1.4.md).

## Novidades da 1.1.3 (diagnóstico do webhook do WhatsApp)
- Diagnóstico seguro do webhook (`storage/logs/whatsapp-AAAA-MM-DD.log` e cartão em *Sistema e backups*): chegada, assinatura (com motivo), conteúdo, processamento, resposta e status da Meta — sem conteúdo privado nem credenciais.
- Erro de banco ao gravar mensagem deixa de ser silencioso; status entregue/lida/falhou da Meta passam a ser registrados.
- Relatório: [docs/RELATORIO-WEBHOOK-WHATSAPP-1.1.3.md](docs/RELATORIO-WEBHOOK-WHATSAPP-1.1.3.md).

## Novidades da 1.1.2 (WhatsApp como ferramenta principal)
- Gasto direto pelo WhatsApp: "100 de combustível" vira despesa paga com a data do dia, categoria e resposta completa (categoria, valor, data).
- Categorias novas **Combustível** e **Refeições**; a IA classifica descrições que as regras não reconhecem (só categorias da lista).
- Consultas com dados reais: gastos por período e categoria, quanto recebeu, saldo (com a mesma conta do painel), despesas por categoria.
- Pergunta antes de lançar quando há ambiguidade (dois valores, receita × despesa, data futura/“dia 20”, sem descrição, repetição).
- Validação do número pelo próprio celular (código de 6 dígitos), limite de mensagens por número, data da mensagem respeitada, resposta a número desconhecido 1×/dia.
- Painel se atualiza sozinho ao voltar para a aba e a cada minuto.
- Detalhes: [docs/INTEGRACOES.md](docs/INTEGRACOES.md) · relatório: [docs/RELATORIO-WHATSAPP-1.1.2.md](docs/RELATORIO-WHATSAPP-1.1.2.md).

## Novidades da 1.1.1 (auditoria)
- Corrige o falso alarme "cadeia quebrada" causado pela reordenação de chaves do JSON no MySQL: os registros antigos são conferidos por compatibilidade, sem alterar nada (método registrado no relatório).
- Formato v2 (ativação manual e irreversível): HMAC sobre JSON canônico RFC 8785, com versão, chave e data UTC com microssegundos.
- Gravação serializada no banco (sem bifurcação), triggers append-only/antirrebaixamento, índice único em `prev_hash`.
- Verificação em lotes com status separados e relatório assinado; âncora diária por e-mail; health check da auditoria.
- Restauração de backup e reversão de atualização **sem perda de dados**; retenção LGPD não apaga mais a auditoria.
- Reversão pelo painel limpa os caches compilados da versão que sai; fuso `-03:00` só na conexão da aplicação.
- Detalhes e limitações: [docs/AUDITORIA.md](docs/AUDITORIA.md).

## Novidades da 1.1.0
- Instalador web que funciona **sem APP_KEY e sem terminal** (a 1.0.0 parava com erro 500): código temporário lido no servidor, HTTPS obrigatório, requisitos, geração da APP_KEY e segredos, validação do MySQL (conexão, versão, privilégios), migrações controladas, administrador principal e bloqueio definitivo.
- Atualizações pelo painel do proprietário com backup, conferência SHA-256, assinatura Ed25519 opcional, troca atômica de pastas, reversão automática e manual.
- Proteção por `.htaccess` de todas as pastas internas e arquivos sensíveis; HTTPS forçado; aplicação de migrações pendentes pela tela.
- Correção: `TRUSTED_PROXIES` (Cloudflare/proxy) agora é lido corretamente do `.env`.
O GitHub Actions (`.github/workflows/ws-financas.yml`) roda os testes em SQLite, MariaDB, MySQL 8 e Percona 5.7.44 e publica o ZIP como artefato.

## Licença
Proprietária — todos os direitos reservados.
