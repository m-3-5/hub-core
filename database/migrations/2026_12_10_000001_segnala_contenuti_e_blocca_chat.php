<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regole di Google Play sui contenuti degli utenti (Max, 09/12/2026):
 * - «🚩 Segnala» su annunci, promo e siti: la segnalazione arriva a Max;
 * - «🚫 Blocca» nella chat: chi blocca non riceve più messaggi da quella chat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_tickets', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable()->after('review_closed_at');
            $table->string('blocked_by', 20)->nullable()->after('blocked_at'); // cliente, venditore
        });

        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // annuncio, promo, sito
            $table->unsignedBigInteger('item_id')->nullable();
            $table->string('title', 200)->nullable();
            $table->string('url', 500);
            $table->string('reason', 30);
            $table->text('details')->nullable();
            $table->string('reporter_email', 190)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['closed_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
        Schema::table('customer_tickets', function (Blueprint $table) {
            $table->dropColumn(['blocked_at', 'blocked_by']);
        });
    }
};
