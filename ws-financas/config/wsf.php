<?php

/*
| WS Finanças em Dia — configuração da plataforma.
| Preços, limites e recursos dos planos ficam no BANCO (editáveis no painel do proprietário);
| aqui ficam só os padrões técnicos e as políticas.
*/

return [
    // 1.1.18 — site comercial que pode ler a API pública de planos (CORS). Separe por vírgula.
    'site_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('WSF_SITE_ORIGINS', 'https://wsfinancasemdia.com.br,https://www.wsfinancasemdia.com.br'))))),

    'brand' => [
        'name' => env('WSF_BRAND_NAME', 'WS Finanças em Dia'),
        'slogan' => 'Seu dinheiro em dia.',
        'support_email' => env('WSF_SUPPORT_EMAIL', 'suporte@example.com'),
        'company_legal' => env('WSF_LEGAL_NAME', 'WS Sistemas'),
    ],

    // development | homologation | production (faixa visível fora da produção)
    'stage' => env('APP_STAGE', 'production'),

    'security' => [
        // 2FA obrigatório para o proprietário da plataforma (sempre) e para administradores de clientes.
        'platform_admin_2fa' => (bool) env('WSF_2FA_PLATAFORMA', true),
        // 2FA: obrigatório para o proprietário da plataforma; para clientes é OPCIONAL (escolhido no cadastro ou em Segurança).
        // 1.1.6: variável nova — a antiga WSF_2FA_ADMIN_CLIENTE (que vinha "true" no modelo do .env) não é mais lida.
        'account_admin_2fa' => (bool) env('WSF_2FA_CLIENTE_OBRIGATORIO', false),
        'max_login_attempts' => 5,
        'lockout_minutes' => 15,
        'audit_hmac_key' => env('AUDIT_HMAC_KEY'),
    ],

    'billing' => [
        'trial_days' => (int) env('WSF_TRIAL_DIAS', 14),
        // Dias de atraso tolerados antes de suspender (novos lançamentos bloqueados, dados preservados).
        'grace_days' => (int) env('WSF_CARENCIA_DIAS', 7),
    ],

    'lgpd' => [
        // Após o cancelamento, os dados ficam guardados por este prazo (política contratual) e depois são apagados.
        'retention_days_after_cancel' => (int) env('WSF_RETENCAO_APOS_CANCELAMENTO', 90),
        // Texto das mensagens do WhatsApp é anonimizado após este prazo (o lançamento continua).
        'whatsapp_body_days' => (int) env('WSF_RETENCAO_MENSAGENS', 180),
        // Trilha de auditoria (obrigações legais/fiscais).
        'audit_days' => (int) env('WSF_RETENCAO_AUDITORIA', 1825),
    ],

    'backup' => [
        'password' => env('BACKUP_PASSWORD'),
        'keep' => (int) env('BACKUP_MANTER', 14),
    ],

    'audit' => [
        // Verificação em lotes, com limites de processamento (esgotado = "não verificável", nunca aceito).
        'verify_batch' => (int) env('WSF_AUDIT_LOTE', 500),
        'verify_time_limit' => (float) env('WSF_AUDIT_TEMPO_LIMITE', 60),
        'max_attempts_per_record' => (int) env('WSF_AUDIT_TENTATIVAS_REGISTRO', 50000),
        'max_attempts_per_run' => (int) env('WSF_AUDIT_TENTATIVAS_EXECUCAO', 2000000),
        // Âncora diária por e-mail (destinatários: vazio = proprietários da plataforma).
        'anchor_email' => (bool) env('WSF_AUDIT_ANCORA_EMAIL', true),
        'anchor_recipients' => env('WSF_AUDIT_ANCORA_DESTINO', ''),
        // Carimbo de tempo RFC 3161: desativado nesta versão.
        'tsa' => env('WSF_AUDIT_TSA', 'off'),
    ],

    'update' => [
        // Chave pública Ed25519 (base64) para exigir pacotes de atualização assinados. Vazio = aceita pacote sem
        // assinatura mediante confirmação do proprietário (conferindo o SHA-256 informado pelo fornecedor).
        'public_key' => env('WSF_UPDATE_PUBLIC_KEY', ''),
    ],

    'ai' => [
        // off | auto (só usa a IA quando as regras não entendem) — custo controlado por limite do plano.
        'mode' => env('WSF_IA', 'auto'),
        'effort' => env('WSF_IA_ESFORCO', 'low'),
        // 1.1.9: tempo máximo de espera por resposta do fornecedor (segundos) e pausa automática após falhas seguidas
        'timeout' => (int) env('WSF_IA_TEMPO_LIMITE', 20),
        'pause_after_failures' => 3,
        'pause_minutes' => 5,
        // Só fora da produção: aponta um fornecedor para um simulador local (testes). Ignorado em produção.
        'url_override' => [
            'groq' => env('WSF_IA_URL_GROQ'), 'openai' => env('WSF_IA_URL_OPENAI'), 'gemini' => env('WSF_IA_URL_GEMINI'),
            'anthropic' => env('WSF_IA_URL_ANTHROPIC'), 'deepseek' => env('WSF_IA_URL_DEEPSEEK'),
        ],
    ],

    'categories' => [
        'despesa' => ['Moradia', 'Contas da casa', 'Alimentação', 'Refeições', 'Delivery e lanches', 'Transporte', 'Combustível', 'Saúde', 'Educação', 'Assinaturas', 'Lazer', 'Compras',
            'Dívidas', 'Fornecedores', 'Folha de pagamento', 'Impostos e taxas', 'Aluguel comercial', 'Serviços e manutenção', 'Marketing', 'Tarifas bancárias', 'Outros'],
        'receita' => ['Salário', 'Vendas', 'Serviços prestados', 'Recebimento de clientes', 'Rendimentos', 'Outras entradas'],
    ],

    // 1.1.7: categorias padrão sugeridas por tipo de entidade (todas as da lista acima continuam aceitas em qualquer entidade).
    'categories_by_person' => [
        'pf' => [
            'despesa' => ['Moradia', 'Contas da casa', 'Alimentação', 'Refeições', 'Delivery e lanches', 'Transporte', 'Combustível', 'Saúde', 'Educação', 'Assinaturas',
                'Lazer', 'Compras', 'Dívidas', 'Impostos e taxas', 'Tarifas bancárias', 'Outros'],
            'receita' => ['Salário', 'Serviços prestados', 'Rendimentos', 'Outras entradas'],
        ],
        'pj' => [
            'despesa' => ['Fornecedores', 'Folha de pagamento', 'Impostos e taxas', 'Aluguel comercial', 'Contas da casa', 'Serviços e manutenção', 'Marketing', 'Combustível',
                'Transporte', 'Refeições', 'Tarifas bancárias', 'Assinaturas', 'Compras', 'Dívidas', 'Outros'],
            'receita' => ['Vendas', 'Serviços prestados', 'Recebimento de clientes', 'Rendimentos', 'Outras entradas'],
        ],
    ],

    // 1.1.7: relatórios automáticos (segunda-feira = semana anterior; dia 1º = mês anterior), em lotes.
    'reports' => [
        'batch' => (int) env('WSF_RELATORIOS_LOTE', 200),
        // Reescrita do texto das recomendações pela IA (os números são sempre os do banco; texto com número
        // que não está nos dados é descartado e fica o texto padrão).
        'ai_text' => (bool) env('WSF_RELATORIOS_IA', false),
        'goal_warning_percent' => 80,
    ],
];
