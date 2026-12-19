<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// «Crea con Max Junior» (Max 19/12/2026): il titolare chiede, Max Junior legge la richiesta dall'API e prepara la bozza.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('richieste_max_junior', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 20);
            $table->text('testo');
            $table->string('stato', 20)->default('nuova');
            $table->unsignedBigInteger('approvazione_id')->nullable();
            $table->text('nota')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'stato']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('richieste_max_junior');
    }
};
