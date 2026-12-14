<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 6 (dashboard): quali aziende iscritte sono uscite in ogni ricerca, per «ti hanno trovato X volte».
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('richieste_ricerca', function (Blueprint $table) {
            $table->json('aziende')->nullable()->after('trovate');
        });
    }

    public function down(): void
    {
        Schema::table('richieste_ricerca', function (Blueprint $table) {
            $table->dropColumn('aziende');
        });
    }
};
