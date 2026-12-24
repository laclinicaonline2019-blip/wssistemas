<?php
declare(strict_types=1);

/**
 * Envio de e-mail pelo PHP mail() — funciona na HostGator sem configuração extra.
 * Crie no cPanel a conta de e-mail usada como remetente (ex.: nao-responda@seudominio.com.br)
 * e informe em config.php ('mail_from'). Em testes, grava em storage/logs/mail.log.
 */
final class Mailer
{
    /** @param array $anexos [nome.pdf => conteúdo] */
    public static function send(string $to, string $subject, string $body, array $anexos = []): bool
    {
        $to = filter_var($to, FILTER_VALIDATE_EMAIL) ?: '';
        if ($to === '') return false;
        $from = (string)config('mail_from', 'nao-responda@' . (parse_url(base_url(), PHP_URL_HOST) ?: 'localhost'));
        $subject = str_replace(["\r", "\n"], '', $subject); // impede injeção de cabeçalhos
        if (config('mail_log_only') || PHP_SAPI === 'cli-server') {
            @file_put_contents(APP_ROOT . '/storage/logs/mail.log', '[' . now() . "] Para: $to | $subject\n$body\n" . ($anexos ? 'Anexos: ' . implode(', ', array_keys($anexos)) . "\n" : '') . "\n", FILE_APPEND);
            return true;
        }
        $headers = [
            'From: Facilit Saúde <' . $from . '>',
            'Reply-To: ' . (setting('contato_email') ?: $from),
            'MIME-Version: 1.0',
        ];
        if ($anexos) {
            $b = 'fs' . bin2hex(random_bytes(12));
            $headers[] = "Content-Type: multipart/mixed; boundary=\"$b\"";
            $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$body\r\n";
            foreach ($anexos as $nome => $dados) {
                $body .= "--$b\r\nContent-Type: application/pdf; name=\"$nome\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$nome\"\r\n\r\n" . chunk_split(base64_encode($dados));
            }
            $body .= "--$b--";
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: 8bit';
        }
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers), '-f' . $from);
        if (!$ok) log_app('Falha ao enviar e-mail', ['para' => $to, 'assunto' => $subject]);
        return $ok;
    }
}
