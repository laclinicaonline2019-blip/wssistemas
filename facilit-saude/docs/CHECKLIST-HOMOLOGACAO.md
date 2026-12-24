# Checklist de homologação — requisitos 1 a 42

Faça no site de testes, com pagamento em modo de demonstração ou no Asaas sandbox. Marque só o que você viu funcionar.

## Preparação
- [ ] Backup do banco e das pastas
- [ ] `config.php` e `uploads` antigos mantidos
- [ ] O site abre e o admin mostra *Indicadores*, *Campanhas*, *Moderação*, *Atendimento* e *Clube de Benefícios*
- [ ] WhatsApp e e-mail da plataforma preenchidos em *Pagamentos e ajustes*

## Instalação e dados (1, 31)
- [ ] Cópia de segurança guardada fora da hospedagem
- [ ] Quantidade de clínicas, clientes e pedidos igual à de antes
- [ ] Imagens antigas aparecem
- [ ] Admin entra com a mesma senha e o mesmo código de 2 etapas

## Página inicial e catálogo (2 a 5, 15 a 17, 21)
- [ ] Categorias com imagens; nenhum percentual de comissão visível
- [ ] Número do WhatsApp preenchido; o botão abre a conversa
- [ ] Criar uma categoria de teste com imagem, ver no site e excluir
- [ ] Clínica sugere um procedimento e o admin aprova

## Clínicas, filiais e equipe (6 a 10, 20)
- [ ] Admin cadastra uma clínica e o responsável recebe o convite
- [ ] *Gerenciar* abre o painel da clínica e aparece na auditoria
- [ ] Filial criada; funcionário só vê a unidade dele
- [ ] Clínica ativa as 2 etapas no primeiro acesso
- [ ] Planilha modelo importada, com prévia

## Comissões e pagamento (11, 24, 25)
- [ ] Tarifas do contrato Asaas preenchidas em *Taxas de comissão*
- [ ] Comissão diferente por categoria aparece certa na simulação
- [ ] Compra no Sandbox: Pix, cartão e boleto
- [ ] O aviso do Asaas chegou em *Avisos dos gateways*
- [ ] Split conferido no painel do Asaas
- [ ] Os 73 registros conferidos (`PENDENCIAS-EXTERNAS.md`)

## Pesquisa, valores e cadastro (12 a 14, 18, 19)
- [ ] Categoria, procedimento, cidade e bairro mostram só quem atende
- [ ] CEP e "Usar minha localização" funcionam no site real
- [ ] Sem entrar, nenhum valor aparece
- [ ] Cadastro pelo celular volta para o procedimento, com o preço

## Central de Orçamentos (22)
- [ ] Pedido do WhatsApp cadastrado, com documento anexado
- [ ] Proposta de duas clínicas comparada
- [ ] Cliente abre o link, paga e recebe o voucher

## Campanhas (34 e 35)
- [ ] Clínica cria uma campanha com imagem e 2 procedimentos
- [ ] Antes da aprovação, ela não aparece no site
- [ ] Depois de aprovada, aparece no carrossel
- [ ] Sem entrar na conta, nenhum preço aparece; com conta, aparece
- [ ] Trocar bairro e cidade muda a ordem
- [ ] Rolagem, setas e pausa funcionam no computador; arrastar funciona no celular
- [ ] Segunda campanha no mesmo dia é recusada, mesmo depois de remover a primeira
- [ ] Suspender tira a campanha do ar
- [ ] Destaque pago aparece como "Patrocinado"

## Compra e voucher (36 e 37)
- [ ] Compra pela campanha com o preço certo
- [ ] Antes de pagar, não há voucher
- [ ] Depois de pagar, o voucher aparece na conta e chega por e-mail com o PDF
- [ ] Impressão do PDF legível
- [ ] Celular da recepção lê o QR e mostra o voucher
- [ ] Usar pela segunda vez é recusado
- [ ] Outra clínica não consegue validar
- [ ] Pacote com sessões: cada uso desconta uma
- [ ] Pedido cancelado ou estornado: voucher recusado

## Contatos (38)
- [ ] Página da clínica sem telefone, WhatsApp, e-mail ou rede social
- [ ] Contatos aparecem só no pedido pago
- [ ] Texto com telefone é recusado
- [ ] Foto nova aparece só depois da conferência
- [ ] Mensagem de `/ajuda` chega em *Atendimento*

## Avaliação e clube (39 e 40)
- [ ] Depois do uso do voucher, chega o pedido de avaliação
- [ ] Avaliação publicada com o selo de cliente verificado
- [ ] Clínica responde em público
- [ ] Clube: campanha de benefício publicada e participante elegível premiado
- [ ] Sorteio sem autorização não publica

## Indicadores (41)
- [ ] Vistas, cliques, vendas e vouchers batem com o que você testou

## Antes de abrir ao público
- [ ] Advogado respondeu os pontos de `JURIDICO.md`
- [ ] Webhook do Asaas recebeu um aviso real na hospedagem
- [ ] Modelos de WhatsApp aprovados pela Meta, se for usar
- [ ] Clínicas avisadas da regra dos contatos
- [ ] Clínicas e clientes de demonstração removidos

Aprovado por: ______________________  Data: ____/____/______
