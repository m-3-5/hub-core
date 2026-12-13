<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Profili nascosti: email (per l'invito futuro, mai pubblica), tipo (negozio/servizio/…), tipo della mappa per il magazzino generico, posizione. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attivita_trovate', function (Blueprint $t) {
            $t->string('email', 190)->nullable()->after('telefono');
            $t->string('tipo', 20)->nullable()->after('categoria')->index();
            $t->string('categoria_chiave', 60)->nullable()->after('tipo');
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lon', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attivita_trovate', function (Blueprint $t) {
            $t->dropIndex(['tipo']);
            $t->dropColumn(['email', 'tipo', 'categoria_chiave', 'lat', 'lon']);
        });
    }
};
