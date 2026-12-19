<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sul server (MariaDB) la prima colonna TIMESTAMP obbligatoria di una tabella prende da sola
 * «ON UPDATE CURRENT_TIMESTAMP»: a ogni modifica della riga la data diventa «adesso».
 * Così la scadenza della chiave diventava l'ora dell'ultimo uso (chiave «scaduta» subito)
 * e la data del consenso cambiava alla revoca. DATETIME non ha questo comportamento.
 * I valori già salvati restano come sono.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operatore_token', function (Blueprint $table) {
            $table->dateTime('scade_il')->change();
        });

        Schema::table('operatore_consensi', function (Blueprint $table) {
            $table->dateTime('accettato_il')->change();
        });
    }

    public function down(): void
    {
        // Non si torna a TIMESTAMP: rifarebbe il difetto.
    }
};
