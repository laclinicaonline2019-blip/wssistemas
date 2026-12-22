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
