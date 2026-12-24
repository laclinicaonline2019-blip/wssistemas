<?php
declare(strict_types=1);

function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(): string
{
    return rtrim((string)config('base_url', ''), '/');
}

function url(string $path = '', array $query = []): string
{
    $u = base_url() . '/' . ltrim($path, '/');
    if ($query) $u .= '?' . http_build_query($query);
    return $u;
}

function asset(string $path): string
{
    $file = PUBLIC_DIR . '/assets/' . $path;
    $v = is_file($file) ? filemtime($file) : 1;
    return url('assets/' . $path) . '?v=' . $v;
}

function upload_url(?string $path, string $fallback = ''): string
{
    if (!$path) return $fallback;
    return url('uploads/' . $path);
}

function redirect(string $to): never
{
    if (!preg_match('#^https?://#', $to)) $to = url($to);
    header('Location: ' . $to);
    exit;
}

function back(): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref && str_starts_with($ref, base_url())) {
        header('Location: ' . $ref);
        exit;
    }
    redirect('/');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function input(string $key, $default = null)
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function only_digits(?string $v): string
{
    return preg_replace('/\D+/', '', (string)$v);
}

function money($v): string
{
    return 'R$ ' . number_format((float)$v, 2, ',', '.');
}

function parse_money($v): float
{
    $v = trim((string)$v);
    if ($v === '') return 0.0;
    $v = str_replace(['R$', ' '], '', $v);
    if (str_contains($v, ',')) $v = str_replace(['.', ','], ['', '.'], $v);
    elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $v)) $v = str_replace('.', '', $v); // "1.200" é mil e duzentos
    return round((float)$v, 2);
}

function pct($v): string
{
    return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ',') . '%';
}

function date_br(?string $d, bool $time = true): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $time ? date('d/m/Y H:i', $t) : date('d/m/Y', $t);
}

function slugify(string $text): string
{
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    $text = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $text));
    return trim($text, '-') ?: 'item';
}

function random_code(int $len = 6, string $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'): string
{
    $s = '';
    for ($i = 0; $i < $len; $i++) $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    return $s;
}

/* ---------- Views ---------- */

function view(string $name, array $data = [], ?string $layout = 'main'): void
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_DIR . '/views/' . $name . '.php';
    $content = ob_get_clean();
    if ($layout === null) { echo $content; return; }
    require APP_DIR . '/views/layout/' . $layout . '.php';
}

function partial(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    require APP_DIR . '/views/partials/' . $name . '.php';
}

function abort(int $code = 404, string $msg = ''): never
{
    http_response_code($code);
    $titles = [403 => 'Acesso negado', 404 => 'Página não encontrada', 419 => 'Sessão expirada', 500 => 'Erro interno'];
    view('public/error', ['code' => $code, 'title' => $titles[$code] ?? 'Erro', 'msg' => $msg]);
    exit;
}

function json_out($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- Sessão / CSRF / flash ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        // 403 (e não 419): o Apache transforma códigos desconhecidos em erro 500
        Security::audit('csrf.invalido', null, null, ['caminho' => $_SERVER['REQUEST_URI'] ?? '']);
        http_response_code(403);
        view('public/error', ['code' => 403, 'title' => 'Sessão expirada', 'msg' => 'Por segurança, este formulário expirou. Volte, atualize a página e tente de novo.']);
        exit;
    }
}

function flash(string $type, string $msg): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function keep_old(): void
{
    $_SESSION['_old'] = array_diff_key($_POST, array_flip(['password', 'password_confirmation', '_csrf']));
}

function old(string $key, $default = '')
{
    return $_SESSION['_old_now'][$key] ?? $default;
}

/* ---------- Configurações da plataforma ---------- */

function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (DB::all('SELECT chave, valor FROM settings') as $r) $cache[$r['chave']] = $r['valor'];
        } catch (Throwable) {}
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function set_setting(string $key, ?string $value): void
{
    if (DB::value('SELECT COUNT(*) FROM settings WHERE chave = ?', [$key])) {
        DB::run('UPDATE settings SET valor = ? WHERE chave = ?', [$value, $key]);
    } else {
        try {
            DB::insert('settings', ['chave' => $key, 'valor' => $value]);
        } catch (PDOException) { // outro acesso criou a mesma chave neste instante
            DB::run('UPDATE settings SET valor = ? WHERE chave = ?', [$value, $key]);
        }
    }
}

