<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versão 1.1.9 — IA com vários fornecedores e planos com/sem IA — migração ADITIVA e idempotente.
 *
 * Só TABELAS NOVAS (nenhuma coluna nova em tabelas existentes): assim uma reversão para a 1.1.8 não interfere na
 * conferência dos backups dela. Não toca em auditoria, lançamentos, assinaturas ou WhatsApp.
 *  - ai_providers: fornecedores (Groq, OpenAI, Gemini, Anthropic, DeepSeek) — chave CRIPTOGRAFADA com a APP_KEY;
 *  - ai_usage_logs: consumo, erros e custo estimado por chamada (sem o conteúdo das mensagens);
 *  - plan_ai_prices: preço do plano COM IA (o preço atual do plano passa a ser o "sem IA");
 *  - subscription_ai: se a assinatura do cliente é com IA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_providers')) {
            Schema::create('ai_providers', function (Blueprint $t) {
                $t->string('code', 20)->primary();            // groq | openai | gemini | anthropic | deepseek
                $t->boolean('enabled')->default(false);
                $t->text('api_key')->nullable();               // criptografada (APP_KEY)
                $t->string('model', 120)->nullable();
                $t->decimal('price_in_usd', 10, 4)->default(0);  // US$ por 1 milhão de tokens de entrada (estimativa editável)
                $t->decimal('price_out_usd', 10, 4)->default(0); // US$ por 1 milhão de tokens de saída
                $t->timestamp('last_test_at')->nullable();
                $t->boolean('last_test_ok')->nullable();
                $t->string('last_test_info', 190)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('ai_usage_logs')) {
            Schema::create('ai_usage_logs', function (Blueprint $t) {
                $t->id();
                $t->ulid('account_id')->nullable();
                $t->string('provider', 20);
                $t->string('model', 120)->nullable();
                $t->string('feature', 20);                     // interpretar | categorizar | orientar | analise | relatorio | teste
                $t->string('status', 12);                      // ok | erro | limite | pausado | invalido
                $t->string('error_code', 40)->nullable();
                $t->unsignedSmallInteger('http')->nullable();
                $t->unsignedInteger('input_tokens')->default(0);
                $t->unsignedInteger('output_tokens')->default(0);
                $t->unsignedBigInteger('cost_usd_micros')->default(0);
                $t->unsignedInteger('ms')->default(0);
                $t->boolean('fallback')->default(false);       // atendida pelo fornecedor secundário
                $t->timestamp('created_at')->nullable();
                $t->index('created_at');
                $t->index(['account_id', 'created_at']);
                $t->index(['provider', 'created_at']);
            });
        }
        if (! Schema::hasTable('plan_ai_prices')) {
            Schema::create('plan_ai_prices', function (Blueprint $t) {
                $t->ulid('plan_id')->primary();
                $t->boolean('offered')->default(false);       // plano oferece a opção "com IA"
                $t->unsignedBigInteger('price_monthly_cents')->default(0);
                $t->unsignedBigInteger('price_yearly_cents')->default(0);
                $t->timestamps();
                $t->foreign('plan_id')->references('id')->on('plans')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('subscription_ai')) {
            Schema::create('subscription_ai', function (Blueprint $t) {
                $t->ulid('subscription_id')->primary();
                $t->ulid('account_id')->index();
                $t->boolean('with_ai')->default(false);
                $t->timestamps();
                $t->foreign('subscription_id')->references('id')->on('subscriptions')->cascadeOnDelete();
            });
        }
    }

    /** Nada é removido: as tabelas novas guardam configuração e escolhas dos clientes; a 1.1.8 apenas não as usa. */
    public function down(): void {}
};
