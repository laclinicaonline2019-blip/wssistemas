# Relatório de testes — versão 5 (24/12/2026)

**697 verificações executadas, 697 aprovadas.** Além delas, um robô seguiu os links de 410 páginas como visitante, cliente, clínica e administrador: 391 abriram e 19 foram recusadas corretamente, por serem de outro tipo de conta. Nenhum dinheiro real foi usado.

Os testes rodaram com os arquivos do próprio pacote, em PHP 8.3 e MariaDB.

## O que é real, simulado e pendente

| Tipo | O que inclui |
|---|---|
| **Real** | O sistema inteiro, com banco e navegador de verdade. Asaas **Sandbox** de verdade: cobrança, cartão de teste, Pix e boleto pagos pela simulação oficial do Asaas, split, vencimento, cancelamento, estorno, conciliação |
| **Simulado** | WhatsApp da Meta (servidor que imita). E-mail (gravado, não enviado). Aviso do Asaas: dados reais do Sandbox, enviados pelo roteiro. Distância: coordenadas gravadas. Hospedagem: Apache com as mesmas pastas |
| **Pendente, não testado** | Sua conta na HostGator. Webhook saindo do Asaas. WhatsApp oficial. Entrega de e-mail. CEP e mapa em serviço externo. Lista de cidades do IBGE. QR com câmera de celular. Mercado Pago e Cielo |

## Resultado por grupo

| Grupo | Ambiente | Passaram |
|---|---|---|
| WhatsApp, orçamentos, comissão a receber, permissões | Sistema real, em servidor de teste | 118 de 118 |
| Campanhas (34, 35) | Sistema real, em servidor de teste | 66 de 66 |
| Vouchers, contatos, avaliação, clube, indicadores (36 a 41) | Sistema real, em servidor de teste | 110 de 110 |
| Navegador: carrossel | Sistema real, em servidor de teste | 27 de 27 |
| Sorteio desligado | Sistema real, em servidor de teste | 16 de 16 |
| Categorias, catálogo, clínicas, filiais, pesquisa, comissões, 2 etapas (3 a 17, 20) | Sistema real, em servidor de teste | 72 de 72 |
| Preços, cadastro, orçamentos, importação, painel, LGPD, instalador (2, 9, 18 a 23, 26 a 28) | Sistema real, em servidor de teste | 63 de 63 |
| Conferência de telas e campos pedidos (2, 6 a 8, 13, 14, 21 a 23, 26) | Sistema real, em servidor de teste | 13 de 13 |
| Navegador: telas novas, celular, larguras de 320 a 1280 px (12, 13, 19, 29) | Sistema real, em servidor de teste | 15 de 15 |
| Segurança da versão nova (27) | Sistema real, em servidor de teste | 28 de 28 |
| Segurança: disputa de vagas, versão 1 atualizada | Sistema real, em servidor de teste | 16 de 16 |
| Desempenho com 12 mil ofertas (30) | Sistema real, em servidor de teste | 2 de 2 |
| Atualização, preservação e volta, com Apache e as pastas da HostGator (31) | Sistema real, em servidor de teste | 29 de 29 |
| Atualização a partir da versão 3 | Sistema real, em servidor de teste | 6 de 6 |
| Pagamentos e split no Asaas Sandbox (24) | Asaas Sandbox real | 39 de 39 |
| Split por procedimento, categoria e clínica, avisos, estorno, conciliação no Sandbox (11, 24, 25) | Asaas Sandbox real | 25 de 25 |
| Filial, Pix, boleto e vencimento no Sandbox (10, 11, 24, 25) | Asaas Sandbox real | 13 de 13 |
| Cadastro pela própria clínica, aprovação e suspensão (6) | Sistema real, em servidor de teste | 8 de 8 |
| Conciliação, parte 1 | Sistema real, em servidor de teste | 17 de 17 |
| Conciliação, parte 2 | Sistema real, em servidor de teste | 10 de 10 |
| Conciliação, parte 3 | Sistema real, em servidor de teste | 4 de 4 |

## Problemas achados e corrigidos nesta etapa

- A distância não filtrava a lista de clínicas.
- Uma clínica que forçasse o endereço de uma oferta ou profissional de outra recebia "tudo certo", embora nada mudasse. Agora recebe "não encontrado".
- O sistema aceitava documentos de 10 MB, mas a hospedagem está configurada para 8 MB. O limite e o aviso agora são 8 MB.
- "Meus pedidos" não tinha limite de itens.
- Algumas telas passavam da borda em celulares de 320 px.

## Desempenho

Com 306 clínicas, 12.032 ofertas e 20.019 pedidos, todas as telas medidas abriram em menos de 0,2 s no servidor de teste. A HostGator compartilhada é mais lenta; a medida real só sai lá.

## Limites conhecidos

- O sistema não lê telefones escritos dentro de imagens: a equipe confere cada foto antes de publicar.
- Na mesma compra, cada clínica ou filial tem a própria cobrança. É assim que o repasse fica separado.
- Comissão de 0% com o Asaas depende da escolha em *Taxas de comissão*: impedir a venda ou descontar a tarifa da clínica (só Pix).

## Lista completa

### WhatsApp, orçamentos, comissão a receber, permissões