/* ---------- Criptografia de segredos (tokens de gateway) ---------- */

function encrypt_secret(?string $plain): ?string
{
    if ($plain === null || $plain === '') return $plain;
    $key = hash('sha256', (string)config('app_key'), true);
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return 'enc:' . base64_encode($iv . $tag . $c);
}

function decrypt_secret(?string $stored): ?string
{
    if ($stored === null || $stored === '' || !str_starts_with($stored, 'enc:')) return $stored;
    $raw = base64_decode(substr($stored, 4));
    $key = hash('sha256', (string)config('app_key'), true);
    $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $p === false ? null : $p;
}

/* ---------- Upload de imagens ---------- */

function save_image_upload(string $field, string $folder, int $maxWidth = 1200): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Falha no envio da imagem.');
    if ($f['size'] > 6 * 1024 * 1024) throw new RuntimeException('A imagem deve ter no máximo 6 MB.');
    if (!is_uploaded_file($f['tmp_name']) && PHP_SAPI !== 'cli') throw new RuntimeException('Envio inválido.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) throw new RuntimeException('Envie uma imagem JPG, PNG ou WEBP.');
    $info = @getimagesize($f['tmp_name']);
    if (!$info || $info[0] < 50 || $info[1] < 50 || $info[0] * $info[1] > 40_000_000) throw new RuntimeException('Imagem inválida ou grande demais.');

    // Segurança: a imagem é decodificada e gravada de novo. Qualquer código escondido
    // dentro do arquivo (metadados, "polyglot", PHP) é descartado nesse processo.
    $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
    if (!$src) throw new RuntimeException('Não foi possível ler a imagem.');
    $w = imagesx($src); $h = imagesy($src);
    if ($w > $maxWidth) {
        $nh = (int)round($h * $maxWidth / $w);
        $dst = imagecreatetruecolor($maxWidth, $nh);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxWidth, $nh, $w, $h);
        imagedestroy($src);
        $src = $dst;
    }
    $folder = trim(preg_replace('#[^a-z0-9/_-]#i', '', $folder), '/');
    $dir = PUBLIC_DIR . '/uploads/' . $folder;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(12));
    $hasAlpha = $mime === 'image/png' || $mime === 'image/webp';
    if (function_exists('imagewebp')) {
        $name .= '.webp';
        $ok = imagewebp($src, "$dir/$name", 82);
    } elseif ($hasAlpha) {
        $name .= '.png';
        $ok = imagepng($src, "$dir/$name", 8);
    } else {
        $name .= '.jpg';
        $ok = imagejpeg($src, "$dir/$name", 84);
    }
    imagedestroy($src);
    if (!$ok) throw new RuntimeException('Não foi possível salvar a imagem.');
    @chmod("$dir/$name", 0644);
    return "$folder/$name";
}

/* ---------- Domínio ---------- */

function order_status_label(string $s): string
{
    return [
        'aguardando_pagamento' => 'Aguardando pagamento',
        'pago'       => 'Pago — aguardando clínica',
        'confirmado' => 'Confirmado pela clínica',
        'agendado'   => 'Agendado',
        'realizado'  => 'Realizado',
        'cancelado'  => 'Cancelado',
        'estornado'  => 'Estornado',
        'expirado'   => 'Expirado',
    ][$s] ?? $s;
}

/** Situação do pagamento, separada da situação do atendimento (usada no voucher). */
function order_status_pagamento(array $o): string
{
    if ($o['status'] === 'estornado') return 'Pagamento estornado';
    if (!$o['paid_at']) return 'Aguardando pagamento';
    return $o['status'] === 'cancelado' ? 'Cancelado, devolução em andamento' : 'Pagamento confirmado';
}

