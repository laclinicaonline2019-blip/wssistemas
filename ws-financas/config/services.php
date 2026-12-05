<?php

return [
    // Inteligência artificial (Claude) — usada só quando o interpretador por regras não entende a mensagem.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'model' => env('WSF_AI_MODEL', 'claude-opus-5-5'),
    ],

    // WhatsApp Business — API oficial (Cloud API da Meta). Um número da plataforma atende todos os clientes;
    // o cliente é identificado pelo telefone autorizado que enviou a mensagem.
    'whatsapp' => [
        'mode' => env('WHATSAPP_MODE', 'mock'), // mock | cloud
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'display_number' => env('WHATSAPP_DISPLAY_NUMBER'),
        // Modelo (template) aprovado pela Meta para lembretes fora da janela de 24 h. Vazio = sem lembretes ativos.
        'reminder_template' => env('WHATSAPP_REMINDER_TEMPLATE'),
        'reminder_template_lang' => env('WHATSAPP_REMINDER_TEMPLATE_LANG', 'pt_BR'),
        // 1.1.7: modelo aprovado para avisar que o relatório semanal/mensal está pronto (fora da janela de 24 h)
        'report_template' => env('WHATSAPP_RELATORIO_TEMPLATE'),
        'report_template_lang' => env('WHATSAPP_RELATORIO_TEMPLATE_LANG', 'pt_BR'),
        // 1.1.12: modelo aprovado para alertas do planejamento (1 variável de texto). Vazio = alertas só dentro da janela de 24 h.
        'alert_template' => env('WHATSAPP_ALERTA_TEMPLATE'),
        'alert_template_lang' => env('WHATSAPP_ALERTA_TEMPLATE_LANG', 'pt_BR'),
        // mensagens por número a cada 5 minutos (excedente é ignorado)
        'rate_per_5min' => (int) env('WHATSAPP_LIMITE_5MIN', 30),
    ],

    // Asaas — cobrança das assinaturas da plataforma.
    'asaas' => [
        'mode' => env('BILLING_MODE', 'mock'), // mock | asaas
        'api_key' => env('ASAAS_API_KEY'),
        'sandbox' => (bool) env('ASAAS_SANDBOX', true),
        'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
        // 1.1.18: SÓ fora da produção — aponta para um simulador local do Asaas (testes de homologação sem credenciais reais)
        'url_override' => env('ASAAS_URL_TESTE'),
    ],
];
