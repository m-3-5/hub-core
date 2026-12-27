<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La richiesta «Sei il titolare?» si salva già al tocco, anche da chi non è ancora registrato (Max 27/12/2026, caso DRAM):
 * tenant_id resta vuoto finché non finisce la registrazione; «vuole» dice quali tasti ha premuto (sito, promo, prodotti…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('richieste_titolare', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->change();
            $table->string('vuole', 120)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('richieste_titolare', function (Blueprint $table) {
            $table->dropColumn('vuole');
        });
    }
};
