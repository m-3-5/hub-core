<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consenso del titolare all'assistente IA Max Junior (Max 19/12/2026): con la spunta, prima di usarlo.
 * Senza un consenso valido l'API operatore non vede l'attività. Tabella nuova: non tocca le altre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operatore_consensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nome_titolare', 120);
            $table->string('versione', 20);
            $table->string('lingua', 5);
            $table->text('testo');                     // il testo esatto che il titolare ha visto e accettato
            $table->string('ip', 45)->nullable();
            $table->boolean('prova')->default(false);  // attività di prova: consenso creato dal comando, non da una persona
            $table->timestamp('accettato_il');
            $table->timestamp('revocato_il')->nullable();
            $table->foreignId('revocato_da')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'revocato_il']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operatore_consensi');
    }
};
