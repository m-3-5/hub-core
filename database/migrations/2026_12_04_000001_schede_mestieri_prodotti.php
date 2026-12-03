<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schede a spunta per la ricerca nel comune: mestiere, servizi spuntati, «Altro», comuni dove lavora;
 * mestieri nuovi proposti dall'IA (da approvare da Max); prodotti caricati da Excel/CSV (nascosti: servono solo alla ricerca).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('mestiere', 60)->nullable()->after('settore');
            $table->json('servizi')->nullable()->after('mestiere');
            $table->string('servizi_altro', 500)->nullable()->after('servizi');
            $table->text('comuni_serviti')->nullable()->after('servizi_altro'); // «|senise|chiaromonte|», minuscolo, per cercare in fretta
        });

        Schema::create('mestieri_proposti', function (Blueprint $table) {
            $table->id();
            $table->string('chiave', 60)->unique();
            $table->string('nome', 80);
            $table->json('servizi');                       // {chiave: [nome, parole]}
            $table->string('stato', 14)->default('da_approvare'); // da_approvare / approvato / scartato
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('prodotti_ricerca', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('nome', 255);
            $table->string('codice', 80)->nullable();
            $table->unsignedInteger('prezzo_centesimi')->nullable();
            $table->integer('quantita')->nullable();
            $table->string('categoria', 120)->nullable();
            $table->string('testo', 600);                  // nome + categoria + codice + descrizione, minuscolo senza accenti
            $table->timestamps();
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prodotti_ricerca');
        Schema::dropIfExists('mestieri_proposti');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['mestiere', 'servizi', 'servizi_altro', 'comuni_serviti']);
        });
    }
};
