# Matriz de rastreabilidade — requisitos 1 a 42

Os caminhos começam em `facilit-app/app/`, salvo indicação.

**Testes** (listas em `RELATORIO-TESTES.md`; todos os executados passaram):

| Sigla | Grupo |
|---|---|
| N1, N2 | Requisitos novos |
| T | Conferência de telas e campos |
| W, N | Navegador real |
| SG | Segurança |
| A | Asaas Sandbox |
| HG | Atualização e volta, com as pastas da HostGator |
| C | Campanhas |
| V | Vouchers, contatos, avaliação, clube |
| CL | Cadastro, aprovação e suspensão de clínica |
| R | Regressão da versão anterior |

**P1 a P11** são as pendências de `PENDENCIAS-EXTERNAS.md`. "Feito" quer dizer programado e testado, menos onde a linha diz o contrário.

## 1. Preservação

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Mesmo código e banco, sem reconstrução; Asaas, webhook, split e conciliação mantidos | todo o projeto | HG, A, regressão | Feito |
| Migrações versionadas e seguras | database/upgrade-2 a 5.sql, lib/Upgrade.php | HG | Feito |
| PHP 8.3, MySQL, HostGator | pacote sem dependências | HG | Feito; conferir na conta real (P1) |

## 2. Página inicial

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Pesquisa, categorias com imagens, clínicas, destaque, promoções, pacotes, WhatsApp | views/public/home.php | T, N2, W | Feito |
| Banners rotativos | lib/Banners.php, assets/js/app.js | W | Feito |
| Sem percentual de comissão em páginas públicas | views/public/home.php, for_clinics; condições só no painel | N2, T | Feito |

## 3. Categorias

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| As 11 categorias; novas sem mexer no código | database/CatalogoInicial.php, Admin → Serviços e Categorias | N1 | Feito |

## 4. Categorias, serviços e imagens

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Criar, editar, imagem, sinônimos, comissão, ordem, destaque, ativar, excluir, prévia | CatalogController, views/admin/categories.php | N1 | Feito |
| Upload seguro e otimização | helpers.php (save_image_upload) | N1, SG | Feito |

## 5. Catálogo mestre

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Cadastro único, preço por clínica, sugestão com aprovação, sem duplicar | lib/Procedimentos.php, lib/Ofertas.php | N1 | Feito |

## 6. Clínicas pelo administrador

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| + Cadastrar Clínica Parceira, filiais, editar, aprovar, suspender, reativar | PartnerController::adminForm, AdminController | N1, T, CL | Feito |
| Acessos, permissões, procedimentos e preços com autorização | lib/Clinicas.php, botão Gerenciar | N1 | Feito |
| Cadastro pela própria clínica | /associar-clinica | R, CL | Feito |

## 7. Relação de clínicas

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Todas as colunas e botão Gerenciar | views/admin/clinics.php | T, N1 | Feito |
| Auditoria das alterações | Security::audit | N1 | Feito |

## 8. Painel da clínica

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Dados, fotos, procedimentos, preços, promoções, pacotes, sessões, disponibilidade, validade | ClinicController, lib/Ofertas.php, lib/Promos.php | N1, W, T | Feito |
| Vendas, recebimentos, comissões, cancelamentos, vouchers, campanha | /painel/financeiro, /comissoes, /voucher, /campanhas | T, V, C | Feito |
| Não altera a própria comissão nem vê outra clínica | Auth::requireClinic | N1, SG | Feito |

## 9. Importação

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Modelo, Excel e CSV, prévia, validação, duplicados, preços, relatório | lib/Importacao.php, lib/Planilha.php | N2 | Feito |

## 10. Filiais

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Unidade com tudo próprio; responsável troca de unidade; funcionário só na vinculada | tabela clinic_users, clinics.matriz_id, /painel/unidades, /painel/equipe | N1 | Feito |

## 11. Comissões

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Níveis, hierarquia, herança, 0% diferente de vazio | lib/Commission.php (resolver) | N1, A | Feito |
| Histórico, vigência, agendamento, responsável, simulação | tabelas commission_rules e commission_changes | N1 | Feito |
| Venda mantém a comissão; split usa a da venda | Orders, AsaasGateway | A | Feito |
| Comissão menor que a tarifa | lib/Tarifas.php: impede com mensagem ou desconta da clínica | A | Feito; conferir tarifas do contrato (P3) |

## 12. Pesquisa hierárquica

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Categoria, procedimento, estado, cidade, bairro | lib/Catalog.php, /buscar/opcoes.json | N1, W | Feito |

## 13. Pesquisa geográfica

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Local, distância, nome, filtros, sinônimos | lib/Catalog.php, lib/Geo.php | N1, T, W | Feito |
| CEP e coordenadas automáticas | lib/Geo.php (serviços externos) | Não testado | Feito; **testar no servidor (P7)** |
| Ordenar por preço só com login | PublicController::search | T | Feito |

