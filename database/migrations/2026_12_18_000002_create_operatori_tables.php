<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operatori (bot) che lavorano dentro inm35.it con una chiave dedicata: Max Junior per primo (Max 18/12/2026).
 * Solo bozze; pubblicare e rispondere ai clienti lo approva Max. Docs: docs/API-OPERATORE.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operatori', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 80);
            $table->boolean('attivo')->default(true);
            $table->foreignId('creato_da')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('operatore_token', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operatore_id')->constrained('operatori')->cascadeOnDelete();
            $table->string('nome', 80);
            $table->string('prefisso', 12);            // le prime lettere, per riconoscerla nel pannello
            $table->string('hash', 64)->unique();      // sha256: la chiave intera non si salva
            $table->json('scope');
            $table->json('tenant_ids');                // solo queste attività
            $table->timestamp('scade_il');
            $table->timestamp('usato_il')->nullable();
            $table->timestamp('revocato_il')->nullable();
            $table->foreignId('creato_da')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('operatore_approvazioni', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operatore_id')->constrained('operatori')->cascadeOnDelete();
            $table->string('tipo', 30);                // sito, promo, risposta_ticket
            $table->unsignedBigInteger('oggetto_id');
            $table->json('dati')->nullable();          // es. il testo della risposta al cliente
            $table->text('nota')->nullable();          // cosa scrive il bot a Max
            $table->string('stato', 20)->default('in_attesa'); // in_attesa, approvata, rifiutata, scaduta
            $table->text('motivo')->nullable();        // perché Max ha rifiutato
            $table->foreignId('deciso_da')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deciso_il')->nullable();
            $table->string('url_pubblicato', 500)->nullable();
            $table->timestamps();
            $table->index(['stato', 'updated_at']);
            $table->index(['operatore_id', 'updated_at']);
        });

        Schema::create('operatore_idempotenza', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operatore_token_id')->constrained('operatore_token')->cascadeOnDelete();
            $table->string('chiave', 120);
            $table->string('impronta', 64);            // metodo + indirizzo + corpo
            $table->unsignedSmallInteger('status');
            $table->longText('risposta');
            $table->timestamps();
            $table->unique(['operatore_token_id', 'chiave']);
        });

        Schema::create('operatore_registro', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operatore_id')->constrained('operatori')->cascadeOnDelete();
            $table->foreignId('operatore_token_id')->nullable()->constrained('operatore_token')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('request_id', 40);
            $table->string('metodo', 8);
            $table->string('percorso', 300);
            $table->string('scope', 40)->nullable();
            $table->unsignedSmallInteger('status');
            $table->json('prima')->nullable();
            $table->json('dopo')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['operatore_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operatore_registro');
        Schema::dropIfExists('operatore_idempotenza');
        Schema::dropIfExists('operatore_approvazioni');
        Schema::dropIfExists('operatore_token');
        Schema::dropIfExists('operatori');
    }
};
