<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 1.1.18 — dados de controle da conta: conta de teste, etapa do cadastro e hash do CPF/CNPJ (para impedir duplicidade). */
class AccountMeta extends Model
{
    protected $table = 'account_meta';

    protected $primaryKey = 'account_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['account_id', 'is_test', 'test_marked_by', 'test_marked_at', 'document_hash', 'signup_step', 'onboarding_done_at'];

    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'test_marked_at' => 'datetime', 'onboarding_done_at' => 'datetime'];
    }

    public static function documentHash(?string $document): ?string
    {
        $d = preg_replace('/\D/', '', (string) $document) ?? '';

        return $d !== '' ? hash_hmac('sha256', 'doc|'.$d, (string) config('app.key')) : null;
    }

    public static function for(string $accountId): self
    {
        return static::query()->firstOrCreate(['account_id' => $accountId]);
    }
}
