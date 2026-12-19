<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token Max Junior (Max 19/12/2026): saldo separato dal credito in euro, per farsi aiutare da Max Junior.
 * Un movimento per riga: + regalo/ricarica, − lavoro consegnato. Tabella nuova: non tocca le altre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('token_max_junior', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 20);                          // regalo | ricarica | lavoro
            $table->integer('token');                            // + entrano, − escono
            $table->integer('da_regalo')->default(0);            // per i lavori: quanti token presi dal regalo
            $table->timestamp('scade_il')->nullable();           // solo il regalo scade (90 giorni)
            $table->string('descrizione', 190)->nullable();
            $table->string('riferimento', 120)->nullable();      // es. promo:85, sito:12, stripe:cs_...
            $table->timestamps();
            $table->index(['tenant_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('token_max_junior');
    }
};
