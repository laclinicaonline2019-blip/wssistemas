# Relatório de testes — Facilit Saúde

Ambiente: Apache 2.4 + PHP 8.3 (mod_php) + MariaDB 10.11 — mesma pilha da HostGator — com o pacote instalado pelo instalador web, código fora da public_html.

**Resultado: 130 de 130 testes passaram.**

Além destes, foram conferidos: formato das cobranças com split enviadas a Asaas, Mercado Pago e Cielo (14 verificações, com respostas simuladas dos gateways), confirmação por webhook do Asaas (inclusive aviso duplicado), e acesso direto a arquivos sensíveis pelo navegador (uploads/*.php, .htaccess, .user.ini, install.php após instalar, listagem de pastas, métodos TRACE/PUT — todos bloqueados).

| # | Teste | Resultado |
|---|---|---|
| 1 | GET / 200 | OK |
| 2 | GET /buscar 200 | OK |
| 3 | GET /categoria/exames-laboratoriais 200 | OK |
| 4 | GET /clinica/clinica-vida-plena 200 | OK |
| 5 | GET /para-clinicas 200 | OK |
| 6 | GET /como-funciona 200 | OK |
| 7 | GET /termos 200 | OK |
| 8 | GET /entrar 200 | OK |
| 9 | GET /cadastro 200 | OK |
| 10 | GET /associar-clinica 200 | OK |
| 11 | busca por exame encontra resultado | OK |
| 12 | visitante NÃO vê o preço com desconto | OK |
| 13 | visitante vê o convite para cadastrar | OK |
| 14 | filtro por bairro funciona | OK |
| 15 | busca por médico funciona | OK |
| 16 | filtro por especialidade responde | OK |
| 17 | avaliações públicas com resposta da clínica | OK |
| 18 | estrelas por critério de qualidade aparecem | OK |
| 19 | recusa CPF inválido | OK |
| 20 | recusa senha fraca | OK |
| 21 | cadastro do paciente | OK |
| 22 | paciente logado vê o preço com desconto | OK |
| 23 | home sugere clínicas do bairro do paciente | OK |
| 24 | armadilha anti-robô bloqueia cadastro automático | OK |
| 25 | adiciona procedimento à sacola | OK |
| 26 | sacola avisa ao misturar clínicas (um pedido por clínica, como iFood) | OK |
| 27 | quantidade negativa remove o item (não gera valor negativo) | OK |
| 28 | quantidade absurda é limitada a 10 | OK |
| 29 | cupom inválido recusado | OK |
| 30 | cupom BEMVINDO10 aplicado | OK |
| 31 | tela de finalizar | OK |
| 32 | pedido criado aguardando pagamento | OK |
| 33 | subtotal vem do banco (não do navegador) | OK |
| 34 | desconto do cupom limitado à comissão da plataforma | OK |
| 35 | split fecha: total = comissão + parte da clínica | OK |
| 36 | clínica recebe o valor cheio quando o cupom é da plataforma | OK |
| 37 | vaga reservada (estoque baixou) | OK |
| 38 | página de pagamento (modo demonstração) mostra o split | OK |
| 39 | pagamento aprovado muda o pedido para pago | OK |
| 40 | voucher com código aparece para o paciente | OK |
| 41 | uso do cupom contabilizado | OK |
| 42 | cupom de primeira compra não pode ser reusado | OK |
| 43 | login da clínica cai no painel | OK |
| 44 | feed de novos pedidos (alerta sonoro) detecta o pedido | OK |
| 45 | pedido aparece na coluna "Novos" | OK |
| 46 | clínica aceita o pedido | OK |
| 47 | clínica agenda o atendimento | OK |
| 48 | paciente vê mensagem e agendamento no chat | OK |
| 49 | clínica recebe a mensagem do paciente | OK |
| 50 | clínica tem o contato do paciente após o pagamento | OK |
| 51 | voucher errado é recusado | OK |
| 52 | recepção encontra o pedido pelo voucher | OK |
| 53 | atendimento confirmado com o voucher | OK |
| 54 | financeiro mostra o valor líquido da clínica | OK |
| 55 | exporta planilha do financeiro | OK |
| 56 | nota fora de 1 a 5 é recusada | OK |
| 57 | avaliação gravada com média dos 4 critérios | OK |
| 58 | estrelas da clínica recalculadas | OK |
| 59 | não dá para avaliar duas vezes o mesmo pedido | OK |
| 60 | resposta da clínica aparece em público | OK |
| 61 | nome do paciente aparece abreviado (privacidade) | OK |
| 62 | XSS no comentário é neutralizado | OK |
| 63 | paciente é avisado da resposta | OK |
| 64 | comissão padrão de 15% aplicada (clínica sem taxa negociada) | OK |
| 65 | paciente cancela pedido pago e recebe estorno | OK |
| 66 | vaga devolvida ao estoque | OK |
| 67 | clínica associada fica pendente de aprovação | OK |
| 68 | serviço novo criado pela clínica usa a comissão padrão | OK |
| 69 | serviços oferecidos gravados (2 da lista + 2 novos) | OK |
| 70 | painel mostra serviço novo com 15% | OK |
| 71 | cadastra procedimento já criando um serviço novo | OK |
| 72 | clínica envia fotos do ambiente | OK |
| 73 | arquivo PHP disfarçado de imagem é recusado | OK |
| 74 | imagem com código escondido é recodificada (código removido) | OK |
| 75 | clínica não consegue se aprovar nem zerar a comissão pelo formulário | OK |
| 76 | login do admin | OK |
| 77 | admin aprova a clínica | OK |
| 78 | fotos aparecem na página pública da clínica | OK |
| 79 | mudança futura de comissão NÃO vale antes da data | OK |
| 80 | clínicas avisadas da mudança de comissão | OK |
| 81 | clínica vê o aviso com data de vigência | OK |
| 82 | admin ajusta comissão do serviço com efeito imediato | OK |
| 83 | chave do gateway fica criptografada no banco | OK |
| 84 | chave secreta nunca é mostrada de novo na tela | OK |
| 85 | 2FA não ativa com código errado | OK |
| 86 | 2FA ativado para o admin | OK |
| 87 | login do admin pede o código do aplicativo | OK |
| 88 | sem o código não entra no admin | OK |
| 89 | código 2FA errado recusado | OK |
| 90 | código 2FA certo libera o admin | OK |
| 91 | paciente não abre pedido de outra pessoa | OK |
| 92 | paciente não entra no painel da clínica | OK |
| 93 | paciente não entra no admin | OK |
| 94 | clínica não abre pedido de outra clínica | OK |
| 95 | clínica não edita procedimento de outra clínica | OK |
| 96 | clínica não apaga foto de outra clínica | OK |
| 97 | clínica não responde avaliação de outra clínica | OK |
| 98 | clínica não entra no admin | OK |
| 99 | paciente não paga/aprova pedido de outra pessoa | OK |
| 100 | POST sem token CSRF é recusado | OK |
| 101 | POST vindo de outro site é recusado | OK |
| 102 | SQL injection na busca neutralizada: ' OR 1=1 -- | OK |
| 103 | SQL injection na busca neutralizada: " OR ""=" | OK |
| 104 | SQL injection na busca neutralizada: 1; DROP TABLE users | OK |
| 105 | SQL injection na busca neutralizada: %' UNION SELECT pass | OK |
| 106 | tabela de usuários intacta | OK |
| 107 | SQL injection no login não entra | OK |
| 108 | XSS refletido na busca neutralizado | OK |
| 109 | XSS armazenado no chat neutralizado | OK |
| 110 | CSP bloqueia scripts de terceiros/inline | OK |
| 111 | anti-clickjacking (X-Frame-Options) | OK |
| 112 | X-Content-Type-Options: nosniff | OK |
| 113 | versão do PHP escondida | OK |
| 114 | cookie de sessão HttpOnly | OK |
| 115 | fixação de sessão impedida (servidor gera ID novo) | OK |
| 116 | redirecionamento externo bloqueado (safeLocalPath) | OK |
| 117 | webhook Asaas sem token é recusado | OK |
| 118 | webhook Asaas com token errado é recusado | OK |
| 119 | webhook Mercado Pago falso não altera pedido (consulta a API antes) | OK |
| 120 | conta bloqueada após 5 senhas erradas (mesmo com a senha certa depois) | OK |
| 121 | IP bloqueado após muitas tentativas de login | OK |
| 122 | adivinhação de cupons é bloqueada | OK |
| 123 | pedido não pago expira sozinho | OK |
| 124 | vagas do pedido expirado voltam ao estoque | OK |
| 125 | mesma resposta para e-mail cadastrado ou não (não revela contas) | OK |
| 126 | token de redefinição não é guardado em texto puro | OK |
| 127 | redefinição de senha pelo link do e-mail | OK |
| 128 | link de redefinição só funciona uma vez | OK |
| 129 | login com a nova senha | OK |
| 130 | token inventado é recusado | OK |

Não testado aqui (depende das suas contas): cobranças reais nos ambientes de teste (sandbox) de cada gateway. Faça um pedido de teste em cada um antes de ligar o modo produção.


---

# Testes da versão com orçamentos, comissão a receber e sorteio (22/12/2026)

Feitos com o sistema rodando em PHP e MariaDB. O WhatsApp usou um servidor que imita o da Meta. O Asaas usou o **sandbox real**: cobrança, Pix, cartão de teste, cancelamento e estorno.

**Ainda não testado:** o WhatsApp oficial da Meta, a hospedagem da HostGator e o aviso automático (webhook) saindo do próprio Asaas. O servidor de testes não usa `.htaccess`.

## WhatsApp, orçamentos, comissão a receber, sorteio e segurança: 116/116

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
- [x] cliente compara os 2 preços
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

## Asaas (sandbox), marcação, cancelamento, estorno e split: 39/39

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

## Atualização, concorrência e segurança: 16/16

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

## Split real no sandbox do Asaas, com duas contas

Os avisos do Asaas foram reenviados pelo teste, com os dados reais de cada cobrança, porque o servidor de testes não é acessível pela internet.

| Teste | Resultado |
|---|---|
| Cobrança de R$ 120 com split para a carteira da clínica | passou |
| Boleto recebido: R$ 102,00 para a clínica (split DONE), R$ 18,00 de comissão, R$ 0,99 de tarifa, R$ 17,01 líquidos | passou, igual ao extrato |
| Pix recebido, com repasse concluído | passou, igual ao extrato |
| Cartão aprovado: tarifa de R$ 2,87, líquido de R$ 15,13, repasse agendado para o crédito do cartão | passou |
| Cupom de desconto pago pela plataforma: clínica recebe R$ 102,00 e a comissão cai para R$ 6,00 | passou |
| Estorno do cartão: cobrança REFUNDED e repasse CANCELLED | passou |
| Estorno do Pix depois do repasse (3 cobranças), autorizado por SMS ou Token | passou: cliente recebe R$ 120,00, os R$ 102,00 da clínica voltam e a perda é só a tarifa de R$ 0,99 |
| Estorno de boleto | o Asaas não faz pela API: devolução manual |
| Conciliação de 3 vendas (R$ 360 = R$ 306 clínica + R$ 54 comissão) com extrato, relatório e painel da clínica | passou |
| Comissão menor que a tarifa, ou carteira inexistente | o Asaas recusa a cobrança; o administrador é avisado |

## Conciliação com o Asaas (sandbox real): 29/29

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
- [x] "Já resolvi" permanece após nova conferência
- [x] repetir não duplica linhas
- [x] se o problema muda, volta para a lista
- [x] líquido da tela = extrato do Asaas
- [x] totais da tela fecham (pago = clínica + tarifa + líquido)
- [x] planilha traz todos os pedidos
- [x] filtros abrem
- [x] bloqueado para clínica, paciente e visitante
- [x] sem CSRF é recusado
- [x] cliente que pagou duas vezes é apontado
- [x] conferir só esse pedido não esconde o pagamento repetido
- [x] rotina diária (cron) funciona
- [x] versão anterior (já entregue) atualiza e abre a Conciliação

## Sorteio opcional, desligado de fábrica: 16/16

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

Depois da mudança, as baterias principal (116/116), Asaas (39/39), segurança (16/16) e atualização (1/1) foram repetidas.
