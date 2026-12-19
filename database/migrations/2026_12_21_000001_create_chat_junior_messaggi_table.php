<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chat di Junior nell'app (Max 19/12/2026): la conversazione resta, così la chat non sparisce e mostra cosa ha fatto.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_junior_messaggi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ruolo', 12); // utente | junior | max | muse | sistema
            $table->text('testo');
            $table->json('azioni')->nullable();
            $table->unsignedBigInteger('richiesta_id')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_junior_messaggi');
    }
};