- [x] login admin, clínicas e paciente
- [x] abre /admin
- [x] abre /admin/clinicas
- [x] abre /admin/clinicas/1
- [x] abre /admin/whatsapp
- [x] abre /admin/whatsapp/configurar
- [x] abre /admin/encaminhamentos
- [x] abre /admin/recebimentos
- [x] abre /admin/recebimentos/relatorio
- [x] abre /admin/premiacao
- [x] abre /painel
- [x] abre /painel/orcamentos
- [x] abre /painel/fechamentos
- [x] abre /pedir-orcamento
- [x] abre /clinica/clinica-vida-plena
- [x] abre /oferta/1
- [x] abre /termos
- [x] WhatsApp conectado
- [x] chaves do WhatsApp criptografadas e fora da tela
- [x] webhook: Meta confere o token
- [x] webhook: token errado recusado
- [x] webhook: assinatura falsa recusada
- [x] webhook: sem assinatura recusado
- [x] mensagem recebida cria o cliente
- [x] mensagem repetida não duplica
- [x] mesmo cliente com e sem o nono dígito
- [x] boas-vindas enviadas uma vez
- [x] conversa aparece para o admin
- [x] XSS por nome no WhatsApp neutralizado
- [x] XSS na mensagem neutralizado
- [x] admin cria pedido de orçamento
- [x] envia para 2 clínicas
- [x] clínica recebe pelo WhatsApp com código e link
- [x] clínica recebe no painel
- [x] clínica não abre orçamento de outra (IDOR)
- [x] clínica não altera orçamento de outra
- [x] link da clínica não mostra telefone do cliente
- [x] resposta duvidosa não vira valor
- [x] clínica não responde orçamento alheio pelo WhatsApp
- [x] clínica responde valor pelo WhatsApp
- [x] cliente avisado do orçamento com link
- [x] clínica corrige pelo painel
- [x] valores inválidos recusados
- [x] outra clínica responde pelo link
- [x] visitante no link do orçamento não recebe nenhum valor
- [x] cliente compara os 2 preços
- [x] outra conta não abre o orçamento
- [x] página do cliente com código errado: 404
- [x] cliente escolhe pagar na clínica
- [x] a outra clínica é encerrada
- [x] não dá para aceitar duas
- [x] cliente manda quanto pagou
- [x] sem cupom antes da clínica confirmar
- [x] valor diferente vira divergência, sem cupom
- [x] admin vê a divergência
- [x] admin acerta: valor e comissão corrigidos
- [x] R$ 250 geram 2 cupons (1 a cada R$ 100)
- [x] cupons enviados pelo WhatsApp
- [x] cupons na página do cliente
- [x] cliente não aumenta o valor depois
- [x] atendimento não é registrado duas vezes
- [x] pedido pelo site vai direto para a clínica
- [x] indicação registrada
- [x] robô barrado no formulário
- [x] sem autorização (LGPD) não envia
- [x] clínica pode registrar atendimento sem orçamento prévio
- [x] cupom do indicado + 1 cupom para quem indicou
- [x] relatório semanal: comissão a receber bate com os atendimentos
- [x] relatório semanal da clínica bate com o do admin
- [x] relatório quinzenal: comissão a receber bate com os atendimentos
- [x] relatório quinzenal da clínica bate com o do admin
- [x] relatório mensal: comissão a receber bate com os atendimentos
- [x] relatório mensal da clínica bate com o do admin
- [x] período em andamento não fecha sozinho
- [x] semana encerrada gera fechamento sozinho
- [x] rotina repetida não cobra de novo
- [x] clínica vê a cobrança
- [x] outra clínica não vê
- [x] clínica não dá baixa em si mesma
- [x] mudar a taxa não altera comissão já fechada
- [x] baixa parcial
- [x] baixas inválidas recusadas
- [x] venceu: clínica fica inadimplente
- [x] clínica vê o aviso de inadimplência
- [x] inadimplente não recebe cliente novo
- [x] não libera com comissão vencida
- [x] ainda não suspende antes do prazo
- [x] suspende sozinha após o prazo
- [x] 6 cliques juntos: só uma baixa vale
- [x] quitou: clínica reativada e em dia
- [x] baixa desfeita reabre a dívida
- [x] novo prazo retira a inadimplência
- [x] inadimplência manual permanece
- [x] admin retira a inadimplência manual
- [x] comissão fechada não pode ser cancelada
- [x] cancela encaminhamento em aberto
- [x] mês em andamento não sorteia
- [x] número da loteria inválido recusado
- [x] ganhador é o cupom indicado pela Loteria Federal
- [x] 2 ganhadores são pessoas diferentes
- [x] sorteio não pode ser refeito
- [x] bloqueado para clínica, paciente e visitante: /admin/whatsapp
- [x] bloqueado para clínica, paciente e visitante: /admin/encaminhamentos
- [x] bloqueado para clínica, paciente e visitante: /admin/recebimentos
- [x] bloqueado para clínica, paciente e visitante: /admin/recebimentos/relatorio?exportar=csv
- [x] bloqueado para clínica, paciente e visitante: /admin/premiacao?exportar=csv
- [x] bloqueado para clínica, paciente e visitante: /admin/whatsapp?exportar=csv
- [x] sem token CSRF é recusado
- [x] POST vindo de outro site é recusado
- [x] entrada maliciosa não quebra: /admin/whatsapp?q=' OR 1=1 --
- [x] entrada maliciosa não quebra: /admin/encaminhamentos?status=x' UNION SELECT
- [x] entrada maliciosa não quebra: /admin/recebimentos?status='&clinica='
- [x] entrada maliciosa não quebra: /admin/encaminhamentos?tipo[]=1&data[]=2&stat
- [x] entrada maliciosa não quebra: /admin/premiacao?mes=2026-99
- [x] entrada maliciosa não quebra: /admin/recebimentos/relatorio?data=abc&tipo=x
- [x] fórmula maliciosa neutralizada na planilha
- [x] 5 senhas erradas bloqueiam a conta
- [x] tentativas em massa no link são limitadas

### Campanhas (34, 35)

