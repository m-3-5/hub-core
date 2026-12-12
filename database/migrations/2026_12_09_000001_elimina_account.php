<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // «Elimina account»: chiesta il giorno X, tutto offline subito, cancellato per sempre dopo 30 giorni (si può annullare prima).
        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('closing_requested_at')->nullable();
            $table->timestamp('delete_after')->nullable()->index();
            // Cosa era online prima della richiesta, per rimetterlo com'era se si annulla.
            $table->json('closing_snapshot')->nullable();
        });

        // Dopo l'eliminazione restano solo fatture e ricevute (obbligo di legge, 10 anni): niente foto, testi o chat.
        Schema::create('closed_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('tenant_name');
            $table->string('tenant_slug');
            $table->string('owner_email')->nullable();
            $table->string('vat', 40)->nullable();
            $table->json('fiscal_records')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('keep_until')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_accounts');

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['delete_after']);
            $table->dropColumn(['closing_requested_at', 'delete_after', 'closing_snapshot']);
        });
    }
};
