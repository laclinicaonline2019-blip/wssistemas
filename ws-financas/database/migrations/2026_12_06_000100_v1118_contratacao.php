<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versão 1.1.18 — contratação com pagamento antecipado, cortesias, ativação do WhatsApp no cadastro, aceite versionado
 * dos termos e contas de teste — migração ADITIVA e idempotente.
 *
 * Só TABELAS NOVAS (nenhuma coluna nova nem alteração em tabelas existentes), como nas versões anteriores: uma reversão
 * para a 1.1.17 simplesmente ignora estas tabelas. Nenhum dado existente é alterado; a única escrita é o preenchimento
 * de account_meta.document_hash (hash do CPF/CNPJ já cadastrado), usado para impedir CPF/CNPJ repetido em novos cadastros.
 *
 *  - account_courtesies: cortesia por prazo determinado ou indeterminado, concedida só pelo proprietário;
 *  - account_meta: conta de teste (marcada pelo proprietário), etapa do cadastro e hash do CPF/CNPJ;
 *  - whatsapp_activations: código de ativação do WhatsApp gerado no cadastro (código criptografado + hash de busca);
 *  - whatsapp_consents: autorização expressa para mensagens automáticas (relatórios, lembretes, avisos) e descadastro;
 *  - legal_acceptances: versão dos termos e da política aceitos, com data e hora.
 * down() NÃO apaga nada (preserva cortesias, aceites e autorizações numa reversão).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('account_courtesies')) {
            Schema::create('account_courtesies', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id')->index();
                $t->timestamp('starts_at')->nullable();
                $t->timestamp('ends_at')->nullable();        // null = prazo indeterminado
                $t->string('reason', 200)->nullable();
                $t->ulid('granted_by')->nullable();
                $t->timestamp('revoked_at')->nullable();
                $t->ulid('revoked_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('account_meta')) {
            Schema::create('account_meta', function (Blueprint $t) {
                $t->ulid('account_id')->primary();
                $t->boolean('is_test')->default(false);
                $t->ulid('test_marked_by')->nullable();
                $t->timestamp('test_marked_at')->nullable();
                $t->string('document_hash', 64)->nullable()->index();
                $t->string('signup_step', 20)->nullable();     // plano | whatsapp | pagamento | concluido
                $t->timestamp('onboarding_done_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('whatsapp_activations')) {
            Schema::create('whatsapp_activations', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id')->index();
                $t->ulid('user_id')->nullable();
                $t->text('phone');                            // criptografado (APP_KEY)
                $t->string('phone_hash', 64)->index();
                $t->string('phone_last4', 4)->nullable();
                $t->text('code');                             // criptografado: reexibido se o cliente voltar à página
                $t->string('code_hash', 64)->unique();
                $t->timestamp('expires_at');
                $t->unsignedSmallInteger('attempts')->default(0);
                $t->boolean('auto_messages')->default(false); // autorização marcada na tela de ativação
                $t->timestamp('confirmed_at')->nullable();
                $t->ulid('whatsapp_contact_id')->nullable();
                $t->timestamp('canceled_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('whatsapp_consents')) {
            Schema::create('whatsapp_consents', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id')->index();
                $t->ulid('whatsapp_contact_id')->unique();
                $t->boolean('auto_messages')->default(false);
                $t->timestamp('granted_at')->nullable();
                $t->timestamp('revoked_at')->nullable();
                $t->string('source', 20)->nullable();          // cadastro | painel | whatsapp
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('legal_acceptances')) {
            Schema::create('legal_acceptances', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->ulid('account_id')->index();
                $t->ulid('user_id')->nullable();
                $t->string('document', 20);                    // termos | privacidade
                $t->string('version', 40);
                $t->timestamp('accepted_at');
                $t->string('ip_hash', 64)->nullable();
                $t->string('user_agent', 190)->nullable();
                $t->timestamps();
                $t->index(['account_id', 'document']);
            });
        }

        // hash do CPF/CNPJ das contas existentes (só para a conferência de duplicidade; o documento continua criptografado)
        if (Schema::hasTable('accounts')) {
            $crypt = app('encrypter');
            foreach (DB::table('accounts')->select('id', 'document')->get() as $a) {
                if (DB::table('account_meta')->where('account_id', $a->id)->exists()) {
                    continue;
                }
                $hash = null;
                try {
                    $doc = $a->document ? preg_replace('/\D/', '', (string) $crypt->decryptString($a->document)) : '';
                    $hash = $doc !== '' ? hash_hmac('sha256', 'doc|'.$doc, (string) config('app.key')) : null;
                } catch (Throwable) {
                    // documento ilegível (outra chave): fica sem hash, sem impedir a migração
                }
                DB::table('account_meta')->insert(['account_id' => $a->id, 'document_hash' => $hash, 'onboarding_done_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // aditiva: nada é apagado (as tabelas ficam, sem uso, na versão anterior)
    }
};
