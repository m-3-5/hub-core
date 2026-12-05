<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prenotazioni dal cittadino al negozio (proposta d'acquisto) con la loro chat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prenotazioni', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prodotto_id')->nullable()->constrained('prodotti_ricerca')->nullOnDelete();
            $table->string('prodotto_nome', 255);
            $table->unsignedInteger('quantita')->default(1);
            $table->string('stato', 20)->default('in_attesa'); // in_attesa, confermata, non_disponibile, proposta, annullata
            $table->string('cliente_email', 190);
            $table->string('cliente_nome', 120)->nullable();
            $table->string('cliente_rif', 60)->nullable();
            $table->string('origine', 40)->default('piramide35');
            $table->string('lingua', 2)->default('it');
            $table->string('comune', 80)->nullable();
            $table->boolean('scaricata')->default(false);
            $table->timestamp('risposta_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'stato']);
            $table->index('cliente_email');
        });

        Schema::create('prenotazione_messaggi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prenotazione_id')->constrained('prenotazioni')->cascadeOnDelete();
            $table->string('da', 10); // cliente, azienda, max
            $table->text('testo');
            $table->timestamp('created_at')->nullable();
            $table->index(['prenotazione_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prenotazione_messaggi');
        Schema::dropIfExists('prenotazioni');
    }
};
