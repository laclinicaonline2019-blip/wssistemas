# Voltar à versão anterior

As duas formas foram testadas em um servidor montado com as mesmas pastas da sua hospedagem.

## Qual usar?

| Situação | Use | O que acontece com vendas feitas depois da atualização |
|---|---|---|
| A tela tem problema, mas já houve venda | **Volta rápida** | Continuam |
| Acabou de atualizar, sem movimento, e quer tudo como antes | **Volta completa** | **São perdidas** |

Na dúvida, use a **volta rápida**. Nunca use a completa se já entrou pagamento novo.

## Volta rápida (só os arquivos)

1. cPanel → Gerenciador de arquivos → `/home3/wand5158/`.
2. Envie `backup-arquivos-AAAA-MM-DD.zip` e extraia ali, substituindo os arquivos.
3. Abra o site e entre como administrador.

O banco fica como está. A versão anterior ignora as tabelas novas. Imagens enviadas depois da cópia continuam na pasta.

Enquanto estiver na versão anterior, ficam sem uso: Central de Orçamentos, regras de comissão por categoria e procedimento, equipe por unidade e páginas novas. **Confira a comissão das vendas** nesse período, pois a versão anterior só conhece a comissão geral da clínica e a do serviço.

## Volta completa (arquivos e banco)

1. Faça antes uma cópia do banco atual, mesmo com problema.
2. Faça os passos da volta rápida.
3. cPanel → **phpMyAdmin** → seu banco → marque todas as tabelas → *Eliminar*. **Só faça isso depois de conferir que o `.sql` da cópia está no seu computador.**
4. Aba **Importar** → escolha o `.sql` → **Executar**.
5. Abra o site e confira pedidos e clínicas.

## Atualizar de novo

Veja o final de `docs/MANUAL-ATUALIZACAO.md`.
