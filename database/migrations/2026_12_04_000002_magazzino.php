<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Magazzino 35: i prodotti caricati per la ricerca diventano un piccolo magazzino da telefono
 * (foto, scorta minima, «trovabile», «in vetrina»), con lo storico dei movimenti e il conto delle ricerche che li hanno trovati.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prodotti_ricerca', function (Blueprint $table) {
            $table->text('descrizione')->nullable()->after('categoria');
            $table->string('foto', 255)->nullable()->after('descrizione');
            $table->integer('scorta_minima')->nullable()->after('quantita');
            $table->boolean('trovabile')->default(true)->after('scorta_minima');
            $table->boolean('in_vetrina')->default(false)->after('trovabile');
            $table->index(['tenant_id', 'codice']);
        });

        Schema::create('movimenti_magazzino', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prodotto_id')->constrained('prodotti_ricerca')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->integer('variazione');
            $table->integer('quantita_dopo');
            $table->string('nota', 120)->nullable();
            $table->string('chi', 80)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['prodotto_id', 'created_at']);
        });

        Schema::create('prodotti_cercati', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prodotto_id')->nullable()->constrained('prodotti_ricerca')->nullOnDelete();
            $table->string('testo', 200);
            $table->string('comune', 80)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prodotti_cercati');
        Schema::dropIfExists('movimenti_magazzino');
        Schema::table('prodotti_ricerca', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'codice']);
            $table->dropColumn(['descrizione', 'foto', 'scorta_minima', 'trovabile', 'in_vetrina']);
        });
    }
};
