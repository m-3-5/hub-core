<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Annunci condivisi con piramide35.com: durano 3 mesi e 7 giorni prima parte un avviso con «Rinnova».
 * expiry_warned_at = quando è partito l'avviso (si azzera a ogni rinnovo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classified_ads', function (Blueprint $table) {
            $table->timestamp('expiry_warned_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('classified_ads', function (Blueprint $table) {
            $table->dropColumn('expiry_warned_at');
        });
    }
};
