<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Fornecedor de IA configurado pelo proprietário. A chave fica criptografada (APP_KEY) e nunca é exibida inteira. */
class AiProvider extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'enabled', 'api_key', 'model', 'price_in_usd', 'price_out_usd', 'last_test_at', 'last_test_ok', 'last_test_info'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'api_key' => 'encrypted', 'last_test_at' => 'datetime', 'last_test_ok' => 'boolean', 'price_in_usd' => 'float', 'price_out_usd' => 'float'];
    }

    /** Chave legível? (troca da APP_KEY deixa as chaves salvas ilegíveis — é preciso cadastrar de novo) */
    public function keyOrNull(): ?string
    {
        try {
            $k = $this->api_key;

            return is_string($k) && $k !== '' ? $k : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function keyUnreadable(): bool
    {
        return $this->getRawOriginal('api_key') !== null && $this->keyOrNull() === null;
    }

    /** "••••ab12" — só os 4 últimos caracteres. */
    public function maskedKey(): ?string
    {
        $k = $this->keyOrNull();

        return $k ? '••••'.substr($k, -4) : null;
    }
}
