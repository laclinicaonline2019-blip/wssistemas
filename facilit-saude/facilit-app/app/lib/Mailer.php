<?php
declare(strict_types=1);

/**
 * Envio de e-mail pelo PHP mail() — funciona na HostGator sem configuração extra.
 * Crie no cPanel a conta de e-mail usada como remetente (ex.: nao-responda@seudominio.com.br)
 * e informe em config.php ('mail_from'). Em testes, grava em storage/logs/mail.log.
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $to = filter_var($to, FILTER_VALIDATE_EMAIL) ?: '';
        if ($to === '') return false;
        $from = (string)config('mail_from', 'nao-responda@' . (parse_url(base_url(), PHP_URL_HOST) ?: 'localhost'));
        $subject = str_replace(["\r", "\n"], '', $subject); // impede injeção de cabeçalhos
        if (config('mail_log_only') || PHP_SAPI === 'cli-server') {
            @file_put_contents(APP_ROOT . '/storage/logs/mail.log', '[' . now() . "] Para: $to | $subject\n$body\n\n", FILE_APPEND);
            return true;
        }
        $headers = [
            'From: Facilit Saúde <' . $from . '>',
            'Reply-To: ' . (setting('contato_email') ?: $from),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers), '-f' . $from);
        if (!$ok) log_app('Falha ao enviar e-mail', ['para' => $to, 'assunto' => $subject]);
        return $ok;
    }
}
