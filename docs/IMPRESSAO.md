# Impressão — o que o sistema imprime e como configurar as impressoras

O WS Facilit Saúde imprime direto do navegador (Chrome/Edge). Não precisa instalar programa nem driver especial
além do driver da própria impressora. Cada tela de impressão abre já pronta e chama a impressora sozinha.

## O que pode ser impresso

| Documento | Onde fica | Formatos |
|---|---|---|
| Senha de atendimento (fila) | Fila e senhas → senha → *Imprimir*; ou automático no totem | Bobina 58/80 mm |
| Senha retirada no totem | Totem de autoatendimento (`/totem/...`) | Bobina 58/80 mm |
| Comprovante de agendamento | Agenda → consulta → *Comprovante* | Bobina ou A4 |
| Receita simples | Documentos → receita → *Imprimir* | A4, A5 ou bobina |
| Receita de controle especial (2 vias) | Documentos | A4 / A5 |
| Atestado (afastamento / comparecimento) | Documentos | A4 / A5 |
| Solicitação de exames | Documentos | A4 / A5 |
| Relatório médico, declaração, encaminhamento | Documentos | A4 / A5 |
| Receita em várias vias / documentos do mesmo grupo | Documentos → documento → *Imprimir todos* | A4 |
| Recibo de pagamento | Caixa / Financeiro → recibo | Bobina ou A4 |
| Fechamento de caixa | Caixa → sessão → *Imprimir* | Bobina ou A4 |
| Guia de convênio (espelho TISS) | Convênios → guia → *Imprimir* | A4 |
| Relatórios gerenciais | Relatórios → relatório → *Imprimir* (ou PDF / Excel / CSV) | A4 deitada |

Documentos médicos têm código de verificação e QR Code para conferência da autenticidade.

## Configuração recomendada

**Recepção:** impressora térmica de 80 mm (ou 58 mm) para senhas, comprovantes e recibos.
Em *Configurações → Impressão* escolha a impressora térmica e a largura da bobina, e use **Teste térmica** / **Teste A4**.

**Consultório:** impressora A4 (laser ou jato de tinta) para receitas, atestados e pedidos de exame.

**Totem:** computador ou mini-PC com tela de toque e impressora térmica. Abra o endereço do totem
(*Fila e senhas → Painel de chamadas*, card "Totem de autoatendimento") em tela cheia.

### Imprimir sem a janela de confirmação (recepção e totem)

O navegador sempre mostra a janela "Imprimir" por segurança. Para imprimir direto, crie um atalho do Chrome com:

```
chrome.exe --kiosk-printing --kiosk "https://SEU-ENDERECO/totem/TOKEN"
```

- `--kiosk-printing` imprime direto na **impressora padrão do Windows** (deixe a térmica como padrão nesse computador).
- `--kiosk` abre em tela cheia (use só no totem; na recepção deixe só `--kiosk-printing`).
- No Chrome, em *Mais definições* da janela de impressão, desmarque "Cabeçalhos e rodapés" e deixe margens "Nenhuma"
  para a bobina; o navegador lembra a escolha.

### Dicas para térmicas

- No driver da impressora, configure o papel como 80 mm × "contínuo"/"receipt" (ou 58 mm) e corte automático.
- Se sair texto muito pequeno, confira se a escala do Chrome está em 100% ("Padrão").
