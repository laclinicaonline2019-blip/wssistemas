# Relatório — 1.1.18: contratação com pagamento antecipado · WS Finanças em Dia

- **Versões:** anterior **1.1.17** (produção) → nova **1.1.18**. Entregue para **aprovação**. **Nada foi instalado em produção.**
- **Pacotes:**
  - `dist/ws-financas-1.1.18.zip` (sistema) + `.sha256`. Aceita origem a partir da 1.1.1.
  - `dist/site-comercial-1.1.18.zip` (site comercial) + `.sha256`.
- **Testes:** [RELATORIO-TESTES-1.1.18.md](RELATORIO-TESTES-1.1.18.md). Registro da homologação: `dist/e2e-1.1.18.log`. Prints: `dist/prints-1.1.18/`.
- **Migração:** uma, **somente aditiva** (5 tabelas novas). Nenhuma tabela, coluna ou dado existente é alterado ou apagado. O `down()` não apaga nada.
- **Não foram alterados:** `.env`, chaves de API, configurações do Asaas, da Meta e de SMTP, cron, credenciais, chaves de criptografia, planos, preços, lançamentos e auditoria (a auditoria só recebe registros novos).

---

## 1. O que mudou

### 1.1 Fim do teste grátis — acesso somente após o pagamento

| Pedido | Como ficou |
|---|---|
| Pagamento antes do uso | A conta nova nasce **"Aguardando pagamento"** (`subscriptions.status = pending`). O acesso é liberado sozinho quando o pagamento é confirmado. |
| Textos | "Assine agora" (site e página inicial) e "Criar minha conta" (cadastro). O teste grátis foi retirado dos termos, da página inicial, do site e dos avisos. |
| O que fica acessível antes do pagamento | Contratação (plano, WhatsApp, pagamento), Assinatura e faturas, Privacidade/LGPD (exportar os próprios dados), Suporte, Segurança (senha e 2FA) e Sair. |
| Bloqueado antes do pagamento | **Navegador:** qualquer tela do sistema leva à contratação. **API** (`/app/api/*`): resposta **402**. **WhatsApp:** só orienta a concluir o pagamento; não lança nem consulta. **Rotinas:** nenhum relatório, alerta, lembrete ou resumo é enviado a essas contas; só avisos da assinatura, e mesmo esses seguem as regras do item 1.4. |
| Plano de preço zero | **Não é vendido** no cadastro, no site, na API pública nem em Assinatura, e o cliente não consegue trocar para ele, nem por chamada direta ao endpoint. Uma modalidade anual com preço zero também não é aceita. Só o proprietário atribui plano gratuito, pelo painel. |
| Conta do proprietário | Grátis, por **cortesia por prazo indeterminado** concedida pelo próprio proprietário no painel (seção 4, item 4). |
| Cortesia | **Proprietário → Clientes → (conta) → Conceder cortesia**, por **N dias** ou **indeterminada**, com motivo, e **Encerrar cortesia** quando quiser. Tudo fica registrado na auditoria e no histórico da conta. **Nenhuma cortesia é automática.** |
| Testes grátis já em andamento | **Continuam até a data de término**, como foram contratados. Nenhuma assinatura existente é alterada pela atualização (conferido na homologação). |

### 1.2 Cadastro em etapas, pensado para celular

**Dados → Plano → WhatsApp → Pagamento → Acesso liberado**, com indicador de etapas.

- **Dados**
  - Escolha clara entre **Pessoa física (CPF)** e **Pessoa jurídica (CNPJ)**.
  - CPF/CNPJ validados (dígitos verificadores).
  - Celular com DDD, e-mail e senha.
  - Aceite dos termos e da política.
  - CPF/CNPJ ou e-mail já cadastrados são recusados.
- **Plano**
  - Mostra só os **planos ativos e pagos** do tipo de pessoa, com os preços **mensal e anual lidos do banco** (painel do proprietário).
  - Um plano vindo do site já chega pré-selecionado (`?plano=…&ciclo=anual&tipo=pf`).
