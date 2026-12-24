<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 21 — Marketing com agentes de IA, por empresa e com aprovação humana.
 *
 * - marketing_profiles: o que a empresa vende, para quem, onde (um por empresa).
 * - marketing_campaigns: campanha, situação e aprovação (quem, quando e o hash do conteúdo aprovado).
 * - marketing_steps: entrega de cada agente (concorrentes, copy, criativos, vídeo, tráfego, organização, resultados).
 * - marketing_images: fotos usadas no vídeo (disco privado). - marketing_results: números informados por período.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_profiles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('company_id', 26)->unique();
            $table->text('offer')->comment('Serviços/produtos divulgados');
            $table->text('audience')->nullable();
            $table->string('region', 255);
            $table->text('differentials')->nullable();
            $table->text('competitors')->nullable();
            $table->string('tone', 255)->nullable();
            $table->text('restrictions')->nullable()->comment('O que nunca dizer');
            $table->string('legal_notice', 500)->nullable()->comment('Identificação obrigatória nas peças (responsável técnico, CRM/RQE)');
            $table->datetimes();

            $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
        });

        Schema::create('marketing_campaigns', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('company_id', 26);
            $table->string('title', 150);
            $table->text('objective');
            $table->json('channels');
            $table->unsignedBigInteger('budget_cents')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('generating')->comment('generating, review, approved, rejected, failed, published');
            $table->char('created_by', 26)->nullable();
            $table->char('decided_by', 26)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->char('approved_hash', 64)->nullable()->comment('SHA-256 do conteúdo exato que foi aprovado');
            $table->dateTime('published_at')->nullable();
            $table->char('published_by', 26)->nullable();
            $table->string('published_url', 500)->nullable();
            $table->datetimes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'status', 'created_at']);
            $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
        });

        Schema::create('marketing_steps', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('company_id', 26);
            $table->char('campaign_id', 26);
            $table->string('agent', 20);
            $table->unsignedSmallInteger('position');
            $table->string('status', 20)->default('pending')->comment('pending, running, done, failed');
            $table->longText('content')->nullable();
            $table->json('sources')->nullable();
            $table->string('feedback', 1000)->nullable()->comment('Ajuste pedido na revisão');
            $table->string('error', 500)->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->datetimes();

            $table->unique(['campaign_id', 'agent']);
            $table->foreign(['company_id', 'campaign_id'])->references(['company_id', 'id'])->on('marketing_campaigns')->cascadeOnDelete();
        });

        Schema::create('marketing_images', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('company_id', 26);
            $table->char('campaign_id', 26);
            $table->string('mime', 40);
            $table->string('path', 255);
            $table->char('sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->datetimes();

            $table->foreign(['company_id', 'campaign_id'])->references(['company_id', 'id'])->on('marketing_campaigns')->cascadeOnDelete();
        });

        Schema::create('marketing_results', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('company_id', 26);
            $table->char('campaign_id', 26);
            $table->string('channel', 20);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('spend_cents')->default(0);
            $table->unsignedBigInteger('revenue_cents')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('leads')->default(0);
            $table->unsignedInteger('appointments')->default(0);
            $table->datetimes();

            $table->foreign(['company_id', 'campaign_id'])->references(['company_id', 'id'])->on('marketing_campaigns')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE marketing_campaigns ADD CONSTRAINT marketing_campaigns_check CHECK (status IN ('generating','review','approved','rejected','failed','published'))");
        DB::statement("ALTER TABLE marketing_campaigns ADD CONSTRAINT marketing_campaigns_approval_check CHECK (status NOT IN ('approved','published') OR (approved_hash IS NOT NULL AND decided_by IS NOT NULL))");
        DB::statement("ALTER TABLE marketing_steps ADD CONSTRAINT marketing_steps_check CHECK (status IN ('pending','running','done','failed'))");
    }

    public function down(): void
    {
        foreach (['marketing_results', 'marketing_images', 'marketing_steps', 'marketing_campaigns', 'marketing_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
