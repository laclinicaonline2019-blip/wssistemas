<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
// Pasta pública (onde estão index.php, assets e uploads). Na HostGator ela é a public_html.
if (!defined('PUBLIC_DIR')) define('PUBLIC_DIR', APP_ROOT . '/public');

$configFile = APP_DIR . '/config.php';
if (!is_file($configFile)) {
    // Ainda não instalado
    if (PHP_SAPI !== 'cli' && !str_contains($_SERVER['REQUEST_URI'] ?? '', 'install.php')) {
        header('Location: install.php');
        exit;
    }
    $GLOBALS['CONFIG'] = require APP_DIR . '/config.example.php';
} else {
    $GLOBALS['CONFIG'] = require $configFile;
}

date_default_timezone_set(config('timezone', 'America/Fortaleza'));
mb_internal_encoding('UTF-8');

if (config('debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');

spl_autoload_register(function (string $class) {
    foreach (['lib', 'gateways', 'controllers'] as $dir) {
        $f = APP_DIR . "/$dir/$class.php";
        if (is_file($f)) { require $f; return; }
    }
});

require APP_DIR . '/lib/helpers.php';
require APP_DIR . '/lib/icons.php';

function config(string $key, $default = null)
{
    $value = $GLOBALS['CONFIG'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) return $default;
        $value = $value[$part];
    }
    return $value;
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_name($secure ? '__Host-facilit' : 'facilit_sess');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => $secure,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}
