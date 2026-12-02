<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ricerca nel proprio comune (piramide35.com «Il tuo paese» e inm35.it): il cittadino scrive cosa cerca,
 * la ricerca guarda prima le aziende e gli enti del comune (anche quello che vendono e fanno ma non pubblicano),
 * poi gli annunci dei privati. Se non c'è niente, la domanda va alle aziende del comune che l'hanno chiesto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('comune', 80)->nullable()->after('address');
            $table->string('settore', 80)->nullable()->after('comune');
            $table->text('cosa_facciamo')->nullable()->after('settore');      // prodotti e servizi, anche non pubblicati: solo per la ricerca
            $table->text('parole_imparate')->nullable()->after('cosa_facciamo'); // ricerche a cui l'azienda ha risposto «sì, ce l'ho»
            $table->boolean('riceve_domande')->default(false)->after('parole_imparate');
            $table->index('comune');
        });

        Schema::create('richieste_ricerca', function (Blueprint $table) {
            $table->id();
            $table->string('testo', 300);
            $table->string('comune', 80)->nullable();
            $table->string('email', 190)->nullable();     // solo se il cittadino vuole sapere la risposta
            $table->string('origine', 40)->nullable();    // piramide35 / inm35
            $table->string('lingua', 5)->default('it');
            $table->unsignedSmallInteger('trovati')->default(0);
            $table->string('stato', 12)->default('aperta'); // aperta / trovata / risposta / chiusa
            $table->timestamps();
            $table->index(['comune', 'created_at']);
        });

        Schema::create('richieste_domande', function (Blueprint $table) {
            $table->id();
            $table->foreignId('richiesta_id')->constrained('richieste_ricerca')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('risposta', 4)->nullable();   // si / no
            $table->timestamp('risposto_il')->nullable();
            $table->timestamps();
            $table->unique(['richiesta_id', 'tenant_id']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('richieste_domande');
        Schema::dropIfExists('richieste_ricerca');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['comune']);
            $table->dropColumn(['comune', 'settore', 'cosa_facciamo', 'parole_imparate', 'riceve_domande']);
        });
    }
};
