# Relatório de segurança — versão 5 (24/12/2026)

Auditoria feita no código e por ataques executados no sistema em funcionamento. **Nenhuma falha aberta conhecida.** Foi feita por quem desenvolveu: antes de crescer, contrate também um teste de invasão independente.

## Resultado por ponto

| Ponto | Como foi atacado | Resultado |
|---|---|---|
| Isolamento entre clínicas | 6 rotas de alteração em ofertas, profissionais e pedidos de outra clínica | Recusadas. Duas respondiam "tudo certo" sem mudar nada; corrigido |
| Isolamento entre filiais | Funcionária tentando trocar para filial sem vínculo | Recusado |
| Permissões | 45 telas e 49 envios do admin e 31 telas da clínica, tentados por outros perfis | Todos recusados |
| IDOR (trocar o número na página) | Pedido, compra, pagamento, voucher e orçamento de outro cliente | Recusados |
| SQL Injection | 114 tentativas em 19 filtros, em 2 telas, mais 6 buscas do admin | Sem efeito |
| XSS | Código gravado em nomes, textos, pedidos e banners; 18 telas conferidas | Aparece só como texto |
| CSRF | 115 formulários sem o código da sessão | Todos recusados |
| Força bruta | Senha e código de 2 etapas em série; mesmo código duas vezes | Bloqueado |
| Upload malicioso | Arquivo disfarçado, PHP em `uploads`, planilha-bomba, planilha que tenta ler o servidor | Recusados; PHP não executa |
| Escalonamento de privilégios | Campos extras para virar admin, zerar comissão ou trocar dono | Ignorados |
| Sessões | Troca do número ao entrar, uso depois de sair, cookie protegido | Correto |
| APIs e JSON | Valores e contatos em respostas públicas | Não aparecem |
| Documentos médicos | Acesso por visitante, cliente, clínica; arquivo no disco | Só a equipe e o dono; criptografado |
| Credenciais | Chaves dos gateways e segredo das 2 etapas no banco | Criptografados |
| Auditoria | Ações do admin em nome da clínica, comissões, documentos | Registradas com responsável |
| Idempotência financeira | 6 avisos iguais ao mesmo tempo; 4 pessoas na última vaga; clique duplo | Um efeito só |
| Avisos do Asaas | Sem senha, valor errado, fora de ordem, depois do estorno | Não alteram o pedido indevidamente |
| Contatos antes do pagamento | Página, JSON e metadados | Não aparecem |
| Preços antes do login | 59 páginas públicas | Não aparecem |
| Instalador | Abrir e enviar depois de instalado | Bloqueado (403) |
| Registros (logs) | Procura por senha, CPF, token e segredos | Nada encontrado |
| Arquivos internos no Apache | `config.php`, `.htaccess`, `.user.ini`, listagem de pastas | Bloqueados |

## Cuidados que dependem de você

1. **Nunca envie o `config.php` a ninguém.** Se já enviou, troque a senha do banco. Não troque a `app_key`: ela assina os vouchers e abre os documentos.
2. Um usuário por pessoa, com as áreas certas.
3. Apague `install.php` e os arquivos de cópia de segurança da hospedagem.
4. Tire as contas de demonstração antes de abrir ao público.
5. Revise *Admin → Avisos e auditoria* uma vez por semana.

## Limites

- Telefone escrito dentro de uma foto não é detectado; a equipe confere as imagens antes de publicar.
- O sistema não tem antivírus de PDF. Ele confere o tipo do arquivo e nunca o executa. Abra documentos em um computador atualizado.
- Ataque de muitos acessos ao mesmo tempo (DDoS) depende da hospedagem ou do Cloudflare.
