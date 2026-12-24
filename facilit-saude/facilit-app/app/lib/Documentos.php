<?php
declare(strict_types=1);

/**
 * Pedidos médicos, fotos e PDFs do orçamento. São dados de saúde: ficam cifrados (AES-256-GCM) fora da pasta pública,
 * só a equipe de atendimento e o próprio cliente abrem, cada abertura fica registrada e o arquivo é apagado no fim do prazo.
 */
final class Documentos
{
    public const MAX = 10 * 1024 * 1024;
    public const POR_ORCAMENTO = 8;

    private static function pasta(): string
    {
        $d = APP_ROOT . '/storage/documentos';
        if (!is_dir($d)) { mkdir($d, 0700, true); file_put_contents($d . '/.htaccess', "Require all denied\n"); }
        return $d;
    }

    private static function chave(): string
    {
        return hash_hmac('sha256', 'documentos', (string)config('app_key'), true);
    }

    public static function dias(): int
    {
        return max(7, min(1825, (int)setting('retencao_docs_dias', 90)));
    }

    /** Guarda os arquivos enviados no campo (um ou vários). @return int quantos entraram */
    public static function receber(int $quoteId, string $campo): int
    {
        $f = $_FILES[$campo] ?? null;
        if (!$f) return 0;
        foreach (['name', 'tmp_name', 'error', 'size'] as $k) $f[$k] = (array)$f[$k];
        $n = 0;
        foreach ($f['name'] as $i => $nome) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            if ($f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) throw new RuntimeException('Falha no envio de "' . mb_substr((string)$nome, 0, 60) . '". Tente de novo.');
            if ((int)DB::value('SELECT COUNT(*) FROM quote_files WHERE quote_id = ? AND apagado_em IS NULL', [$quoteId]) >= self::POR_ORCAMENTO) throw new RuntimeException('Limite de ' . self::POR_ORCAMENTO . ' arquivos por orçamento.');
            self::guardar($quoteId, (string)$nome, (string)file_get_contents($f['tmp_name'][$i], false, null, 0, self::MAX + 1));
            $n++;
        }
        return $n;
    }

    public static function guardar(int $quoteId, string $nome, string $dados): int
    {
        if ($dados === '' || strlen($dados) > self::MAX) throw new RuntimeException('Cada arquivo pode ter até 10 MB.');
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($dados);
        if ($mime === 'application/pdf') {
            if (!str_starts_with($dados, '%PDF-') || preg_match('~/(?:JavaScript|JS|Launch|EmbeddedFile|OpenAction|AA|RichMedia)\b~', $dados)) throw new RuntimeException('Este PDF tem conteúdo ativo e não é aceito. Envie uma foto ou um PDF simples.');
        } elseif (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $info = @getimagesizefromstring($dados);
            if (!$info || $info[0] * $info[1] > 40_000_000) throw new RuntimeException('Imagem inválida ou grande demais.');
            // Desenha de novo: some a localização da foto e qualquer código escondido
            $img = @imagecreatefromstring($dados);
            if (!$img) throw new RuntimeException('Não foi possível ler a imagem.');
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $giro = [3 => 180, 6 => -90, 8 => 90][(int)(@exif_read_data('data://image/jpeg;base64,' . base64_encode($dados))['Orientation'] ?? 0)] ?? 0;
                if ($giro) $img = imagerotate($img, $giro, 0);
            }
            if (imagesx($img) > 2400) $img = imagescale($img, 2400);
            ob_start(); imagejpeg($img, null, 88); $dados = (string)ob_get_clean(); $mime = 'image/jpeg';
        } else throw new RuntimeException('Envie foto (JPG, PNG ou WEBP) ou PDF.');
        $iv = random_bytes(12); $tag = '';
        $c = openssl_encrypt($dados, 'aes-256-gcm', self::chave(), OPENSSL_RAW_DATA, $iv, $tag, 'q' . $quoteId);
        $arq = bin2hex(random_bytes(20)) . '.bin';
        if (file_put_contents(self::pasta() . '/' . $arq, $iv . $tag . $c, LOCK_EX) === false) throw new RuntimeException('Não foi possível guardar o arquivo.');
        @chmod(self::pasta() . '/' . $arq, 0600);
        $nome = trim((string)preg_replace('/[^\pL\pN ._-]+/u', '', pathinfo($nome, PATHINFO_FILENAME))) ?: 'documento';
        return DB::insert('quote_files', ['quote_id' => $quoteId, 'nome' => mb_substr($nome, 0, 100) . ($mime === 'application/pdf' ? '.pdf' : '.jpg'), 'arquivo' => $arq, 'mime' => $mime, 'tamanho' => strlen($dados),
            'enviado_por' => Auth::id(), 'apagar_em' => date('Y-m-d', strtotime('+' . self::dias() . ' days')), 'created_at' => now()]);
    }

    /** Entrega o arquivo aberto. Quem chama já conferiu a permissão. */
    public static function entregar(array $f): never
    {
        $raw = $f['apagado_em'] ? false : @file_get_contents(self::pasta() . '/' . basename($f['arquivo']));
        $d = $raw ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::chave(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'q' . $f['quote_id']) : false;
        if ($d === false) abort(404, 'Este arquivo já foi apagado.');
        Security::audit('documento.abrir', 'quote_file', (int)$f['id'], ['orcamento' => $f['quote_id']]);
        header('Content-Type: ' . $f['mime']);
        header('Content-Disposition: ' . ($f['mime'] === 'application/pdf' ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode($f['nome']));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($d));
        echo $d;
        exit;
    }

    public static function apagar(array $f): void
    {
        $a = self::pasta() . '/' . basename($f['arquivo']);
        if (is_file($a)) @unlink($a);
        DB::update('quote_files', ['apagado_em' => now(), 'nome' => 'apagado'], 'id = :id', ['id' => $f['id']]);
    }

    public static function vencidos(): void
    {
        foreach (DB::all('SELECT * FROM quote_files WHERE apagado_em IS NULL AND apagar_em < ? LIMIT 100', [date('Y-m-d')]) as $f) self::apagar($f);
    }
}
