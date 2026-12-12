<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lingua scelta da chi usa l'app (it, en, fr...): pagine, email e avvisi nella sua lingua.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'lingua')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('lingua', 5)->nullable()->after('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'lingua')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('lingua');
            });
        }
    }
};
