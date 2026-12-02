<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versão 1.1.15 — lembretes de renovação da assinatura pelo WhatsApp — migração ADITIVA e idempotente.
 *
 * Tabela nova "whatsapp_contact_prefs": autorização de comunicação por número (hoje: aceitar ou não os lembretes de
 * renovação; ausência de linha = aceita, como pedido). Nenhuma tabela, coluna ou registro existente é alterado.
 * O histórico de envios usa a tabela notification_logs (1.1.12), com kind "renovacao" e chave única por nível.
 * down() NÃO apaga a tabela (preserva as escolhas do cliente numa reversão; a versão anterior simplesmente a ignora).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_contact_prefs')) {
            Schema::create('whatsapp_contact_prefs', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id')->index();
                $t->ulid('whatsapp_contact_id')->unique();
                $t->boolean('renewal_reminders')->default(true);
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        // aditiva: nada é apagado (a tabela fica, sem uso, na versão anterior)
    }
};
