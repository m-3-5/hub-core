<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profili nascosti (13/12/2026, Max): attività trovate fuori dall'app quando un cittadino cerca nel paese
 * (mappa libera OpenStreetMap o Gemini con la ricerca web). Non sono pubbliche: si arricchiscono a ogni ricerca
 * e con i feedback; diventano un'attività vera (tenant_id) solo quando l'azienda accetta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attivita_trovate', function (Blueprint $table) {
            $table->id();
            $table->string('chiave', 200)->unique();          // nome + comune normalizzati
            $table->string('nome', 160);
            $table->string('comune', 80);
            $table->string('categoria', 120)->nullable();
            $table->string('indirizzo', 200)->nullable();
            $table->string('telefono', 40)->nullable();
            $table->string('sito', 300)->nullable();
            $table->json('social')->nullable();               // pagine Facebook / Instagram trovate
            $table->json('fonti')->nullable();                // ['osm:node/123', 'web']
            $table->json('cose_cercate')->nullable();         // le ultime ricerche che l'hanno trovata
            $table->unsignedInteger('volte_trovata')->default(0);
            $table->unsignedInteger('feedback_si')->default(0);
            $table->unsignedInteger('feedback_no')->default(0);
            $table->string('stato', 20)->default('nascosta'); // nascosta, esiste, non_esiste, attivata
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->timestamps();
            $table->index(['comune', 'stato']);
        });

        Schema::table('richieste_ricerca', function (Blueprint $table) {
            $table->json('trovate')->nullable()->after('trovati');   // id delle attività trovate fuori dall'app
        });
    }

    public function down(): void
    {
        Schema::table('richieste_ricerca', fn (Blueprint $table) => $table->dropColumn('trovate'));
        Schema::dropIfExists('attivita_trovate');
    }
};
