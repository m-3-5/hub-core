<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Traduzioni dei contenuti dei clienti (Max 16/12/2026): promo, servizi e prodotti, articoli/novità del sito.
 * Si traduce solo quando il cliente preme «Traduci»: subito con l'IA (0,20 € + IVA dal credito) oppure gratis «chiedi a Max» (stato richiesta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traduzioni_contenuti', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 20);          // promo | servizio | articolo
            $table->string('oggetto', 80);       // id della promo / del servizio, id del post per gli articoli
            $table->string('lingua', 5);
            $table->string('stato', 20)->default('richiesta'); // richiesta (aspetta Max o la notte) | fatta
            $table->string('modo', 10)->default('ia');         // ia (pagata subito) | max (richiesta gratis)
            $table->json('campi')->nullable();   // i testi tradotti
            $table->string('hash', 32)->nullable(); // impronta dei testi originali tradotti
            $table->timestamp('fatta_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'tipo', 'oggetto', 'lingua']);
            $table->index('stato');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traduzioni_contenuti');
    }
};
