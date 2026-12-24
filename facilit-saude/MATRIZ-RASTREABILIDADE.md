# Matriz de rastreabilidade

Cobre os itens **34 a 42** do complemento. Os itens 1 a 33 não chegaram nesta conversa; quando forem enviados, entram aqui.

Os caminhos começam em `facilit-app/app/`, salvo indicação. Colunas de teste: **C** campanhas, **V** vouchers e contatos, **N** navegador, **A** Asaas de testes (sandbox). A lista de cada grupo está em `TESTES.md`.

## 34. Carrossel de campanhas

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Horizontal, responsivo, imagens, clínica, procedimento, preços, validade, botão | views/partials/campaign_carousel.php, campaign_card.php | N | Feito |
| Rolagem automática, manual no celular, setas e pausa | public_html/assets/js/app.js | N | Feito |
| Quantidade configurável, sem limite fixo; carregamento progressivo | lib/Campanhas.php (vitrine), /campanhas/mais.json | C, N | Feito |
| Prioridade por cidade, bairro e localização | Campanhas::local, vitrine | C | Feito |
| Patrocinados identificados, só quando permitidos | Admin → Campanhas | C | Feito |
| Preço e desconto só para cliente autenticado | views/partials/price.php (o servidor não envia o valor) | C, N | Feito |

## 35. Uma campanha por dia por clínica

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Cadastro com todos os campos pedidos | Painel → Campanhas, views/partials/campaign_form.php | C | Feito |
| Aprovar, reprovar, suspender, destacar, ordenar | Admin → Campanhas | C | Feito |
| Criar em nome da clínica, com autorização dela | CampaignController::adminSave | C | Feito |
| Limite padrão 1, limite por clínica, publicação automática ou com aprovação | Admin → Campanhas → Regras | C | Feito |
| Impedir burla por exclusão e recadastro | Campanhas::salvar (conta removidas, trava por clínica) | C | Feito |
| Corrigir preservando histórico e vendas feitas | tabela campaign_history, cópia no item do pedido | C | Feito |
| Limite não afeta procedimentos e pacotes comuns | ClinicController::offerSave | C | Feito |

## 36. Compra direta pelo Facilit

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Pesquisa → clínica → preço → carrinho → pagamento → confirmação → voucher → uso → avaliação | CustomerController, Orders, Vouchers, Reviews | C, V, A | Feito |
| Sem voucher antes da confirmação do pagamento | Orders::markPaid, Vouchers::issue | V, A | Feito |

## 37. Voucher digital

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Um por procedimento ou pacote, com todos os dados pedidos | lib/Vouchers.php, lib/Pdf.php, lib/Qr.php | V | Feito |
| Área do cliente, e-mail com PDF e PDF para impressão | /meus-vouchers, /pedido/…/voucher.pdf | V | Feito |
| WhatsApp oficial, só com autorização do cliente | WhatsApp::paraCliente | V (servidor que imita a Meta) | Feito |
| Validação por QR ou código, só pela clínica responsável | Painel → Validar voucher | V | Feito |
| Contra falso, duplicado, reuso, cancelado, estornado e alterado | Vouchers::bloqueio, assinatura HMAC | V | Feito |
| QR sem dados pessoais | Vouchers::link (código e selo) | V | Feito |
| Sessões controladas uma a uma | tabela voucher_uses | V | Feito |

## 38. Restrição dos contatos

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Dados públicos liberados e contatos retirados no servidor, JSON e metadados | lib/Contatos.php | V | Feito |
| Dúvidas e negociação com a equipe Facilit | /ajuda, Admin → Atendimento, orçamentos | V | Feito |
| Liberação após pagamento, só ao cliente daquele pedido | Contatos::doPedido | V | Feito |
| Bloqueio de contato em textos; moderação de imagens | Contatos::exigir, Admin → Moderação | V, C | Feito |
| Reclamação e segurança do paciente sempre abertas | /ajuda, liberação pelo admin com motivo | V | Feito |

## 39. Avaliação após o atendimento

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Pedido automático após o uso do voucher | Reviews::pedir | V | Feito |
| Sete itens de 1 a 5 e comentário opcional | Reviews::CRITERIOS e PLATAFORMA | V | Feito |
| Só compra confirmada e atendimento validado; selo | Reviews::podeAvaliar, SELO | V | Feito |
| Sem duplicada nem da própria clínica | Reviews::propria | V | Feito |
| Resposta da clínica e moderação que não esconde críticas | Admin → Avaliações (motivo obrigatório) | V | Feito |

## 40. Clube de Benefícios

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Todos os campos configuráveis pelo admin e histórico | Admin → Clube de Benefícios | V | Feito |
| Só pagos e realizados; independe de nota ou comentário | lib/Clube.php | V | Feito |
| Divulgação dos contemplados com privacidade | Clube::contemplados | V | Feito |
| Sorteio bloqueado sem autorização e validação jurídica | Clube::pendencias | V | Feito |

## 41. Indicadores

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Todos os indicadores pedidos, com período e planilha das campanhas | Admin → Indicadores | C, V | Feito |

## 42. Testes obrigatórios

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Os 17 testes pedidos | TESTES.md, primeira parte | C, V, N | Feito |

## Pendências que não dependem de programação

| Item | O que falta |
|---|---|
| 34 | Parecer jurídico sobre divulgação de preço e desconto em saúde |
| 37 | Número oficial e modelos aprovados na Meta para enviar por WhatsApp |
| 38 | Conferir as imagens que as clínicas enviarem |
| 40 | Autorização e validação jurídica antes de qualquer sorteio |
