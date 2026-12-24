# Cópia de segurança antes de atualizar

São duas partes, feitas uma logo depois da outra. Guarde as duas no seu computador.

## 1. Arquivos

1. cPanel → **Gerenciador de arquivos** → `/home3/wand5158/`.
2. Marque as pastas `facilit-app` e `facilitsaude.com.br` → **Compactar** → *Zip* → nome `backup-arquivos-AAAA-MM-DD.zip`.
3. Baixe o arquivo para o seu computador.

## 2. Banco de dados

1. O nome do banco está em `facilit-app/app/config.php`, na linha `name` do bloco `db`.
2. cPanel → **phpMyAdmin** → clique nesse banco → **Exportar** → *Rápido* → *SQL* → **Exportar**.
3. Guarde o arquivo `.sql` junto do zip.

## 3. Confira

- [ ] O zip abre e tem `facilit-app/app/config.php` e `facilitsaude.com.br/uploads`.
- [ ] O `.sql` não está vazio e termina sem mensagem de erro.
- [ ] Os dois estão fora da hospedagem.

> O `config.php` tem a senha do banco e a chave que assina os vouchers e abre os documentos médicos. Guarde em lugar seguro e **não envie por WhatsApp ou e-mail**. Sem essa chave, vouchers e documentos antigos não funcionam mais.

Depois de atualizar, mantenha uma cópia semanal. Apague do servidor o zip de cópia: ele contém dados de pacientes.
