# Checklist de homologação — itens 34 a 42

Faça no site de testes, com pagamento em modo de demonstração ou no Asaas sandbox. Marque só o que você viu funcionar.

## Preparação
- [ ] Backup do banco e das pastas
- [ ] `config.php` e `uploads` antigos mantidos
- [ ] O site abre e o admin mostra *Indicadores*, *Campanhas*, *Moderação*, *Atendimento* e *Clube de Benefícios*
- [ ] WhatsApp e e-mail da plataforma preenchidos em *Pagamentos e ajustes*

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
- [ ] Advogado conferiu termos, regulamento do clube e divulgação de preços
- [ ] Webhook do Asaas recebeu um aviso real na hospedagem
- [ ] Modelos de WhatsApp aprovados pela Meta, se for usar
- [ ] Clínicas avisadas da regra dos contatos
- [ ] Clínicas e clientes de demonstração removidos

Aprovado por: ______________________  Data: ____/____/______