- [x] limite: a campanha de hoje já existente bloqueia a segunda
- [x] mensagem do limite é clara
- [x] clínica remove a própria campanha
- [x] burla: excluir e cadastrar de novo no mesmo dia não libera
- [x] campanha removida não volta por edição
- [x] burla: 4 envios ao mesmo tempo criam só 1
- [x] nova campanha espera aprovação
- [x] pendente não aparece ao público
- [x] limite não atrapalha procedimentos comuns
- [x] outra clínica não abre nem mexe
- [x] clínica não alcança a gestão do admin
- [x] admin reprova com motivo
- [x] clínica corrige a mesma campanha e ela volta para aprovação
- [x] admin aprova e entra no ar
- [x] histórico guarda cada versão
- [x] promo maior que o preço do site é recusada
- [x] período invertido é recusado
- [x] telefone no texto é recusado
- [x] zap por extenso é recusado
- [x] link no título é recusado
- [x] procedimento de outra clínica não entra
- [x] visitante não recebe valor nem desconto (página inicial)
- [x] visitante não recebe valor nem desconto (lista)
- [x] visitante não recebe valor nem desconto (campanha)
- [x] visitante não recebe valor nem desconto (JSON)
- [x] cliente com conta vê preço regular, promocional, validade e botão
- [x] finalizar mostra a campanha e o preço dela
- [x] total diferente do que o cliente viu não é cobrado
- [x] pedido sai com o preço da campanha e guarda as condições
- [x] quantidade da campanha reservada
- [x] esgotou: segunda pessoa não leva o preço promocional
- [x] cancelar devolve a quantidade da campanha
- [x] venda paga pela campanha emite voucher com o valor pago
- [x] correção não muda a venda já feita
- [x] suspensa: sai do ar e a sacola volta ao preço normal com aviso
- [x] clínica não reativa sozinha uma campanha suspensa
- [x] admin não cria sem autorização da clínica
- [x] com autorização, admin cria em nome da clínica
- [x] limite próprio da clínica (3) é respeitado
- [x] publicação automática
- [x] quarta passa do limite próprio
- [x] mais de 120 campanhas chegam em lotes, sem repetir nem faltar (127)
- [x] cidade escolhida vem primeiro
- [x] o próximo lote mantém o lugar escolhido
- [x] bairro escolhido vem primeiro
- [x] sem escolha, usa o bairro do cadastro (Aldeota)
- [x] patrocinada sobe e aparece identificada
- [x] quantidade do carrossel é configurável e patrocínio pode ser desligado
- [x] patrocínio desligado não aceita novo destaque pago
- [x] visualização e clique contados
- [x] contagem sem token de segurança é recusada
- [x] indicadores: vista, clique e venda da campanha
- [x] exporta campanhas em CSV
- [x] indicadores só para admin
- [x] imagem nova passa pela conferência mesmo na publicação automática
- [x] abre /admin/campanhas
- [x] abre /admin/campanhas/6
- [x] abre /admin/campanhas/nova?clinica=2
- [x] abre /admin/moderacao
- [x] abre /admin/atendimento
- [x] abre /admin/clube
- [x] abre /admin/clube/nova
- [x] abre /painel/campanhas
- [x] abre /painel/campanhas/nova
- [x] abre /painel/campanhas/6
- [x] abre /painel/voucher

### Vouchers, contatos, avaliação, clube, indicadores (36 a 41)

