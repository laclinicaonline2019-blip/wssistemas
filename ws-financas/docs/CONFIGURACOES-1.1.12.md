# Novas configurações — 1.1.12 (consultor financeiro e planejamento)

Tudo é **opcional**. Sem nenhuma configuração, o sistema funciona como na 1.1.11: quem só lança receitas e despesas não percebe diferença. Desativar um recurso **não apaga** o histórico (limites, metas, pagamentos e notificações ficam guardados).

## 1. Variáveis do `.env` (servidor)

| Variável | Padrão | Para que serve |
|---|---|---|
| `WHATSAPP_ALERTA_TEMPLATE` | vazio | Nome do **modelo aprovado pela Meta** para alertas e lembretes fora da janela de 24 h. Sem ele, o alerta fora da janela **não é enviado**: fica no histórico como "ignorado — sem modelo aprovado". Dentro da janela (o cliente conversou com o assistente nas últimas 24 h), o alerta vai como texto normal. |
| `WHATSAPP_ALERTA_TEMPLATE_LANG` | `pt_BR` | Idioma do modelo acima. |

Nenhuma variável existente mudou. As chaves (WhatsApp, Asaas, IA, e-mail) não são lidas nem alteradas pela atualização.

**Modelo sugerido para a Meta** (WhatsApp Manager → Modelos de mensagem): categoria *Utilidade*, idioma pt_BR, **1 variável**:
> `🔔 Aviso do WS Finanças em Dia: {{1}} Responda a esta mensagem para ver os detalhes.`

O sistema preenche `{{1}}` com o título e o resumo do alerta, sem quebras de linha e com no máximo 900 caracteres. Exemplo: *"Contas atrasadas: 2 conta(s) atrasada(s), total R$ 530,00 — Casa."*

## 2. Agendamento (cron)

O cron atual (`php artisan schedule:run` a cada minuto) já basta. A 1.1.12 acrescenta **`wsf:alertas`**:
- roda **a cada hora, no minuto 12**, sem sobreposição;
- respeita o **horário** e a **frequência** de cada entidade;
- nunca repete um aviso: cada alerta tem uma chave única no histórico;
- tenta de novo **apenas** os envios que falharam, no máximo 3 vezes.

Teste manual pelo terminal, se houver: `php artisan wsf:alertas` (mostra enviados, falhas e ignorados).

## 3. Preferências por entidade (CPF/CNPJ)

Onde configurar:
- **Painel → Planejamento → "Alertas, lembretes e consultor"**, para administrador e gestor;
- **WhatsApp**, com as frases indicadas na tabela.

| Preferência | Padrão | Pelo WhatsApp |
|---|---|---|
| Avisos de orçamento (ao lançar) | **ligado** (só tem efeito se houver limite) | "desativar avisos de limite" / "ativar avisos de limite" |
| Níveis dos avisos (%) | 80 e 100 (e "acima") | no painel; cada limite pode ter os seus |
| Consultor financeiro (análises e sugestões) | **ligado** | "desativar consultor" / "ativar consultor" |
| Contas a vencer (N dias antes) | desligado · 3 dias | "me avise 3 dias antes do vencimento" |
| Contas que vencem hoje | desligado | no painel |
| Contas atrasadas | desligado | "me avise das contas atrasadas" |
| Resumo semanal de dívidas de meses anteriores | desligado | no painel |
| Valores a receber | desligado | no painel |
| Risco de saldo insuficiente / renda comprometida ≥ 90% | desligado | no painel |
| Andamento das metas (a partir do dia 25) | desligado | no painel |
| Horário dos lembretes | 08:00 | no painel |
| Frequência | diária (semanal = segunda-feira) | no painel |

Quem recebe os alertas proativos: os números **validados**, com **"Aceita lembretes"** marcado, que veem a entidade inteira.

Não recebem:
- números de funcionário restritos a centros de custo;
- números sujeitos a aprovação;
- números de perfil consulta ou contador.

## 4. Orçamentos (limites de gasto)

Os limites usam a mesma tabela das "metas de gasto" da 1.1.7, que continuam valendo.

- **Todo mês** ou **só este mês**. O limite de um mês específico prevalece sobre o mensal; valor 0 significa "sem limite naquele mês".
- **Geral** (todas as despesas) ou **por categoria**.
- Avisos ligados ou desligados e percentuais próprios por limite.
- O lançamento acima do limite **é registrado normalmente**; o aviso informa quanto passou.

Quem pode alterar limites, metas e preferências:
- administrador e gestor, no painel e no WhatsApp;
- funcionários com restrição (centro de custo, aprovação) e perfis consulta/contador **apenas consultam**.

## 5. Metas financeiras

Tipos: economizar por mês, juntar dinheiro, quitar dívidas, reserva de emergência e outro objetivo.

- "Guardado" soma **apenas** os valores informados ("guardei 300").
- A economia estimada pelo saldo previsto aparece separada e não é dinheiro guardado.
- Registrar um valor numa meta não cria despesa nem receita.

## 6. Pagamentos

Pelo WhatsApp:
- "paguei a energia de outubro" paga **só** a conta de outubro;
- "paguei 100 da energia" com uma conta de 280 pergunta como registrar:
  1. **parcial**: o restante continua em aberto;
  2. **quitada com desconto**.
- Pagamento maior que a conta registra juros ou multa.

Como fica registrado:
- No parcial, a parte paga vira um lançamento pago separado, com o mesmo mês e o mesmo vencimento. A conta original fica só com o saldo, então a soma continua igual ao valor devido, sem contar duas vezes.
- Todo pagamento fica no histórico (`entry_payments`) e na auditoria.
