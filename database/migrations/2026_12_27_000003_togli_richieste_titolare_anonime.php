<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Max 27/12/2026: chi preme «Sei il titolare?» lascia nome, cellulare e il permesso di essere contattato.
 * Le richieste anonime salvate al tocco (senza nome e senza attività) non servono: si tolgono.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('richieste_titolare', function (Blueprint $table) {
            $table->string('nome', 120)->nullable()->after('user_id');
            $table->string('telefono', 40)->nullable()->after('nome');
            $table->timestamp('consenso_at')->nullable()->after('telefono');
        });
        DB::table('richieste_titolare')->whereNull('tenant_id')->whereNull('nome')->delete();
    }

    public function down(): void
    {
        Schema::table('richieste_titolare', function (Blueprint $table) {
            $table->dropColumn(['nome', 'telefono', 'consenso_at']);
        });
    }
};
