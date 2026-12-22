<?php
/**
 * Facilit Saúde — configuração.
 * Copie este arquivo para config.php e preencha. (O instalador faz isso por você.)
 */
return [
    'app_name' => 'Facilit Saúde',
    // URL pública do site, sem barra no final. Ex.: https://facilitsaude.com.br
    'base_url' => 'http://localhost:8000',
    // Chave secreta usada para criptografar tokens dos gateways. Gere uma aleatória (o instalador gera).
    'app_key'  => 'TROQUE-ESTA-CHAVE',
    'debug'    => false,
    // Segurança
    'force_https'       => false, // o instalador liga sozinho quando o site está em https
    'trust_cloudflare'  => false, // true só se o domínio passar pelo Cloudflare (IP real do visitante)
    'trust_proxy_https' => false, // true se a hospedagem entrega o https por proxy (X-Forwarded-Proto)
    'timezone' => 'America/Fortaleza',
    // E-mail remetente (crie essa conta no cPanel → Contas de e-mail)
    'mail_from'     => 'nao-responda@seudominio.com.br',
    'mail_log_only' => false, // true = não envia, só grava em storage/logs/mail.log (testes)

    'db' => [
        'driver'   => 'mysql',      // mysql (produção) ou sqlite (testes)
        'host'     => 'localhost',
        'port'     => 3306,
        'database' => 'facilit_saude',
        'username' => 'root',
        'password' => '',
        'sqlite_path' => __DIR__ . '/../storage/database.sqlite',
    ],
];
