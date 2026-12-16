<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fase 7 (Max 16/12/2026): «Hai ancora questi?» (ultima conferma del negozio) e da dove viene la foto (es. Open Food Facts). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prodotti_ricerca', function (Blueprint $table) {
            $table->timestamp('confermato_il')->nullable()->after('in_vetrina');
            $table->string('foto_fonte', 60)->nullable()->after('foto');
            $table->index(['tenant_id', 'confermato_il']);
        });
        DB::table('prodotti_ricerca')->update(['confermato_il' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('prodotti_ricerca', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'confermato_il']);
            $table->dropColumn(['confermato_il', 'foto_fonte']);
        });
    }
};
