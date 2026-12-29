<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Il conteggio delle campagne (Max 29/12/2026): quante visite arrivano da ogni link (?ref=google-senise), per giorno.
// Solo numeri, nessun dato di chi visita. E la campagna da cui arriva chi chiede «Sei il titolare?».
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visite_campagne', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 40);
            $table->date('giorno');
            $table->unsignedInteger('visite')->default(0);
            $table->timestamps();
            $table->unique(['ref', 'giorno']);
        });
        Schema::table('richieste_titolare', function (Blueprint $table) {
            $table->string('campagna', 40)->nullable()->after('vuole');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visite_campagne');
        Schema::table('richieste_titolare', function (Blueprint $table) {
            $table->dropColumn('campagna');
        });
    }
};