- [x] visitante: contatos ausentes em 9 páginas, JSON e metadados
- [x] cliente sem compra: contatos ausentes em 9 páginas, JSON e metadados
- [x] visitante vê nome, endereço, horário e avaliações
- [x] sem pagar, contato não aparece em /pedido/…
- [x] sem pagar, contato não aparece em /pagamento/…
- [x] sem pagar, contato não aparece em /pedido/…/status
- [x] sem pagar, contato não aparece em /sacola
- [x] sem pagar, contato não aparece em /meus-pedidos
- [x] sem pagar, contato não aparece em /minha-conta
- [x] sem pagar: nenhum voucher, nem PDF, nem QR
- [x] clínica não vê telefone do cliente antes do pagamento
- [x] pagamento confirmado emite um voucher por procedimento, sem duplicar
- [x] soma dos vouchers = valor pago
- [x] contatos liberados no pedido pago
- [x] contatos continuam fora das páginas públicas para quem pagou
- [x] outro cliente não vê o pedido, o PDF nem os contatos
- [x] visitante não abre o PDF
- [x] clínica não abre a área do cliente
- [x] meus vouchers
- [x] e-mail com o voucher em PDF anexo
- [x] WhatsApp oficial enviado porque o cliente autorizou
- [x] sem autorização, nada vai por WhatsApp ao cliente
- [x] PDF gerado
- [x] PDF contém: Maria Paciente
- [x] PDF contém: Vida Plena
- [x] PDF contém: Santos Dumont
- [x] PDF contém: 3333-1001
- [x] PDF contém: 98765-4321
- [x] PDF contém: 07h às 18h
- [x] PDF contém: Jejum de 8 horas
- [x] PDF contém: Unidade
- [x] PDF contém: Sessões
- [x] PDF contém: Pago
- [x] PDF contém: Válido até
- [x] QR do PDF é lido por leitor externo, um por voucher
- [x] QR sem dados pessoais nem procedimento
- [x] visitante que lê o QR só chega ao login, sem dados
- [x] outro cliente que lê o QR não vê nada
- [x] dono que lê o QR abre o pedido dele
- [x] clínica não autorizada não valida pelo QR
- [x] QR com selo trocado é recusado
- [x] código inventado é recusado
- [x] clínica certa lê o QR e vê voucher válido
- [x] outra clínica não consegue registrar uso
- [x] busca por código não revela voucher de outra clínica
- [x] código aceito com hífen e minúsculas
- [x] leitor de QR no computador (cola o endereço)
- [x] procedimento alterado no banco invalida o voucher
- [x] sessões alteradas também invalidam
- [x] uso registrado pelo QR
- [x] reutilização recusada
- [x] voucher usado aparece como bloqueado para a recepção
- [x] pedido de avaliação enviado (aviso, e-mail e WhatsApp)
- [x] 6 cliques juntos gastam só uma sessão do pacote
- [x] repetir a sessão 1 não consome a 2
- [x] cliente não cancela depois de usar
- [x] com sessão restante, pedido segue aberto
- [x] última sessão conclui o pedido
- [x] quarta sessão recusada
- [x] voucher de pedido cancelado e estornado não vale
- [x] contatos recolhidos após estorno
- [x] PDF depois do estorno mostra que não vale
- [x] PDF traz a situação estornado
- [x] voucher vencido ou com validade mexida não vale
- [x] validade adulterada não pode ser prorrogada
- [x] só o admin prorroga
- [x] admin prorroga e o voucher continua válido
- [x] admin libera contato em caso de segurança, com motivo registrado
- [x] recusa contato em descrição do procedimento
- [x] recusa contato em nome do procedimento
- [x] recusa contato em sobre a clínica
- [x] recusa contato em médico
- [x] recusa contato em resposta de avaliação
- [x] foto nova fica fora da página até a conferência
- [x] moderação lista a imagem
- [x] aprovada, a foto aparece
- [x] logo nova espera conferência
- [x] logo recusada não entra e a clínica é avisada
- [x] texto antigo com contato sai mascarado e entra na varredura
- [x] admin pausa o procedimento
- [x] visitante registra caso de segurança do paciente
- [x] admin responde e o cliente recebe por e-mail
- [x] não avalia antes do atendimento
- [x] outro cliente não avalia
- [x] exige as 7 notas
- [x] formulário com 7 itens, texto do clube e aviso de avaliação livre
- [x] avaliação negativa é publicada; nota do Facilit fica à parte
- [x] segunda avaliação do mesmo pedido recusada
- [x] aparece com o selo e o primeiro nome
- [x] clínica responde
- [x] clínica não esconde avaliação
- [x] admin não oculta sem motivo válido
- [x] com motivo, oculta e registra
- [x] conta com o telefone da clínica não avalia a própria clínica
- [x] sem regulamento, não publica
- [x] benefício com regulamento é publicado
- [x] sorteio disfarçado de benefício é recusado
- [x] sorteio fica bloqueado sem autorização e validação jurídica
- [x] só o número, sem validação jurídica, continua bloqueado
- [x] exige aceite do regulamento
- [x] participação registrada uma vez
- [x] sem atendimento pago e realizado não é premiado
- [x] elegível mesmo tendo avaliado com 1 estrela
- [x] não premia além da quantidade
- [x] contemplado aparece com nome curto, só porque autorizou
- [x] sem autorização, o nome some
- [x] indicadores batem com o banco
- [x] orçamento: clínica não vê telefone do cliente antes do pagamento
- [x] orçamento: resposta com telefone é recusada
- [x] orçamento: cliente fala com o Facilit, sem contato da clínica

### Navegador: carrossel

- [x] computador: começa com no máximo 2 lotes de 8
- [x] pedido no celular mostra o voucher e cabe na tela
- [x] celular: arrastar com o dedo rola
- [x] automático espera depois do toque
- [x] celular: nada passa da largura
- [x] visitante: sem valor no HTML do carrossel
- [x] 320px / cabe na tela
- [x] rolagem automática anda sozinha
- [x] 320px /campanhas cabe na tela
- [x] 320px /campanha/6 cabe na tela
- [x] 320px /ajuda cabe na tela
- [x] 320px /clube cabe na tela
- [x] 768px / cabe na tela
- [x] 768px /campanhas cabe na tela
- [x] 768px /campanha/6 cabe na tela
- [x] 768px /ajuda cabe na tela
- [x] 768px /clube cabe na tela
- [x] quem pede menos movimento não tem rolagem automática
- [x] botão de pausa para a rolagem
- [x] pausa anunciada para leitor de tela
- [x] seta avança
- [x] seta volta
- [x] novas campanhas carregam conforme avança
- [x] sem erro de script ou de política de segurança
- [x] página não passa da largura
- [x] chega até a última das 127 sem repetir
- [x] "mostrar mais" na lista

### Sorteio desligado

- [x] sorteio vem desligado de fábrica
- [x] páginas do cliente não falam de sorteio, cupom ou indicação
- [x] cliente informa o valor: confirma sem cupom
- [x] valor diferente continua aparecendo para conferir
- [x] acerto corrige a comissão, sem cupom, e volta para a mesma tela
- [x] não liga sem prêmio cadastrado
- [x] não liga sem confirmar a autorização
- [x] clínica não consegue ligar
- [x] cliente não consegue ligar
- [x] administrador liga
- [x] atendimento anterior não ganha cupom depois de ligar
- [x] ligado: 2 cupons e aviso
- [x] ligado: página mostra cupons e indicação
- [x] desligar para os cupons novos e mantém os antigos
- [x] cupons já entregues ainda podem ser sorteados
- [x] telas abrem

### Categorias, catálogo, clínicas, filiais, pesquisa, comissões, 2 etapas (3 a 17, 20)

