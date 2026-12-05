<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** 1.1.18 — cortesia concedida pelo proprietário (prazo determinado ou indeterminado). Nunca é criada automaticamente. */
class AccountCourtesy extends Model
{
    use HasUlids;

    protected $fillable = ['account_id', 'starts_at', 'ends_at', 'reason', 'granted_by', 'revoked_at', 'revoked_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->whereNull('revoked_at')->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public static function tableReady(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('account_courtesies');
    }

    public function label(): string
    {
        return $this->ends_at ? 'até '.$this->ends_at->format('d/m/Y') : 'prazo indeterminado';
    }
}
