# Venda online (Fase 21)

Checklist para colocar o WS Facilit Saúde à venda pela internet.

## 1. Como funciona

| Etapa | Onde |
|---|---|
| Cliente conhece os planos | `/planos` (pública, indexável) — link "Conheça os planos" na tela de login |
| Cliente contrata | `/contratar` — plano, ciclo (mensal/anual), CNPJ, administrador, aceite dos termos |
| Clínica criada | Empresa + matriz + perfis + administrador, **dados isolados**, em teste grátis (dias do plano) |
| Primeira fatura | `wsfacilitsaude:billing:run` emite N dias antes do fim do teste (`BILLING_INVOICE_DAYS_BEFORE`) |
| Atraso | Aviso no vencimento; bloqueio após `BILLING_SUSPEND_AFTER_DAYS` (só o admin entra, para pagar) |
| Plataforma acompanha | *Plataforma → Empresas* (origem e aceite dos termos) e *Assinaturas e faturas* |

## 2. Antes de abrir as vendas

1. **Cobrança real (ASAAS da plataforma)** no `.env`:
   `PLATFORM_BILLING_PROVIDER=asaas`, `PLATFORM_ASAAS_API_KEY`, `PLATFORM_ASAAS_SANDBOX=false`,
   `PLATFORM_ASAAS_WEBHOOK_TOKEN`; no ASAAS, webhook para `https://SEU-DOMINIO/webhooks/assinaturas/asaas`.
   Teste antes no sandbox (`PLATFORM_ASAAS_SANDBOX=true`).
2. **Cron rodando** (`* * * * * php artisan schedule:run`) — sem ele não há fatura nem bloqueio.
3. **E-mail (SMTP)** configurado — boas-vindas e avisos de cobrança.
4. **Planos e preços** em *Plataforma → Planos SaaS* (desmarque "Disponível" para tirar um plano da venda).
5. **Textos legais**: preencha `LEGAL_COMPANY_NAME`, `LEGAL_COMPANY_DOCUMENT`, `LEGAL_CONTACT_EMAIL`,
   `LEGAL_DPO_EMAIL`, `LEGAL_CITY` e **peça a revisão de um advogado** (`resources/views/public/terms.blade.php`
   e `privacy.blade.php`). Ao alterar o texto, mude `TERMS_VERSION`.
6. **Vídeos**: grave e cadastre em *Plataforma → Tutoriais em vídeo* (comece por "Primeiros passos").
7. Opcional: `SIGNUP_NOTIFY_EMAIL` para receber aviso de cada nova clínica.
8. `APP_STAGE=production` (tira a faixa "development") e rode *Plataforma → Prontidão*.

## 3. Configurações

| Variável | Padrão | Para quê |
|---|---|---|
| `SIGNUP_ENABLED` | `true` | `false` = só o Super Admin cria clínicas (a página de planos continua, sem botão) |
| `SIGNUP_PER_IP_PER_HOUR` | `5` | Cadastros por IP por hora (e 3 por minuto) |
| `SIGNUP_MIN_SECONDS` | `3` | Envio mais rápido que isso = robô |
| `SIGNUP_NOTIFY_EMAIL` | — | Aviso de nova clínica |
| `TERMS_VERSION` | `2026-12` | Versão dos termos gravada em cada aceite |

## 4. Tutoriais em vídeo

- Aceita links do YouTube (watch, youtu.be, shorts, embed) e do Vimeo; outros são recusados.
- Use "Não listado" no YouTube para o vídeo só aparecer dentro do sistema.
- Cada vídeo pode ser ligado a uma tela (`config/help.php`); o botão **Ajuda** do topo abre os vídeos da tela atual.
- Nunca grave com dados reais de pacientes — use a demonstração (`php artisan db:seed --class=DemoSeeder`).