- [x] Req. 3 as 11 categorias aparecem na página inicial, com imagem
- [x] Req. 4 cria categoria com imagem; sem "Publicada" fica rascunho com prévia
- [x] Req. 4 imagem otimizada (WEBP/JPG menor que o original)
- [x] Req. 3 categoria nova entra no site sem mexer no código
- [x] Req. 4 subcategoria
- [x] Req. 4 arquivo disfarçado de imagem é recusado
- [x] Req. 4 substitui a imagem e apaga a antiga
- [x] Req. 4 exclui categoria sem uso
- [x] Req. 4 categoria com histórico não é excluída
- [x] Req. 4 desativada some do site e das buscas
- [x] Req. 5 nome repetido (maiúscula/espaço) é barrado
- [x] Req. 4 procedimento com imagem, descrição e sinônimos
- [x] Req. 5 mesmo procedimento em clínicas com preços diferentes
- [x] Req. 5 clínica escolhe do catálogo e põe o preço
- [x] Req. 5 procedimento novo vira sugestão e não aparece antes de aprovar
- [x] Req. 5 aprovado, aparece no site
- [x] Req. 5 admin junta nome duplicado ao oficial
- [x] Req. 13 busca por abreviação/sinônimo
- [x] Req. 13 nome popular ("exame de sangue") acha hemograma
- [x] Req. 8 oferta sem histórico é excluída
- [x] Req. 8 oferta com histórico só é desativada
- [x] Req. 23 promoção com prazo muda o preço e guarda o normal
- [x] Req. 23 promoção aparece na página inicial (sem preço para visitante)
- [x] Req. 23 promoção vencida volta sozinha ao preço normal
- [x] Req. 23 promoção maior que o preço é recusada
- [x] Req. 8 pacote de procedimentos fora do limite diário
- [x] Req. 16 odontologia exige profissional com registro
- [x] Req. 16 fica aguardando conferência do registro
- [x] Req. 16 aprovado, aparece com aviso de avaliação prévia
- [x] Req. 15-17 procedimentos iniciais de fisioterapia
- [x] Req. 15-17 procedimentos iniciais de odontologia
- [x] Req. 15-17 procedimentos iniciais de estetica
- [x] Req. 15 pacote de 10 sessões
- [x] Req. 6 admin cadastra clínica, já ativa, com convite para o responsável
- [x] Req. 6 CNPJ repetido é recusado
- [x] Req. 6 CNPJ inválido é recusado
- [x] Req. 6/R20 responsável cria a senha, ativa 2 etapas e entra
- [x] Req. 20 convite não serve duas vezes
- [x] Req. 10 filial com CNPJ da matriz, endereço próprio, responsável herdado
- [x] Req. 6 admin sem autorização não muda preço da clínica
- [x] Req. 6/R7 com autorização, admin cadastra procedimento pelo painel da clínica
- [x] Req. 7 fica na auditoria com o nome do administrador
- [x] Req. 7 ao sair, perde o painel da clínica
- [x] Req. 7 relação mostra as clínicas e o botão Gerenciar
- [x] Req. 12 Odontologia > Canal > Maceió > Ponta Verde mostra só quem faz
- [x] Req. 12 listas ligadas só com o que existe
- [x] Req. 12 só Odontologia: clínicas com serviço ativo na região
- [x] Req. 13 distância: 5 km de Ponta Verde
- [x] Req. 13 distância na busca de procedimentos
- [x] Req. 13 nome da clínica e nota
- [x] Req. 14 página da clínica sem telefone/WhatsApp/e-mail
- [x] Req. 10 funcionária vê pedidos e vouchers, mas não preços, financeiro, equipe nem comissões
- [x] Req. 10 funcionária não troca para filial sem vínculo
- [x] Req. 10 responsável troca de unidade
- [x] Req. 27 responsável não entra em clínica de outro dono
- [x] Req. 27 funcionária não muda preço nem forçando o envio
- [x] Req. 27 oferta de outra clínica: 404
- [x] Req. 10 desligada perde o acesso na hora
- [x] Req. 11 exemplo do pedido: X 15/8/10 e Y 10/5/12
- [x] Req. 11 procedimento vence a categoria, e 0% é 0 (não vazio)
- [x] Req. 11 filial herda da matriz
- [x] Req. 11 regra da filial vem antes da matriz
- [x] Req. 11 voltar a herdar
- [x] Req. 11 vazio não vira zero
- [x] Req. 11 geral negociada vale onde não há regra
- [x] Req. 11 sem negociada, vale o padrão da categoria/plataforma
- [x] Req. 11 agendada não vale antes da data, e fica na lista
- [x] Req. 11 na data, passa a valer; histórico com responsável
- [x] Req. 11 clínica não altera a própria comissão
- [x] Req. 11 simulação financeira
- [x] Req. 11/R27 atendente sem a área não muda comissão
- [x] Req. 20/R27 atendente só abre atendimento

### Preços, cadastro, orçamentos, importação, painel, LGPD, instalador (2, 9, 18 a 23, 26 a 28)