- **WhatsApp:** seção 1.3.
- **Pagamento**
  - "Ir para o pagamento" gera **uma única** cobrança no Asaas (Pix, boleto ou cartão).
  - A tela confere a situação a cada 5 segundos e muda sozinha para **"✅ Acesso liberado!"** quando o pagamento é confirmado.
- **Retomada:** fechou a página? Ao entrar de novo, o cadastro continua na mesma etapa.

### 1.3 Ativação do WhatsApp durante o cadastro

1. O cliente confirma o celular e, se quiser, marca a autorização de mensagens automáticas.
2. O sistema gera um **código único** (`WSF-XXXXXX`) válido por **30 minutos**. Gerar outro invalida o anterior.
3. O botão **"Ativar meu WhatsApp"** abre o WhatsApp oficial (`wa.me`) com a mensagem pronta. **É o próprio cliente que envia a primeira mensagem.**
4. Ao receber o código, o sistema confere, nesta ordem:
   - se o código existe;
   - se está dentro da validade;
   - se veio **do número informado**;
   - se esse número **não pertence a outra conta**.
   Passando em tudo, vincula o número à conta. O limite é de **10 tentativas erradas por hora** por número.
5. Botões **Gerar novo código**, **Alterar o número** e **Ativar depois**.

**Bug corrigido (código interpretado como lançamento):** a mensagem com código passa a ser tratada **antes** de qualquer interpretação financeira. Também não vira lançamento:
- um texto de validação reenviado por um número que já está validado (por exemplo "Código de validação…: 482 913");
- os números do código.

**Número duplicado:** um número validado em uma conta não pode ser ativado em outra.

### 1.4 Regras de envio pelo WhatsApp

Todas as mensagens automáticas (relatórios, lembretes, avisos de vencimento e avisos da assinatura) passam por um único caminho, o `ProactiveMessenger`. Ele só envia quando todas as condições abaixo são verdadeiras:

1. O número **já enviou uma mensagem** ao sistema. O sistema nunca inicia a conversa.
2. O número está validado e ativo.
3. Há **autorização expressa** para mensagens automáticas, dada no cadastro ou em **WhatsApp → Mensagens automáticas** no painel do cliente.
   - O cliente **cancela** respondendo **PARAR**.
   - Ele **volta a receber** respondendo **RECEBER AVISOS**.
   - Perguntas do cliente continuam sendo respondidas em qualquer caso.
4. **Janela de 24 horas da Meta.** Dentro da janela, o texto é enviado livre. Fora dela, só com **modelo (template) aprovado**, configurado em **Proprietário → Sistema → Mensagens automáticas do WhatsApp**. Sem modelo, a mensagem espera e vai junto com a próxima resposta ao cliente.
5. Conta sem acesso liberado recebe somente avisos da assinatura.

### 1.5 Por que a produção mostra o WhatsApp como "simulado" (mock)

O modo vem **só** da variável `WHATSAPP_MODE` do `.env`.

- Se ela não existe ou tem um valor diferente de `cloud`, o sistema usa o modo simulado: nada é enviado à Meta.
- Se o `.env` já tem `cloud` mas o painel ainda mostra "simulado", a configuração está em **cache** (`config:cache`) com o valor antigo.

**O que a 1.1.18 acrescenta (sem alterar o `.env`):**
- **Proprietário → Sistema → WhatsApp** passa a mostrar o diagnóstico: o valor lido do `.env` e se há cache.
- Um botão **"Recarregar configuração"** (pede a senha) limpa o cache.

**Correção:** é manual, no `.env` de produção (seção 4).

### 1.6 Asaas

- **Cobrança por plano e modalidade**
  - O valor é sempre o do painel para o plano, o ciclo (mensal/anual) e a opção de IA.
  - A trava `assertChargeMatches` (1.1.17) continua valendo antes de qualquer envio ao Asaas.
