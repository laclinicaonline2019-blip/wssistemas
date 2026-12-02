<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versão 1.1.12 — consultor financeiro e planejamento (tudo OPCIONAL) — migração ADITIVA e idempotente.
 *
 * Reaproveita as tabelas existentes sempre que possível:
 *  - budgets (1.1.7): ganha avisos ligados/desligados e percentuais próprios. Limite de UM mês específico usa
 *    period = "MAAAA-MM" (ex.: M2026-12), sem mexer no índice único — a versão anterior só lê "mes"/"semana",
 *    então uma reversão continua funcionando;
 *  - company_settings: preferências de planejamento e de alertas por entidade (CPF/CNPJ);
 *  - entries: forma de pagamento (antes só ficava na auditoria).
 *
 * Tabelas novas: histórico de pagamentos (parcial, juros, multa, desconto), metas financeiras e seus aportes,
 * e registro de alertas enviados (sem repetição: chave única por alerta).
 * Nada existente é alterado ou apagado; colunas novas são opcionais (nulas ou com padrão).
 * Não toca em tabelas, triggers ou registros da auditoria.
 */
return new class extends Migration
{
    /** Colunas novas em tabelas que já existiam (tabela => [chave primária, colunas]). */
    private const ADDED = [
        'budgets' => ['id', ['alerts_enabled', 'alert_levels']],
        'entries' => ['id', ['payment_method']],
        'company_settings' => ['company_id', ['planning']],
    ];

    private const KEEP = 'preservado_1_1_12';

    public function up(): void
    {
        if (! Schema::hasColumn('budgets', 'alerts_enabled')) {
            Schema::table('budgets', function (Blueprint $t) {
                $t->boolean('alerts_enabled')->default(true);
                $t->string('alert_levels', 40)->nullable();   // ex.: "80,100" (null = padrão da entidade)
            });
        }

        if (! Schema::hasColumn('entries', 'payment_method')) {
            Schema::table('entries', function (Blueprint $t) {
                $t->string('payment_method', 30)->nullable();
            });
        }

        if (! Schema::hasColumn('company_settings', 'planning')) {
            Schema::table('company_settings', function (Blueprint $t) {
                // preferências opcionais (JSON em texto, compatível com MySQL 5.7): orçamento, alertas, lembretes,
                // consultor, relatórios — ausência = tudo desligado, exceto o que o cliente ativar
                $t->text('planning')->nullable();
            });
        }

        if (! Schema::hasTable('entry_payments')) {
            Schema::create('entry_payments', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id');
                $t->ulid('company_id');
                $t->ulid('entry_id');                       // conta original
                $t->ulid('paid_entry_id')->nullable();      // parte paga separada (pagamento parcial)
                $t->unsignedBigInteger('original_cents');   // valor em aberto antes do pagamento
                $t->unsignedBigInteger('amount_cents');     // valor efetivamente pago
                $t->unsignedBigInteger('interest_cents')->default(0);   // juros/multa
                $t->unsignedBigInteger('discount_cents')->default(0);
                $t->string('kind', 12);                     // total | parcial
                $t->date('paid_on');
                $t->string('method', 30)->nullable();
                $t->string('channel', 12)->nullable();
                $t->timestamps();
                $t->index(['company_id', 'entry_id']);
                $t->foreign(['account_id', 'company_id'])->references(['account_id', 'id'])->on('companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('financial_goals')) {
            Schema::create('financial_goals', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id');
                $t->ulid('company_id');
                $t->string('name', 80);
                $t->string('kind', 16);                         // economia_mensal | juntar | quitar_dividas | reserva | outro
                $t->unsignedBigInteger('target_cents');
                $t->date('deadline')->nullable();
                $t->boolean('active')->default(true);
                $t->timestamps();
                $t->index(['company_id', 'active']);
                $t->foreign(['account_id', 'company_id'])->references(['account_id', 'id'])->on('companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('goal_contributions')) {
            Schema::create('goal_contributions', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id');
                $t->ulid('company_id');
                $t->ulid('goal_id');
                $t->bigInteger('amount_cents');                 // aporte (negativo = retirada)
                $t->date('date');
                $t->string('channel', 12)->nullable();
                $t->timestamps();
                $t->index(['goal_id']);
                $t->foreign(['account_id', 'company_id'])->references(['account_id', 'id'])->on('companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('notification_logs')) {
            Schema::create('notification_logs', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id');
                $t->ulid('company_id')->nullable();
                $t->string('kind', 30);                         // orcamento | vencimento | atrasada | dividas | receber | risco | meta …
                $t->string('dedupe_key', 160)->unique();        // o mesmo alerta nunca é enviado duas vezes
                $t->string('channel', 12);                      // whatsapp | email | resposta
                $t->string('status', 12);                       // enviado | falha | ignorado
                $t->unsignedSmallInteger('attempts')->default(0);
                $t->string('detail', 255)->nullable();          // resumo sem dados pessoais
                $t->string('error', 255)->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->timestamps();
                $t->index(['account_id', 'created_at']);
            });
        }

        $this->restorePreserved();
    }

    /**
     * Reversão para a 1.1.11 SEM PERDA (mesmo método da 1.1.7):
     *  - tabelas novas (pagamentos, metas, aportes, notificações) ficam como estão — a 1.1.11 não as lê nem as copia;
     *  - as colunas novas das tabelas antigas saem, porque o backup da 1.1.11 é conferido restaurando-o num banco com o
     *    esquema dela (coluna a mais = backup "com problema" e nova atualização bloqueada). Antes disso, todo valor
     *    diferente do padrão é guardado em "preservado_1_1_12"; reaplicar a 1.1.12 devolve os valores e apaga a cópia.
     */
    public function down(): void
    {
        if (! Schema::hasTable(self::KEEP)) {
            Schema::create(self::KEEP, function (Blueprint $t) {
                $t->id();
                $t->string('tbl', 40);
                $t->string('row_id', 40);
                $t->text('data');
                $t->index(['tbl', 'row_id']);
            });
        }
        foreach (self::ADDED as $table => [$pk, $cols]) {
            $present = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($table, $c)));
            if (! $present) {
                continue;
            }
            DB::table($table)->select(array_merge([$pk], $present))->orderBy($pk)->chunk(500, function ($rows) use ($table, $pk, $present) {
                $keep = [];
                foreach ($rows as $r) {
                    $data = array_filter(array_intersect_key((array) $r, array_flip($present)),
                        fn ($v, $k) => $v !== null && ! ($k === 'alerts_enabled' && (bool) $v), ARRAY_FILTER_USE_BOTH);
                    if ($data) {
                        $keep[] = ['tbl' => $table, 'row_id' => (string) $r->{$pk}, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE)];
                    }
                }
                if ($keep) {
                    DB::table(self::KEEP)->insert($keep);
                }
            });
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($present));
        }
    }

    /** Reaplicação depois de uma reversão: devolve os valores guardados por down(). */
    private function restorePreserved(): void
    {
        if (! Schema::hasTable(self::KEEP)) {
            return;
        }
        DB::table(self::KEEP)->orderBy('id')->chunk(500, function ($rows) {
            foreach ($rows as $r) {
                $data = json_decode((string) $r->data, true);
                if (is_array($data) && isset(self::ADDED[$r->tbl])) {
                    [$pk, $cols] = self::ADDED[$r->tbl];
                    DB::table($r->tbl)->where($pk, $r->row_id)->update(array_intersect_key($data, array_flip($cols)));
                }
            }
        });
        Schema::drop(self::KEEP);
    }
};
