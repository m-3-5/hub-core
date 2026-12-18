<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Agenda di M 3.5: richieste di appuntamento che Max conferma o rifiuta (config/agenda.php). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appuntamenti', function (Blueprint $table) {
            $table->id();
            $table->dateTime('inizio');                       // in UTC; si mostra con l'ora di Roma
            $table->dateTime('fine');
            $table->string('stato', 20)->default('richiesta'); // richiesta, confermato, rifiutato
            $table->string('nome', 120);
            $table->string('email', 190);
            $table->string('telefono', 40)->nullable();
            $table->string('attivita', 160)->nullable();
            $table->text('messaggio')->nullable();
            $table->text('risposta')->nullable();
            $table->string('lingua', 2)->default('it');
            $table->timestamp('risposta_at')->nullable();
            $table->timestamps();
            $table->index(['inizio', 'stato']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appuntamenti');
    }
};