- **Sem cobrança em duplicidade**
  - Há trava por conta no "Ir para o pagamento".
  - Há marcação antes de criar a assinatura no Asaas: se a resposta se perder, a próxima tentativa **procura** a assinatura já criada em vez de criar outra.
  - Webhooks repetidos não ativam nem lançam duas vezes.
- **Liberação automática:** o webhook de pagamento confirmado é validado antes de liberar:
  - token;
  - cliente (`customer`) da conta;
  - assinatura;
  - **valor igual ao da fatura**.
  Se houver divergência, o acesso **não é liberado** e o caso fica registrado para análise.
- **Vencimento e suspensão**
  - Fatura vencida deixa a conta "em atraso".
  - Passada a carência (`WSF_CARENCIA_DIAS`, padrão **7 dias**), a conta é **suspensa**: dados preservados, sem lançamentos.
  - O pagamento reativa a conta sozinho.
  - Conta em cortesia não é suspensa.
- **Renovação:** automática pelo Asaas no mesmo ciclo. Os lembretes de renovação (1.1.15) foram mantidos e passam pelas regras do item 1.4.
- **Cancelamento:**
  - pelo cliente em **Assinatura** (senha + "CANCELAR"), com o acesso mantido até o fim do período pago;
  - ou pelo proprietário.
- **Estorno/chargeback** de pagamento confirmado: o acesso é retirado (dados preservados) e o evento fica no histórico.
- **Homologação:**
  - `BILLING_MODE=mock`, ou Asaas sandbox (`ASAAS_SANDBOX=true`) com chave de sandbox. **Nunca credenciais de produção.**
  - O "Simular pagamento" só aparece com o gateway simulado **e** fora de produção.
  - `ASAAS_URL_TESTE` (simulador local) é ignorado em produção.

### 1.7 Inteligência artificial

- A **IA externa** (Groq, OpenAI etc.) fica **desligada por padrão**: **Proprietário → Inteligência Artificial → IA externa** (liga/desliga com senha).
  - A estrutura toda (fornecedores, chaves, custos e preços com IA) foi **mantida**.
  - Com a chave desligada, nenhuma chamada externa é feita, a opção "com IA" não é vendida e o recurso não aparece no site.
- O assistente funciona com as **regras próprias**:
  - valores por extenso, erros de digitação, formas de pagamento, períodos, correções e consultas — melhorias da 1.1.10 a 1.1.14, mantidas e cobertas pelos testes;
  - **pede confirmação quando há dúvida** (baixa confiança, despesa × conta a pagar, duplicidade, pagamento parcial).
- A 1.1.18 acrescentou ao assistente:
  - prioridade absoluta do código de ativação;
  - recusa do texto de validação;
  - comandos **PARAR / RECEBER AVISOS**;
  - bloqueio antes do pagamento.

### 1.8 Site comercial (`dist/site-comercial-1.1.18.zip`)

Baseado no site enviado, com as mudanças abaixo.

- **API pública somente leitura:** `GET https://app.wsfinancasemdia.com.br/api/publica/planos`.
  - Traz só os **planos ativos e pagos** (mais os "sob consulta"): preços mensal e anual, limites, recursos e links de contratação.
  - Sem IDs internos, chaves, custos ou planos gratuitos/de cortesia.
  - `POST` devolve 405.
  - CORS só para `https://wsfinancasemdia.com.br` e `https://www.wsfinancasemdia.com.br`. Para mudar, use `WSF_SITE_ORIGINS` (opcional).
  - Cache de 60 s: o que for alterado no painel aparece no site em até 1 minuto.
- **No site**
  - Seletor **Pessoa física / Pessoa jurídica** e **Mensal / Anual**.
  - Botões **"Assine agora"** levam ao cadastro com o plano e a modalidade já escolhidos.
  - Planos desativados no painel somem sozinhos. Plano sem anual mostra "Disponível somente no plano mensal".
  - Os dados são inseridos como texto, e só são aceitos links do domínio do sistema.
  - Se a API ficar fora do ar, aparece uma mensagem com o link do cadastro.