- [x] Req. 2 nenhum percentual de comissão nas páginas públicas
- [x] Req. 18 visitante não recebe preço em 59 páginas (HTML, JSON, metadados, cabeçalhos)
- [x] Req. 18 mensagem combinada
- [x] Req. 18 página com preço não fica em cache público
- [x] Req. 18 comprar exige entrar
- [x] Req. 18 orçamento pelo site exige conta
- [x] Req. 18/R19 cadastro simples, sem CPF e sem 2 etapas, volta para o procedimento com o preço
- [x] Req. 19 CPF não é pedido no cadastro
- [x] Req. 19 cadastro incompleto é recusado (5 casos)
- [x] Req. 27 volta só aceita endereço do próprio site
- [x] Req. 19 confirmação do e-mail por código (código errado não passa)
- [x] Req. 20 clínica sem 2 etapas não abre nada antes de ativar
- [x] Req. 20 nem envia formulário
- [x] Req. 20 cliente entra sem 2 etapas
- [x] Req. 20 admin que troca de aparelho fica sem abrir nada até ativar de novo
- [x] Req. 20 código reserva entra uma vez só
- [x] Req. 21 textos pedidos
- [x] Req. 21 aparece com número, imagem e horário; visitante usa sem conta
- [x] Req. 21 abre o WhatsApp com a mensagem inicial
- [x] Req. 21 promessa absoluta é recusada
- [x] Req. 23 banner por cidade e agendado
- [x] Req. 27 link perigoso no banner é recusado
- [x] Req. 23/R29 admin reordena e esconde partes da página inicial
- [x] Req. 22 cadastra pedido do WhatsApp com documento; "eletro" e "hemograma" são reconhecidos
- [x] Req. 22/R27 documento guardado criptografado, fora da pasta pública
- [x] Req. 22 equipe abre o documento, com registro na auditoria
- [x] Req. 22 clínica, visitante e outro cliente não abrem
- [x] Req. 22/R27 arquivos perigosos são recusados (3 casos)
- [x] Req. 22 PDF simples entra
- [x] Req. 22 atendente responsável
- [x] Req. 22 compara preços das clínicas
- [x] Req. 22 pede proposta a várias clínicas; clínica não vê documento nem telefone
- [x] Req. 22 não envia com item sem clínica escolhida
- [x] Req. 22 combina clínicas diferentes, com validade, e gera o link
- [x] Req. 22 botão do WhatsApp leva o link, sem valores nem exames
- [x] Req. 18/R22 link sem login não mostra valores
- [x] Req. 22 cliente com conta vê os valores e vira o dono
- [x] Req. 27 outra conta não abre o mesmo link
- [x] Req. 19/R22 CPF só é pedido na hora de contratar; vira um pedido por clínica
- [x] Req. 24 cada pedido com comissão e repasse próprios
- [x] Req. 22 aprovar duas vezes não duplica pedidos
- [x] Req. 22 com um pedido pago de vários, ainda aguarda
- [x] Req. 22 tudo pago: status Pago e vouchers emitidos por clínica
- [x] Req. 22 cliente pede pelo site com foto do pedido médico
- [x] Req. 22 documento vencido é apagado do disco e orçamento expira
- [x] Req. 9 prévia não grava nada; mostra novos, atualizados e rejeitados com motivo
- [x] Req. 9 confirma e grava
- [x] Req. 9 importar de novo atualiza o preço, sem duplicar
- [x] Req. 9 planilha modelo Excel
- [x] Req. 9 lê o Excel (.xlsx)
- [x] Req. 9/R27 importação de outra clínica: 404
- [x] Req. 9 admin só importa preços com autorização da clínica
- [x] Req. 9 admin importa o catálogo, sem duplicar
- [x] Req. 27 planilha-bomba é recusada
- [x] Req. 27 planilha não lê arquivos do servidor (XXE)
- [x] Req. 26 painel com os indicadores pedidos
- [x] Req. 26 cidade e procedimento mais procurados vêm das buscas reais
- [x] Req. 28 cliente baixa os próprios dados
- [x] Req. 28 com pedido pago em andamento, a conta não fecha
- [x] Req. 28 encerra a conta: dados pessoais somem, vendas ficam
- [x] Req. 27 instalador bloqueado depois da instalação (abrir e enviar)
- [x] Req. 27 registros sem senha, CPF, token nem segredo
- [x] sem erros de PHP no registro

### Conferência de telas e campos pedidos (2, 6 a 8, 13, 14, 21 a 23, 26)

- [x] Req. 2 página inicial: pesquisa, categorias, parceiras, destaque, promoções, pacotes, WhatsApp
- [x] Req. 13 ordenar por preço só para quem entrou
- [x] Req. 13 filtros pedidos na tela
- [x] Req. 13 visitante que força ordem por preço não recebe a ordem
- [x] Req. 14 página da clínica: mapa, horários, especialidades, fotos, avaliações, procedimentos
- [x] Req. 6/R7 relação de clínicas com todas as colunas e botões
- [x] Req. 26 os 19 indicadores
- [x] Req. 23 campanhas por cidade, bairro e categoria
- [x] Req. 8 menu da clínica completo
- [x] Req. 2 associação sem percentual
- [x] Req. 21 admin altera número, imagem, título, descrição, mensagem, horário, ordem e ativação
- [x] Req. 22 os 10 status
- [x] Req. 8 clínica vê cancelamentos e estornos

### Navegador: telas novas, celular, larguras de 320 a 1280 px (12, 13, 19, 29)

- [x] ao escolher Odontologia, procedimentos e estados mudam sozinhos
- [x] segue por estado, cidade e bairro
- [x] resultado da pesquisa em cascata
- [x] "Usar minha localização" acha a clínica de Maceió e não a de Fortaleza
- [x] sem permissão, orienta usar o CEP
- [x] banners: um por vez
- [x] banners rodam sozinhos
- [x] botão pausa a rotação
- [x] quem pediu menos movimento no aparelho não vê rotação
- [x] cadastro mostra só os campos do tipo escolhido
- [x] clínica cadastra procedimento do catálogo pela tela
- [x] cadastro pelo celular volta ao procedimento já com o preço
- [x] 204 combinações de tela e largura (320 a 1280 px) sem passar da borda
- [x] nenhum erro de JavaScript nem bloqueio de segurança no navegador
- [x] imagens com descrição e campos com rótulo

### Segurança da versão nova (27)

