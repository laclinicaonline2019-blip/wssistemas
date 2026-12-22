<?php
declare(strict_types=1);
/**
 * Instalador do Facilit Saúde.
 * Web: abra https://SEU-SITE/install.php
 * CLI (testes): php public/install.php --sqlite --base=http://localhost:8000 --admin=admin@x.com --senha=123456 [--demo]
 */
define('PUBLIC_DIR', __DIR__);
// Procura a pasta do sistema: ao lado (estrutura padrão) ou um nível acima da public_html (recomendado na HostGator)
$__app = is_file(dirname(__DIR__) . '/app/bootstrap.php') ? dirname(__DIR__) : (is_file(__DIR__ . '/../facilit-app/app/bootstrap.php') ? realpath(__DIR__ . '/../facilit-app') : dirname(__DIR__));
require $__app . '/app/bootstrap.php';
require APP_ROOT . '/database/Installer.php';

$configFile = APP_DIR . '/config.php';

function write_config(array $cfg): void
{
    $export = var_export($cfg, true);
    file_put_contents(APP_DIR . '/config.php', "<?php\n// Gerado pelo instalador em " . date('d/m/Y H:i') . "\nreturn $export;\n");
}

if (PHP_SAPI === 'cli') {
    $opt = getopt('', ['sqlite', 'base:', 'admin:', 'senha:', 'demo', 'host:', 'db:', 'user:', 'pass:']);
    $cfg = require APP_DIR . '/config.example.php';
    $cfg['base_url'] = $opt['base'] ?? 'http://localhost:8000';
    $cfg['app_key'] = bin2hex(random_bytes(32));
    if (isset($opt['sqlite'])) {
        $cfg['db']['driver'] = 'sqlite';
        $cfg['db']['sqlite_path'] = APP_ROOT . '/storage/database.sqlite';
        @unlink($cfg['db']['sqlite_path']);
    } else {
        $cfg['db'] = array_merge($cfg['db'], ['host' => $opt['host'] ?? 'localhost', 'database' => $opt['db'] ?? 'facilit_saude',
            'username' => $opt['user'] ?? 'root', 'password' => $opt['pass'] ?? '']);
    }
    write_config($cfg);
    $GLOBALS['CONFIG'] = $cfg;
    Installer::createSchema();
    Installer::seedBase('Administrador', $opt['admin'] ?? 'admin@facilitsaude.com.br', $opt['senha'] ?? 'admin123');
    if (isset($opt['demo'])) Installer::seedDemo();
    echo "Instalado.\n";
    exit;
}

if (is_file($configFile) || is_file(APP_ROOT . '/storage/instalado.lock')) {
    http_response_code(403);
    echo '<p style="font-family:sans-serif">O Facilit Saúde já está instalado. Por segurança, apague o arquivo <code>public/install.php</code> do servidor.</p>';
    exit;
}

$erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $cfg = require APP_DIR . '/config.example.php';
        $cfg['base_url'] = rtrim(trim($_POST['base_url'] ?? ''), '/');
        $cfg['force_https'] = str_starts_with($cfg['base_url'], 'https://');
        if (!preg_match('#^https?://[^/\s]+(/[\w./-]*)?$#', $cfg['base_url'])) throw new RuntimeException('Endereço do site inválido.');
        $cfg['app_key'] = bin2hex(random_bytes(32));
        $cfg['db'] = array_merge($cfg['db'], [
            'driver' => 'mysql', 'host' => trim($_POST['db_host'] ?? 'localhost'), 'port' => (int)($_POST['db_port'] ?? 3306),
            'database' => trim($_POST['db_name'] ?? ''), 'username' => trim($_POST['db_user'] ?? ''), 'password' => $_POST['db_pass'] ?? '',
        ]);
        if (strlen($_POST['admin_senha'] ?? '') < 10 || !preg_match('/[A-Za-z]/', $_POST['admin_senha']) || !preg_match('/\d/', $_POST['admin_senha'])) {
            throw new RuntimeException('A senha do administrador precisa ter pelo menos 10 caracteres, com letras e números.');
        }
        if (!filter_var($_POST['admin_email'] ?? '', FILTER_VALIDATE_EMAIL)) throw new RuntimeException('E-mail do administrador inválido.');
        $GLOBALS['CONFIG'] = $cfg;
        DB::pdo(); // testa a conexão
        Installer::createSchema();
        Installer::seedBase(trim($_POST['admin_nome'] ?: 'Administrador'), trim($_POST['admin_email']), $_POST['admin_senha']);
        if (!empty($_POST['demo'])) Installer::seedDemo();
        write_config($cfg);
        @chmod(APP_DIR . '/config.php', 0640);
        @file_put_contents(APP_ROOT . '/storage/instalado.lock', date('c'));
        header('Location: ' . $cfg['base_url'] . '/entrar?instalado=1');
        exit;
    } catch (Throwable $e) {
        $erro = $e->getMessage();
    }
}
$guessBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(str_replace('/install.php', '', $_SERVER['SCRIPT_NAME'] ?? ''), '/');
$guessBase = preg_replace('#/public$#', '', $guessBase);
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Instalar Facilit Saúde</title>
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f3f6fa;margin:0;padding:24px;color:#0f2340}
.box{max-width:560px;margin:0 auto;background:#fff;border-radius:16px;padding:28px;box-shadow:0 10px 30px rgba(10,50,100,.08)}
img{display:block;margin:0 auto 12px;max-width:220px}
h1{font-size:20px;text-align:center;margin:0 0 20px} h2{font-size:14px;text-transform:uppercase;letter-spacing:.06em;color:#5b6b82;margin:22px 0 8px}
label{display:block;font-size:13px;margin:10px 0 4px;color:#33435c} input{width:100%;padding:10px 12px;border:1px solid #cdd6e3;border-radius:10px;font-size:15px;box-sizing:border-box}
.row{display:grid;grid-template-columns:2fr 1fr;gap:10px} button{margin-top:22px;width:100%;padding:13px;border:0;border-radius:12px;background:#0b5cab;color:#fff;font-size:16px;font-weight:600;cursor:pointer}
.err{background:#fde8e8;color:#9b1c1c;padding:10px 12px;border-radius:10px;font-size:14px} .chk{display:flex;gap:8px;align-items:center;margin-top:14px;font-size:14px}.chk input{width:auto}
</style></head><body><div class="box">
<img src="assets/img/logo.png" alt="Facilit Saúde"><h1>Instalação</h1>
<?php if ($erro): ?><div class="err"><?= e($erro) ?></div><?php endif; ?>
<form method="post">
<h2>Site</h2>
<label>Endereço do site (sem barra no final)</label><input name="base_url" value="<?= e($_POST['base_url'] ?? $guessBase) ?>" required>
<h2>Banco de dados MySQL</h2>
<div class="row"><div><label>Servidor</label><input name="db_host" value="<?= e($_POST['db_host'] ?? 'localhost') ?>"></div>
<div><label>Porta</label><input name="db_port" value="<?= e($_POST['db_port'] ?? '3306') ?>"></div></div>
<label>Nome do banco</label><input name="db_name" value="<?= e($_POST['db_name'] ?? '') ?>" required>
<label>Usuário</label><input name="db_user" value="<?= e($_POST['db_user'] ?? '') ?>" required>
<label>Senha</label><input name="db_pass" type="password">
<h2>Administrador da plataforma</h2>
<label>Nome</label><input name="admin_nome" value="<?= e($_POST['admin_nome'] ?? 'Administrador') ?>">
<label>E-mail</label><input name="admin_email" type="email" value="<?= e($_POST['admin_email'] ?? '') ?>" required>
<label>Senha (mín. 10 caracteres, letras e números)</label><input name="admin_senha" type="password" required>
<label class="chk"><input type="checkbox" name="demo" value="1"> Carregar clínicas e ofertas de demonstração</label>
<button>Instalar</button>
</form></div></body></html>
