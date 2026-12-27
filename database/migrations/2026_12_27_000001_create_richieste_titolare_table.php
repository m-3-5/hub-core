<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Richieste «Sei il titolare?» (Max 27/12/2026): chi prende una scheda e si registra.
 * La scheda passa all'attività solo con il codice giusto (WhatsApp al numero della scheda) o con «Approva» di Max.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('richieste_titolare', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attivita_trovata_id')->constrained('attivita_trovate')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stato', 20)->default('in_attesa'); // in_attesa | approvata | rifiutata
            $table->string('come', 20)->nullable();             // codice | max
            $table->string('codice_hash')->nullable();
            $table->unsignedTinyInteger('codice_tentativi')->default(0);
            $table->timestamp('codice_inviato_at')->nullable();
            $table->timestamp('deciso_at')->nullable();
            $table->timestamps();
            $table->index(['stato', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('richieste_titolare');
    }
};
