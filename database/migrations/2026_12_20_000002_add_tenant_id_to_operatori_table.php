<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// «Collega il tuo assistente IA» (pezzo 5): un operatore con tenant_id è l'assistente del titolare, solo per quella attività.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operatori', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('operatori', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
        });
    }
};
