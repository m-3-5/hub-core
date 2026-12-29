<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Gli orari delle schede (elenchi di Max, 29/12/2026): «Lun-Ven 9:00-13:00, 15:30-19:00; Sab 9:00-13:00», letti da Orari::leggi.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attivita_trovate', function (Blueprint $table) {
            $table->string('orari', 255)->nullable()->after('telefono');
        });
    }

    public function down(): void
    {
        Schema::table('attivita_trovate', function (Blueprint $table) {
            $table->dropColumn('orari');
        });
    }
};
