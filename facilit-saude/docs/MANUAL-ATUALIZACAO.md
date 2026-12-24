# Atualizar o facilitsaude.com.br (HostGator)

Use o arquivo **facilit-saude-v5-atualizacao.zip**. Ele troca só o código. **Não precisa reinstalar.**

O pacote **não contém** e por isso não toca em: `config.php` (senha do banco e chave de criptografia), `uploads/` (imagens), `storage/` (documentos e registros), `.htaccess`, `.user.ini` e `install.php`. O banco ganha tabelas e colunas novas; nenhuma linha é apagada.

## 1. Antes: faça a cópia de segurança

Siga `docs/BACKUP.md` (cerca de 10 minutos). **Não pule.** Escolha um horário de pouco movimento.

## 2. Atualize

1. Entre no cPanel → **Gerenciador de arquivos** → pasta `/home3/wand5158/` (a que contém `facilit-app` e `facilitsaude.com.br`).
2. Clique em **Carregar** e envie `facilit-saude-v5-atualizacao.zip`.
3. Clique no arquivo com o botão direito → **Extract / Extrair** → confira que o destino é `/home3/wand5158/` → confirme. Se perguntar, aceite substituir os arquivos.
4. Abra `https://facilitsaude.com.br`. Na primeira visita o próprio sistema atualiza o banco.
5. Apague o zip enviado. Apague também `facilitsaude.com.br/install.php`, se ainda existir. Ele já está bloqueado depois da instalação, mas não faz falta.

## 3. Confira (5 minutos)

- [ ] A página inicial abre com as categorias com imagens.
- [ ] Você entra como administrador, com a mesma senha e o mesmo código de 2 etapas.
- [ ] O menu mostra **Serviços e Categorias**, **Central de Orçamentos** e **Página inicial e banners**.
- [ ] **Clínicas** e **Pedidos** mostram os mesmos de antes.
- [ ] **Pagamentos e ajustes** ainda mostra o Asaas configurado.
- [ ] Um voucher antigo abre.

Se o menu não mudou, espere 2 minutos e atualize a página. Se continuar igual, o zip foi extraído na pasta errada: confira se existe `/home3/wand5158/facilit-app/database/upgrade-5.sql`.

Algo deu errado? Vá para `docs/ROLLBACK.md`.

## 4. O que muda para quem já usa

- **Clínicas e funcionários** precisam ativar as 2 etapas no primeiro acesso (aplicativo Google Authenticator ou parecido). Avise antes.
- **Visitantes** deixam de ver valores; veem "Cadastre-se gratuitamente para visualizar os valores."
- **Os percentuais de comissão** saíram das páginas públicas. As comissões combinadas continuam valendo.
- **Os procedimentos das clínicas** foram ligados ao catálogo único. Revise em *Admin → Procedimentos* e junte nomes repetidos.
- **Odontologia e Estética** exigem profissional com registro, e campanhas começam bloqueadas nelas. Veja `docs/JURIDICO.md`.

## 5. Preencha depois de atualizar

1. *Pagamentos e ajustes* → número do WhatsApp da Facilit. **Sem ele, o banner de orçamento não aparece.**
2. *Taxas de comissão* → tarifas do seu contrato Asaas e o que fazer quando a comissão não cobre a tarifa.
3. *Clínicas → Gerenciar* → comissões combinadas por categoria ou procedimento.
4. cPanel → **Tarefas Cron**, uma vez por dia (a conciliação e a exclusão de documentos vencidos ficam mais regulares):

```
php /home3/wand5158/facilit-app/cron.php
```

## Se já voltou à versão anterior e quer atualizar de novo

Se você usou a **volta rápida**, rode isto antes no phpMyAdmin → aba SQL:

```
UPDATE settings SET valor = '4' WHERE chave = 'schema_versao';
```

Depois repita o passo 2. Pode repetir sem medo: nada é duplicado (testado).
