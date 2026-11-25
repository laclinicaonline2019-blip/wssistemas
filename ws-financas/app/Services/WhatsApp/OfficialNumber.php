<?php

namespace App\Services\WhatsApp;

use App\Models\PlatformSetting;

/**
 * Número oficial do WhatsApp do WS Finanças em Dia — UM número atende todos os clientes (cada cliente é identificado
 * pelo telefone autorizado que escreve; dados e permissões continuam isolados por cliente).
 *
 * Cadastrado pelo proprietário no painel (Sistema e backups → WhatsApp oficial) e guardado no banco DESTA instalação:
 * homologação e produção têm bancos diferentes, então cada uma tem o seu número. Sem cadastro no painel, usa
 * WHATSAPP_DISPLAY_NUMBER do .env (compatibilidade). Número ausente ou inválido = nenhum link é gerado.
 */
final class OfficialNumber
{
    public const KEY = 'whatsapp.official_number';

    private static ?array $cache = null;

    /** Normaliza para dígitos com DDI (55 + DDD + número); null se não for um número válido. */
    public static function normalize(?string $value): ?string
    {
        $d = preg_replace('/\D/', '', (string) $value) ?? '';
        $international = str_starts_with(ltrim((string) $value), '+');   // "+1 415…": DDI informado, não é número brasileiro sem o 55
        if (! $international && strlen($d) >= 10 && strlen($d) <= 11) {
            $d = '55'.$d;   // número brasileiro informado sem o 55
        }
        if (str_starts_with($d, '55')) {
            return strlen($d) === 12 || strlen($d) === 13 ? $d : null;
        }

        return strlen($d) >= 11 && strlen($d) <= 15 ? $d : null;   // outro país (DDI + número)
    }

    /** @return array{digits:string, display:string, source:string}|null */
    public static function get(): ?array
    {
        if (self::$cache !== null) {
            return self::$cache ?: null;
        }
        $panel = null;
        try {
            $panel = PlatformSetting::get(self::KEY);
        } catch (\Throwable) {
            // banco indisponível (instalação/atualização em andamento): cai para o .env
        }
        $source = $panel ? 'painel' : 'env';
        $digits = self::normalize($panel ?: (string) config('services.whatsapp.display_number'));
        self::$cache = $digits ? ['digits' => $digits, 'display' => self::format($digits), 'source' => $source] : [];

        return self::$cache ?: null;
    }

    public static function configured(): bool
    {
        return self::get() !== null;
    }

    public static function display(): ?string
    {
        return self::get()['display'] ?? null;
    }

    /** Link que abre a conversa com o número oficial, com a mensagem já preenchida; null se não houver número. */
    public static function link(?string $text = null): ?string
    {
        $n = self::get();
        if (! $n) {
            return null;
        }

        return 'https://wa.me/'.$n['digits'].($text !== null && $text !== '' ? '?text='.rawurlencode($text) : '');
    }

    /** Mensagem de validação: só os 6 dígitos do código (o assistente procura exatamente esse padrão). */
    public static function validationText(string $code): string
    {
        return 'Código de validação do WS Finanças em Dia: '.substr($code, 0, 3).' '.substr($code, 3);
    }

    public static function save(?string $value): void
    {
        PlatformSetting::query()->whereKey(self::KEY)->delete();
        if ($value !== null) {
            PlatformSetting::put(self::KEY, $value);
        }
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function format(string $digits): string
    {
        if (str_starts_with($digits, '55') && (strlen($digits) === 12 || strlen($digits) === 13)) {
            $ddd = substr($digits, 2, 2);
            $n = substr($digits, 4);

            return '+55 ('.$ddd.') '.substr($n, 0, -4).'-'.substr($n, -4);
        }

        return '+'.$digits;
    }
}
