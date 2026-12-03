<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 21 — venda online.
 * - companies: origem do cadastro e aceite dos termos (versão, data, IP).
 * - tutorial_videos: vídeos de ajuda mantidos pela PLATAFORMA e exibidos a todas as clínicas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('signup_source', 20)->nullable()->after('settings')->comment('platform, online');
            $t->string('terms_version', 20)->nullable()->after('signup_source');
            $t->timestamp('terms_accepted_at')->nullable()->after('terms_version');
            $t->string('terms_accepted_ip', 45)->nullable()->after('terms_accepted_at');
        });

        Schema::create('tutorial_videos', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->string('title', 150);
            $t->text('description')->nullable();
            $t->string('url', 500);
            $t->string('provider', 10)->comment('youtube, vimeo');
            $t->string('video_id', 40);
            $t->string('screen', 40)->nullable()->comment('tela do sistema (config help.screens) — botão Ajuda');
            $t->unsignedSmallInteger('duration_minutes')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['is_active', 'screen', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutorial_videos');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn(['signup_source', 'terms_version', 'terms_accepted_at', 'terms_accepted_ip']));
    }
};