- **Termos e privacidade**
  - `termos.html` e `privacidade.html` levam aos documentos oficiais do sistema (uma única versão).
  - `.htaccess` com HTTPS obrigatório e cabeçalhos de segurança.

### 1.9 Termos de uso e política de privacidade

- **Termos**
  - Sem teste grátis.
  - Contratação, pagamento antecipado, renovação e cancelamento.
  - **Direito de arrependimento em 7 dias** (CDC, art. 49), com reembolso integral.
  - Suspensão por falta de pagamento e estorno.
  - Regras do WhatsApp (primeira mensagem do cliente, autorização, PARAR, janela de 24 h).
  - Foro.
- **Privacidade (LGPD):**
  - dados coletados e finalidades;
  - bases legais;
  - compartilhamento com Asaas, Meta e hospedagem;
  - IA externa desligada;
  - retenção;
  - direitos do titular;
  - encarregado (DPO).
- **Dados oficiais da empresa:** **Proprietário → Sistema → Dados da empresa** (razão social, CNPJ, endereço, e-mails, DPO, foro).
  - **Nada foi inventado.** Enquanto um campo não for preenchido, o documento mostra **"[A PREENCHER: …]"**.
  - O e-mail genérico `suporte@seudominio.com.br` deixou de aparecer.
- **Aceite registrado:** documento, **versão** (`2026-12-1.1.18`), **data e hora**, IP (com hash) e navegador.
- **Revisão jurídica:** os textos foram preparados para revisão; ver seção 5.

### 1.10 Painel do proprietário

- **Indicadores** (contas de teste ficam de fora):
  - PF, PJ, ativos, aguardando pagamento, inadimplentes, cancelados, cortesia;
  - receita do mês e do ano, MRR;
  - mensagens de WhatsApp recebidas e enviadas no mês.
- **Exclusão segura de contas de teste:**
  1. marcar a conta como "teste";
  2. senha + digitar `EXCLUIR CONTA DE TESTE`.
- **A exclusão é recusada** para:
  - a conta do proprietário;
  - contas não marcadas como teste;
  - contas com pagamento recebido no Asaas de produção.
- Ao excluir, a assinatura no Asaas é cancelada, os dados da conta são apagados e a exclusão fica na auditoria.
- **Novo cliente pelo painel:** nasce aguardando pagamento, salvo se o proprietário marcar cortesia na criação.

---

## 2. Segurança e isolamento

### Acesso sem pagamento — verificado

| Via | Resultado |
|---|---|
| Navegador | Telas do sistema redirecionam para a contratação. |
| API (`/app/api/*`) | Responde 402. |
| WhatsApp | Só orientação, nenhum lançamento ou consulta. |
| Chamadas diretas aos endpoints de assinatura/plano | Não ativam plano gratuito nem modalidade de preço zero. |
| Simuladores | Desligados em produção (404). |
| Webhooks | Exigem assinatura/token. Pagamento com valor ou cliente divergente não libera. |

Corrigidos durante esta revisão:
- um plano "Grátis" ativo no banco de homologação podia ser escolhido no cadastro;
- `POST /app/assinatura` aceitava plano de preço zero.

As duas situações agora têm testes próprios.

### Isolamento entre clientes

Códigos de ativação, consentimentos, cortesias, aceites e números de WhatsApp são sempre filtrados pela conta, e um número não pode ser usado em duas contas. Há um teste específico de isolamento.

### Segredos

Nenhum token ou chave aparece em telas, logs ou relatórios. O diagnóstico do WhatsApp mostra só o modo.

---

## 3. Instalação (após a sua aprovação)

1. **Backup:**
   - **Proprietário → Backups → Criar backup**;
   - no cPanel, também um backup do banco (phpMyAdmin → Exportar) e uma cópia do `.env`.
2. Confira o SHA-256 do pacote com o arquivo `.sha256`:
   ```bash
   sha256sum ws-financas-1.1.18.zip
   ```