## 14. Clínicas Parceiras

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Menu, lista e página individual | /clinicas, /clinica/… | N1, T | Feito |
| Sem contatos antes do pagamento | lib/Contatos.php | N1, V | Feito |

## 15. Fisioterapia

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Procedimentos e pacotes de sessões ligados ao voucher | database/CatalogoInicial.php, lib/Vouchers.php | N1, V | Feito |

## 16. Odontologia

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Procedimentos, avaliação prévia avisada, registro conferido | database/CatalogoInicial.php, lib/Ofertas.php | N1 | Feito; jurídico (P4) |

## 17. Estética

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Procedimentos e habilitação profissional | database/CatalogoInicial.php, lib/Ofertas.php | N1 | Feito; jurídico (P4) |

## 18. Valores só com login

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Mensagem combinada; volta ao ponto da consulta | partials/price.php, AuthController | N2, W | Feito |
| Retirado no servidor, JSON, metadados e cache | Catalog::limpa, páginas com preço sem cache público | N2, C | Feito; jurídico (P4) |

## 19. Cadastro simples

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Campos pedidos, CPF só na compra, confirmação de contato, recuperação de senha | views/auth/register.php, AuthController | N2, W, SG | Feito; e-mail real (P6) |

## 20. Duas etapas

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Obrigatória para admin e clínica; clientes não | Auth, SecurityController | N1, N2, SG | Feito |

## 21. WhatsApp

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Banner, textos, botão, visitante sem cadastro | partials/whats_banner.php | N2 | Feito |
| Admin altera os oito itens | Admin → Página inicial e banners | T, N2 | Feito; preencher o número |

## 22. Central de Orçamentos

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Todas as ações e os 10 status | lib/Central.php, CentralController | N2, T | Feito |
| Documentos protegidos e com prazo | lib/Documentos.php | N2 | Feito |

## 23. Promoções, campanhas e pacotes

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Mantém 34 e 35; promoção e pacote fora do limite | lib/Promos.php, lib/Campanhas.php | C, N1 | Feito |
| Banners, agendamento, ordem da página, filtros | Admin → Página inicial e banners, /campanhas | N2, T, C | Feito |
| Preço promocional verdadeiro e com validade | tabela price_history | N1 | Feito |

## 24. Pagamentos e split

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Pix, cartão, boleto, cancelamento, estorno, sem cobrança dobrada, conciliação | gateways/AsaasGateway.php, lib/Orders.php | A (Sandbox real) | Feito |
| Split por procedimento, categoria, clínica e filial | lib/Commission.php | A (Sandbox real) | Feito |
| Clínicas diferentes na mesma compra | uma cobrança por unidade, lib/Orders.php | A, N2 | Feito |

## 25. Webhooks e conciliação

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Cinco eventos, senha, repetido, fora de ordem, reprocessar | AsaasGateway::handleWebhook, Admin → Avisos dos gateways | A | Feito; aviso enviado pelo Asaas (P2) |
| Indicador de 73 | PENDENCIAS-EXTERNAS.md | consulta ao Sandbox | Explicado; confirmar na sua tela |
| Separar demonstração, Sandbox e produção | coluna ambiente | A | Feito |

## 26. Painel administrativo

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Os 19 indicadores | lib/Indicadores.php, /admin, /admin/indicadores | N2, T | Feito |

## 27. Segurança

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Auditoria dos 18 pontos; instalador; registros | RELATORIO-SEGURANCA.md | SG, N1, N2 | Feito |

## 28. LGPD e jurídico

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Impedimentos por categoria | JURIDICO.md | leitura | Documentado; parecer (P4) |
| Baixar dados, encerrar conta, prazo de documentos | CustomerController, lib/Documentos.php | N2 | Feito |
| Sorteio bloqueado; avaliação voluntária | lib/Clube.php, lib/Reviews.php | V, sorteio desligado | Feito |

## 29. Design

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Celular, carrossel, pesquisa, painéis | assets/css/app.css, assets/js/app.js | W, robô de páginas | Feito |

## 30. Testes

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Todos os itens, separados em real, simulado e pendente | RELATORIO-TESTES.md | todos | Feito |

## 31. HostGator

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Atualização sem reinstalar, tudo preservado | pacote de atualização, MANUAL-ATUALIZACAO.md | HG | Feito; executar na conta real (P1) |

## 32. Entregáveis

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Pacotes, manuais, relatórios, checklist, pendências, SHA-256, matriz | pasta docs | conferência dos zips | Feito |

## 33. Instrução final

| Requisito | Onde está | Teste | Situação |
|---|---|---|---|
| Tudo implementado, 34 a 42 mantidos, matriz única | este documento | regressão | Feito |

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
| Os 17 testes pedidos | RELATORIO-TESTES.md | C, V, N | Feito |
