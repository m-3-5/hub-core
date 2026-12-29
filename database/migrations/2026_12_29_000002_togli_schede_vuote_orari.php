<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// 29/12/2026: «schede:importa senise-orari» ha creato 6 schede vuote (solo nome e orari) per attività che online hanno un
// altro nome. Si tolgono solo se sono ancora vuote e nessuno le ha prese; poi «senise-orari» col telefono le riconosce.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('attivita_trovate')
            ->whereRaw('LOWER(comune) = ?', ['senise'])
            ->whereNull('tenant_id')->whereNull('categoria')->whereNull('telefono')->whereNull('indirizzo')->whereNull('sito')
            ->where('volte_trovata', 0)->where('created_at', '>=', '2026-12-29 00:00:00')
            ->delete();
    }

    public function down(): void {}
};
