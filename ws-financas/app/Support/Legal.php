<?php

namespace App\Support;

use App\Models\LegalAcceptance;
use App\Models\PlatformSetting;
use Illuminate\Http\Request;

/**
 * 1.1.18 — dados oficiais da empresa responsável (preenchidos pelo proprietário em Sistema → Dados da empresa) e versão
 * vigente dos termos/política. Nenhum dado é inventado: campo vazio aparece como "[A PREENCHER: …]" nos documentos.
 */
final class Legal
{
    public const KEY = 'empresa.dados';

    /** Versão dos documentos. Mude ao alterar o texto: novos aceites passam a registrar a nova versão. */
    public const TERMS_VERSION = '2026-12-1.1.18';

    public const PRIVACY_VERSION = '2026-12-1.1.18';

    public const FIELDS = [
        'razao_social' => 'Razão social', 'nome_fantasia' => 'Nome fantasia', 'cnpj' => 'CNPJ', 'endereco' => 'Endereço completo',
        'email_suporte' => 'E-mail de suporte', 'telefone_suporte' => 'Telefone/WhatsApp de suporte', 'encarregado_nome' => 'Encarregado de dados (DPO) — nome',
        'encarregado_email' => 'Encarregado de dados (DPO) — e-mail', 'foro' => 'Foro (cidade/UF)',
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            try {
                self::$cache = (array) (PlatformSetting::get(self::KEY, []) ?? []);
            } catch (\Throwable) {
                self::$cache = [];
            }
        }

        return self::$cache;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function raw(string $field): string
    {
        $v = trim((string) (self::all()[$field] ?? ''));
        if ($v === '' && $field === 'email_suporte') {
            $env = (string) config('wsf.brand.support_email');
            $v = $env !== '' && ! str_contains($env, 'example.com') && ! str_contains($env, 'seudominio') ? $env : '';
        }

        return $v;
    }

    /** Valor para exibir nos documentos (marcador visível quando vazio). */
    public static function get(string $field): string
    {
        $v = self::raw($field);

        return $v !== '' ? $v : '[A PREENCHER: '.(self::FIELDS[$field] ?? $field).']';
    }

    public static function complete(): bool
    {
        foreach (['razao_social', 'cnpj', 'endereco', 'email_suporte', 'encarregado_email'] as $f) {
            if (self::raw($f) === '') {
                return false;
            }
        }

        return true;
    }

    public static function save(array $data): void
    {
        $clean = [];
        foreach (array_keys(self::FIELDS) as $f) {
            $clean[$f] = mb_substr(trim((string) ($data[$f] ?? '')), 0, 250);
        }
        PlatformSetting::put(self::KEY, $clean);
        self::flush();
    }

    /** Registra o aceite dos termos e da política (versão, data e hora). */
    public static function recordAcceptance(string $accountId, ?string $userId, Request $request): void
    {
        foreach (['termos' => self::TERMS_VERSION, 'privacidade' => self::PRIVACY_VERSION] as $doc => $version) {
            LegalAcceptance::query()->create(['account_id' => $accountId, 'user_id' => $userId, 'document' => $doc, 'version' => $version, 'accepted_at' => now(),
                'ip_hash' => $request->ip() ? hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')) : null,
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 190) ?: null]);
        }
    }
}
