<?php

/*
 * 1.1.18 — CORS desligado no middleware global: o único endpoint lido por outro domínio (o site comercial) é
 * /api/publica/planos, que define os próprios cabeçalhos só para as origens de wsf.site_origins
 * (PublicApiController). Sem este arquivo, o padrão do Laravel liberaria "api/*" para qualquer origem.
 */
return [
    'paths' => [],
    'allowed_methods' => ['GET'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
