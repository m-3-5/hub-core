<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Strada C (Max 29/12/2026): le modifiche di chi ha preso una scheda. Ogni modifica si salva (prima e dopo) per poterla
// annullare; quelle da controllare aspettano Max. E le segnalazioni «Non è la sua attività».
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modifiche_titolare', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('richiesta_titolare_id')->nullable()->constrained('richieste_titolare')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('chi');          // nome, email, cellulare di chi ha modificato
            $table->json('campi');        // cosa è cambiato (etichette)
            $table->json('prima');
            $table->json('dopo');
            $table->string('stato', 20);  // in_attesa | approvata | rifiutata | automatica | annullata
            $table->string('motivo', 60)->nullable(); // perché aspetta Max: prova, dati, segnalata
            $table->timestamp('deciso_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'stato']);
        });
        Schema::create('segnalazioni_titolare', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attivita_trovata_id')->constrained('attivita_trovate')->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nome', 120);
            $table->string('telefono', 30);
            $table->string('messaggio', 1000)->nullable();
            $table->timestamp('consenso_at');
            $table->string('stato', 20)->default('aperta'); // aperta | vera | falsa
            $table->timestamp('deciso_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'stato']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('segnalazioni_titolare');
        Schema::dropIfExists('modifiche_titolare');
    }
};
