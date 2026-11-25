# Relatório — 1.1.8: número oficial do WhatsApp e validação em um toque · WS Finanças em Dia

**Data:** 25/11/2026 · Feito e testado em ambiente isolado. Homologação e produção **não** foram alteradas.
Somente a correção pedida — nenhuma outra funcionalidade foi acrescentada.

## 1. Problema

O sistema gerava o código de validação, mas não mostrava **para qual número** o cliente devia enviá-lo (o número só aparecia se `WHATSAPP_DISPLAY_NUMBER` estivesse preenchido no `.env`, o que o proprietário não consegue alterar pelo painel).

## 2. Correção

| Pedido | Como ficou |
|---|---|
| 1. Cadastrar/alterar o número oficial no painel do proprietário | *Proprietário → Sistema e backups → **WhatsApp oficial do WS Finanças em Dia***: campo com validação (DDI + DDD), botões Salvar/Remover, "testar o link", origem do número exibida. Alteração registrada na auditoria (`plataforma.whatsapp_oficial`). |
| 2. Exibir o número aos clientes | *WhatsApp* do cliente: "📱 Número oficial do assistente: +55 (11) …" e, no código de validação, o número para onde enviar. O mesmo número aparece na aba "Lançar por mensagem" do painel. |
| 3. Botão "Validar pelo WhatsApp" | No cartão do código: abre `wa.me/<número oficial>` com a mensagem **"Código de validação do WS Finanças em Dia: 123 456"** já preenchida — é só enviar. Para quem está no computador, a instrução manual continua ao lado. |
| 4. Botão "Abrir assistente financeiro no WhatsApp" | Aparece depois que há número validado (em *WhatsApp* e no *Resumo*); abre a conversa com "ajuda" preenchido. |
| 5. Um único número, com isolamento | Continua um número para todos; o cliente é identificado pelo celular autorizado que escreve. Cada cliente vê só os próprios números; o botão do assistente só aparece para quem tem número validado. Permissões inalteradas. |
| 6. Homologação e produção separadas | O número fica no **banco de cada instalação**: o cadastrado na homologação não vale para a produção (e vice-versa). Sem cadastro no painel, usa `WHATSAPP_DISPLAY_NUMBER` do `.env` daquela instalação. |
| 7. Número não configurado | Aviso claro ao cliente ("ainda não foi configurado pela plataforma…"), código guardado, **nenhum link gerado**; no painel do proprietário, alerta "Nenhum número oficial configurado". |

Arquivos: `app/Services/WhatsApp/OfficialNumber.php` (novo), `Admin/SystemController.php`, `admin/system.blade.php`, `settings/whatsapp.blade.php`, `app/summary.blade.php`, `PageController.php`, `routes/web.php`, `VERSION`, testes. **Sem migração** (usa a tabela de configurações já existente); `.env` não precisa ser editado.

## 3. Testes

**Automatizados:** 146 por banco (4 novos em `WhatsAppOfficialNumberTest`) — SQLite 142 aprovados/4 pulados; MariaDB 10.11, MySQL 8.0 e Percona 5.7 145 aprovados/1 pulado (os pulados dependem de recursos de outro banco).
Novos: proprietário cadastra, altera, remove (número inválido recusado; cliente não acessa); prioridade painel → `.env`; cliente vê o número, o botão traz o link com o código e **essa mensagem valida o número de verdade** pelo webhook assinado; depois aparece "Abrir assistente…" (WhatsApp e Resumo); outro cliente vê o mesmo número oficial e nada do primeiro; sem número: aviso e nenhum `wa.me`; normalização de números (Brasil e internacional).

**Ponta a ponta (Apache + Percona 5.7, atualização pelo painel 1.1.7 → 1.1.8):** log `e2e-1.1.8.log`.

| Etapa | Resultado |
|---|---|
| Atualização | concluída, sem migração; auditoria anterior 175 de 175 idêntica; lançamentos, números e centros de custo inalterados |
| Sem número oficial | cliente vê o aviso; código mostrado; **nenhum link wa.me** |
| Proprietário | "123" recusado; "+55 (11) 3003-4000" salvo e exibido como em uso |
| Cliente | número exibido; "Validar pelo WhatsApp" → `wa.me/551130034000` com "Código de validação do WS Finanças em Dia: 534 527"; mensagem enviada → "✅ Número validado!" |
| Depois da validação | "Abrir assistente financeiro no WhatsApp" (WhatsApp e Resumo) → `wa.me/551130034000?text=ajuda`; "ajuda" e "100 almoço" respondidos pelo assistente |
| Outro cliente | mesmo número oficial, nenhum número do primeiro cliente, sem botão do assistente (não tem número validado) |
| Auditoria | íntegra (194 registros) |

## 4. Instalação na homologação (após sua autorização)

1. Enviar `ws-financas-1.1.8.zip` para `storage/app/updates/pacotes` e conferir o SHA-256 (`ws-financas-1.1.8.zip.sha256`).
2. *Atualizações → Analisar → Iniciar* (aceita a partir da 1.1.1; se a homologação ainda estiver na 1.1.6, vai direto para a 1.1.8 com a migração da 1.1.7).
3. *Sistema e backups → WhatsApp oficial*: informar o número da **homologação** (o mesmo do `WHATSAPP_PHONE_NUMBER_ID` dela) e clicar em "testar o link".
4. No painel do cliente: *WhatsApp* → cadastrar um celular → "Validar pelo WhatsApp" **no celular** → enviar → conferir "validado" e o botão "Abrir assistente financeiro no WhatsApp".
5. Na produção, repetir o passo 3 com o número da produção.

**Reversão:** *Atualizações → Reverter* (modo código). Não há migração; o número salvo fica guardado na tabela de configurações e volta a valer ao reaplicar a 1.1.8.
