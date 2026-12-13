<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase B: il magazzino leggero del profilo nascosto. Le cose che i clienti dicono di aver trovato lì: «da confermare» finché Max non conferma. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attivita_trovate', function (Blueprint $t) {
            $t->json('prodotti')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attivita_trovate', function (Blueprint $t) {
            $t->dropColumn('prodotti');
        });
    }
};