3. Instale o sistema:
   - **Proprietário → Atualizações → Enviar pacote** com `ws-financas-1.1.18.zip`;
   - **Analisar** deve mostrar "Pacote válido: 1.1.17 → 1.1.18";
   - **Iniciar atualização**.

   A migração cria só as 5 tabelas novas. O `.env` não é tocado.
4. Confira:
   - versão **1.1.18**;
   - **Proprietário → Sistema → Verificar auditoria**, que deve dar "íntegra";
   - entrar como cliente existente e ver que tudo continua igual.
5. Site comercial:
   - no cPanel, faça backup da pasta atual do site;
   - envie o conteúdo de `site-comercial-1.1.18.zip` para a pasta do domínio `wsfinancasemdia.com.br`, incluindo o `.htaccess`;
   - confira se os planos aparecem.

### Reversão (rollback)

**Proprietário → Atualizações → Reverter → "somente código"** (senha) volta à 1.1.17. Testado na homologação.

| Item | Depois da reversão |
|---|---|
| Tabelas novas | Ficam sem uso; não atrapalham a 1.1.17. |
| Dados | Nada é apagado. |
| Contas "aguardando pagamento" | Continuam **sem acesso** na 1.1.17 (seguro). |
| Contas pagas | Continuam ativas. |
| Contas em cortesia sem assinatura ativa | Perdem o acesso até reaplicar a 1.1.18. |

Para reaplicar, envie o pacote de novo. Reversão completa (código + banco): pelo backup do passo 1.

---

## 4. Configurações manuais (não feitas automaticamente)

| # | Onde | O quê |
|---|---|---|
| 1 | **Sistema → Dados da empresa** | Preencher razão social, CNPJ, endereço, e-mail e telefone de suporte, encarregado (DPO) e foro. Sem isso, termos e política mostram "[A PREENCHER]". |
| 2 | `.env` de produção (cPanel → Gerenciador de arquivos) | Para o WhatsApp real: `WHATSAPP_MODE=cloud`. Depois, **Sistema → WhatsApp → Recarregar configuração**. Faça uma cópia do `.env` antes. |
| 3 | Meta (WhatsApp Manager) + **Sistema → Mensagens automáticas do WhatsApp** | Aprovar modelos (templates) para relatórios, lembretes, vencimentos e avisos da assinatura e informar os nomes. Sem modelo, os avisos fora da janela de 24 h esperam a próxima mensagem do cliente. |
| 4 | **Clientes → (sua conta) → Conceder cortesia → indeterminada** | Para manter a sua própria conta de uso grátis. |
| 5 | **Planos** | Conferir que os planos à venda estão ativos e com preço. O plano "Pessoal (CPF)" está inativo e com preço zero: para vender a PF, defina preço e ative. |
| 6 | **Inteligência Artificial → IA externa** | Deixar desligada (padrão) até decidir. |
| 7 | `.env` (opcional) | `WSF_SITE_ORIGINS` só se o site usar outro domínio. `WSF_CARENCIA_DIAS` só se quiser carência diferente de 7 dias. |
| 8 | Asaas | Manter o webhook de cobranças apontando para o sistema (sem mudança). Na conta Asaas, conferir que Pix, boleto e cartão estão habilitados. |

---

## 5. Decisões que dependem de você ou do jurídico

- **Reembolso fora dos 7 dias:** o texto atual (termos, item 5) diz que, após os 7 dias, o cancelamento interrompe as renovações, o acesso vai até o fim do período pago e não há devolução proporcional, salvo falha na prestação do serviço ou previsão legal. Confirme.
- **Plano anual:** reembolso proporcional em cancelamento antecipado? Hoje segue a regra acima.
- **Carência antes da suspensão:** 7 dias.
- **Dados da empresa e DPO:** preenchimento obrigatório antes de vender (item 4.1).
- **Revisão jurídica** dos termos e da política, que estão marcados como versão `2026-12-1.1.18`. Se o texto mudar, a versão deve ser alterada para registrar novos aceites.
- **Plano para pessoa física:** definir preço e ativar o "Pessoal (CPF)", ou deixar PF contratar os planos de empresa, como hoje.