- [x] 45 telas do administrador fechadas para visitante
- [x] 45 telas do administrador fechadas para cliente
- [x] 45 telas do administrador fechadas para clínica
- [x] 31 telas da clínica fechadas para visitante e cliente
- [x] 49 envios do administrador recusados para os outros perfis
- [x] CSRF: 115 formulários recusam envio sem o código da sessão
- [x] SQL injetado em 19 filtros da pesquisa não tem efeito (114 tentativas x 2 telas)
- [x] SQL injetado nas buscas do administrador
- [x] código malicioso gravado aparece só como texto em 18 telas
- [x] cabeçalhos de proteção
- [x] cliente não abre pedido, compra, pagamento nem voucher de outro
- [x] clínica não abre pedido de outra; a dona abre
- [x] clínica não altera oferta, profissional nem pedido de outra (6 rotas)
- [x] campos extras no formulário não mudam comissão, matriz, destaque nem dono
- [x] cliente não vira administrador pelo formulário
- [x] admin fora do modo Gerenciar não usa o painel da clínica
- [x] senha errada em série: conta trava e o endereço é limitado
- [x] código de 2 etapas não pode ser adivinhado
- [x] o mesmo código de 2 etapas não entra duas vezes
- [x] cookie de sessão protegido (HttpOnly, SameSite)
- [x] sessão troca de número ao entrar
- [x] sessão encerrada não serve mais
- [x] recuperar senha não revela quem tem conta
- [x] aviso de pagamento sem a senha é recusado
- [x] aviso com conteúdo inválido não derruba
- [x] segredos no banco ficam criptografados ou embaralhados
- [x] página de erro não mostra detalhes internos
- [x] sem erro de PHP ou SQL durante os ataques

### Segurança: disputa de vagas, versão 1 atualizada

- [x] atualização da versão antiga com 8 acessos juntos
- [x] dados antigos preservados
- [x] sessão antiga continua e telas novas abrem
- [x] 4 pessoas disputam a última vaga: só 1 consegue
- [x] paciente não vê pedido de outro
- [x] preço adulterado no formulário é ignorado
- [x] PHP disfarçado de foto é recusado
- [x] cabeçalho X-Content-Type-Options
- [x] cabeçalho X-Frame-Options
- [x] cabeçalho Content-Security-Policy
- [x] cookie de sessão protegido (HttpOnly, SameSite)
- [x] arquivo interno inacessível /../facilit-app/app/config.php
- [x] arquivo interno inacessível /facilit-app/app/config.php
- [x] arquivo interno inacessível /.env
- [x] arquivo interno inacessível /.git/config
- [x] instalador travado depois de instalado

### Desempenho com 12 mil ofertas (30)

- [x] 27 telas com volume grande abrem em menos de 1 s
- [x] nenhuma tela passa de 600 KB de HTML

### Atualização, preservação e volta, com Apache e as pastas da HostGator (31)

- [x] Apache + .htaccess: v4 abre com as pastas da HostGator
- [x] v4: admin já usa 2 etapas
- [x] cópia de segurança do banco e dos arquivos
- [x] extrai o pacote de atualização por cima
- [x] v4 vira v5 sozinha com 8 acessos juntos (0.2 s)
- [x] nenhuma linha de usuários, pedidos, vouchers, clínicas, ofertas, avaliações, comissões ou financeiro mudou
- [x] config.php, chave de criptografia e .htaccess do cPanel intactos
- [x] imagens enviadas continuam
- [x] configurações do Asaas e comissão negociada continuam
- [x] admin já logado continua dentro
- [x] 2 etapas antigas continuam funcionando
- [x] responsável antigo entra com a mesma senha e ativa as 2 etapas
- [x] pedido antigo abre, com voucher e QR
- [x] voucher antigo é usado na clínica
- [x] pedido que estava aguardando é pago depois da atualização
- [x] páginas públicas no Apache, inclusive .json
- [x] pedidos/novos.json da clínica no Apache
- [x] arquivos internos bloqueados no Apache
- [x] PHP dentro de uploads não executa
- [x] repetir a atualização não duplica nada
- [x] volta rápida (só arquivos): v4 funciona com o banco novo
- [x] volta rápida: vendas feitas na v5 continuam
- [x] volta rápida: admin e clínica entram
- [x] volta rápida: v4 vende
- [x] atualizar de novo depois da volta
- [x] volta completa: banco idêntico ao de antes
- [x] volta completa: v4 abre e admin entra
- [x] e a atualização funciona outra vez
- [x] sem erros de PHP

### Atualização a partir da versão 3

- [x] v3 (entregue) atualiza sozinha para v5
- [x] dados anteriores preservados
- [x] pedido já pago recebe vouchers, mantendo o código entregue
- [x] pedido antigo abre com QR
- [x] código antigo é aceito na clínica
- [x] avaliações antigas continuam na página

### Pagamentos e split no Asaas Sandbox (24)

- [x] chave do Asaas gravada criptografada
- [x] compra gera cobrança no Asaas
- [x] valor da cobrança igual ao do pedido
- [x] split enviado: valor e carteira da clínica corretos
- [x] split fecha: clínica + comissão = total
- [x] Pix copia e cola na tela de pagamento
- [x] vaga reservada
- [x] aviso falso do Asaas é recusado
- [x] pagamento com cartão de teste aprovado no sandbox
- [x] aviso do Asaas aprova o pedido (e repetido não duplica)
- [x] clínica vê o pedido pago
- [x] clínica aceita
- [x] marcação do horário
- [x] remarcação
- [x] não marca em data passada
- [x] paciente não cancela sozinho depois de agendado
- [x] outra clínica não mexe no pedido
- [x] voucher errado recusado
- [x] atendimento confirmado pelo voucher
- [x] pagar pelo site exige login
- [x] orçamento vira cobrança no Asaas com split de R$ 272 enviado
- [x] clicar de novo não gera segunda cobrança
- [x] clínica não lança como pago no balcão o que está no site
- [x] atendido: comissão do split (R$ 48) sem cobrança extra
- [x] pago pelo site: 3 cupons automáticos
- [x] relatório semanal: comissão do split confere
- [x] relatório quinzenal: comissão do split confere
- [x] relatório mensal: comissão do split confere
- [x] cancela pedido não pago e devolve a vaga
- [x] cobrança também é cancelada no Asaas
- [x] pedido expirado: vaga volta e cobrança é cancelada
- [x] Asaas fora do ar no cancelamento: sistema tenta de novo sozinho
- [x] cancelar pedido pago estorna no Asaas
- [x] aviso de estorno não devolve a vaga duas vezes
- [x] estornado sai do relatório de comissão
- [x] estorno manual avisado depois: vira estornado sem dobrar a vaga
- [x] estorno que falha aparece para o admin
- [x] admin registra a devolução manual
- [x] 5 cancelamentos juntos devolvem a vaga uma vez só