function order_status_tone(string $s): string
{
    return [
        'aguardando_pagamento' => 'warn', 'pago' => 'info', 'confirmado' => 'ok', 'agendado' => 'ok',
        'realizado' => 'done', 'cancelado' => 'bad', 'estornado' => 'bad', 'expirado' => 'muted',
    ][$s] ?? 'muted';
}

function gateway_label(?string $g): string
{
    return ['asaas' => 'Asaas', 'mercadopago' => 'Mercado Pago', 'cielo' => 'Cielo', 'demo' => 'Demonstração'][$g ?? ''] ?? '—';
}

function discount_pct(float $full, float $price): int
{
    if ($full <= 0 || $price >= $full) return 0;
    return (int)round((1 - $price / $full) * 100);
}

function stars(float $avg): string
{
    $full = (int)round($avg);
    return str_repeat('★', $full) . str_repeat('☆', 5 - $full);
}

function notify(?int $userId, ?int $clinicId, string $texto, string $link = '', string $tipo = 'info'): void
{
    DB::insert('notifications', [
        'user_id' => $userId, 'clinic_id' => $clinicId, 'tipo' => $tipo,
        'texto' => $texto, 'link' => $link, 'created_at' => now(),
    ]);
}

function log_app(string $msg, array $ctx = []): void
{
    $line = '[' . now() . '] ' . $msg . ($ctx ? ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE) : '') . PHP_EOL;
    @file_put_contents(APP_ROOT . '/storage/logs/app.log', $line, FILE_APPEND);
}

function wa_link(?string $phone, string $text = ''): string
{
    $d = only_digits($phone);
    if ($d === '') return '';
    if (strlen($d) <= 11) $d = '55' . $d;
    return 'https://wa.me/' . $d . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/** Baixa uma planilha CSV (abre direto no Excel). Textos que virariam fórmula são neutralizados. */
function csv_out(string $arquivo, array $cabecalho, iterable $linhas): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $arquivo . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $cabecalho, ';');
    foreach ($linhas as $l) {
        fputcsv($out, array_map(fn($v) => is_float($v) ? number_format($v, 2, ',', '') : (is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v), $l), ';');
    }
    exit;
}

function valid_cpf(string $cpf): bool
{
    $cpf = only_digits($cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) return false;
    for ($t = 9; $t < 11; $t++) {
        $d = 0;
        for ($c = 0; $c < $t; $c++) $d += (int)$cpf[$c] * (($t + 1) - $c);
        $d = ((10 * $d) % 11) % 10;
        if ((int)$cpf[$t] !== $d) return false;
    }
    return true;
}

function valid_cnpj(string $cnpj): bool
{
    $cnpj = only_digits($cnpj);
    if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj)) return false;
    foreach ([12, 13] as $len) {
        $w = $len === 12 ? [5,4,3,2,9,8,7,6,5,4,3,2] : [6,5,4,3,2,9,8,7,6,5,4,3,2];
        $s = 0;
        for ($i = 0; $i < $len; $i++) $s += (int)$cnpj[$i] * $w[$i];
        $r = $s % 11;
        if ((int)$cnpj[$len] !== ($r < 2 ? 0 : 11 - $r)) return false;
    }
    return true;
}

function strftime_br(?int $ts = null): string
{
    $ts ??= time();
    $m = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $d = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    return $d[(int)date('w', $ts)] . ', ' . date('j', $ts) . ' de ' . $m[(int)date('n', $ts) - 1];
}

/** Imagem da categoria: a enviada pelo administrador ou a ilustração que vem com o sistema. */
function cat_img(array $c): ?string
{
    if (!empty($c['imagem'])) return upload_url($c['imagem']);
    $f = 'img/categorias/' . preg_replace('/[^a-z0-9-]/', '', (string)($c['slug'] ?? '')) . '.svg';
    return is_file(PUBLIC_DIR . '/assets/' . $f) ? asset($f) : null;
}

/** Imagem da oferta: a do procedimento; sem ela, a da categoria. */
function oferta_img(array $o): ?string
{
    if (!empty($o['proc_imagem'])) return upload_url($o['proc_imagem']);
    return cat_img(['imagem' => $o['categoria_imagem'] ?? null, 'slug' => $o['categoria_slug'] ?? '']);
}