### Split por procedimento, categoria e clínica, avisos, estorno, conciliação no Sandbox (11, 24, 25)

- [x] uma compra com 3 unidades vira 3 pedidos na mesma compra
- [x] cada unidade com a própria cobrança e o próprio split no Asaas
- [x] comissão por procedimento e por categoria na mesma cobrança (18% + 25%)
- [x] clínica 2 com 7%
- [x] pedido guarda o ambiente (sandbox)
- [x] mudar a comissão não altera venda já feita
- [x] pagamento aprovado no Sandbox
- [x] 6 avisos iguais ao mesmo tempo: um registro, um voucher por procedimento
- [x] as outras unidades continuam aguardando
- [x] vencimento ou exclusão que chega atrasado não desfaz pedido pago
- [x] valor diferente do pedido não libera
- [x] cobrança excluída no Asaas encerra o pedido
- [x] cobrança vencida encerra o pedido
- [x] estorno real no Sandbox
- [x] aviso de estorno marca pedido e vouchers
- [x] confirmação que chega depois do estorno não reativa
- [x] reprocessar aviso consulta o Asaas e não muda nada indevido
- [x] comissão 0%: venda impedida com mensagem clara (regra "impedir")
- [x] comissão 0% com tarifa por conta da clínica: Asaas aceita, só Pix, repasse = total - 1,99
- [x] comissão que só cobre o Pix: cobrança sai só por Pix
- [x] comissão normal: Pix, cartão e boleto liberados no Asaas
- [x] conciliação roda no Sandbox
- [x] pagamentos sem pedido são explicados e ficam separados
- [x] marcar em lote não apaga nada
- [x] em produção, os registros do Sandbox não aparecem como pendência

### Conciliação, parte 1

- [x] clínica grava o Wallet ID pelo painel
- [x] boleto pago e repassado: confere
- [x] cartão: confere, com data do repasse
- [x] aviso perdido: acusa pago no Asaas e oferece corrigir
- [x] aguardando pagamento: em andamento
- [x] corrigir marca como pago e passa a conferir
- [x] pagamentos sem pedido no sistema são apontados
- [x] estorno feito no painel do Asaas é percebido
- [x] corrigir marca como estornado e confere
- [x] valor diferente é apontado
- [x] repasse diferente é apontado
- [x] pedido expirado com cobrança aberta é apontado
- [x] corrigir cancela a cobrança no Asaas
- [x] carteira trocada é apontada
- [x] estornado aqui e não no Asaas é apontado
- [x] pago aqui e não no Asaas é apontado
- [x] diferença corrigida volta a conferir

### Conciliação, parte 2

- [x] clínica grava o Wallet ID pelo painel
- [x] "Já resolvi" permanece após nova conferência
- [x] repetir não duplica linhas
- [x] se o problema muda, volta para a lista
- [x] líquido da tela = extrato do Asaas
- [x] totais da tela fecham (pago = clínica + tarifa + líquido)
- [x] planilha traz todos os pedidos
- [x] filtros abrem
- [x] bloqueado para clínica, paciente e visitante
- [x] sem CSRF é recusado

### Conciliação, parte 3

- [x] clínica grava o Wallet ID pelo painel
- [x] cliente que pagou duas vezes é apontado
- [x] conferir só esse pedido não esconde o pagamento repetido
- [x] rotina diária (cron) funciona

### Filial, Pix, boleto e vencimento no Sandbox (10, 11, 24, 25)

- [x] filial sem regra herda a da matriz (14%) e o split sai certo
- [x] regra própria da filial (9%) vence a da matriz, no split real
- [x] PIX: cobrança do sistema aceita a forma no Asaas
- [x] PIX: split continua igual
- [x] PIX: pago pela simulação oficial do Sandbox
- [x] PIX: sem aviso, ainda não há voucher
- [x] PIX: aviso libera o pedido e o voucher
- [x] BOLETO: cobrança do sistema aceita a forma no Asaas
- [x] BOLETO: split continua igual
- [x] BOLETO: pago pela simulação oficial do Sandbox
- [x] BOLETO: sem aviso, ainda não há voucher
- [x] BOLETO: aviso libera o pedido e o voucher
- [x] cobrança vencida de verdade no Sandbox encerra o pedido

### Cadastro pela própria clínica, aprovação e suspensão (6)

- [x] clínica se cadastra pelo site e fica pendente
- [x] depois do cadastro, precisa ativar as 2 etapas
- [x] pendente não aparece ao público
- [x] administradores recebem o aviso
- [x] aprovar: situação ativa, página pública 200
- [x] suspender: situação suspensa, página pública 404
- [x] aprovar: situação ativa, página pública 200
- [x] aprovar e suspender ficam na auditoria
