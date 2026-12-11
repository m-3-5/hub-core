<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Novità, eventi, blog e lavori arrivati da Facebook per i clienti con un sito esterno (senza sito IA nell'hub),
 * es. D-Technology. Il sito li legge da /api/v1/{tenant}/news e /api/v1/{tenant}/works (Max, 11/12/2026).
 * I clienti con il sito IA continuano a usare answers.news e answers.media del sito.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_feed_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // news, event, blog, work
            $table->string('source', 20)->default('facebook');
            $table->string('source_id', 100);
            $table->string('title', 200)->nullable();
            $table->text('text')->nullable();
            $table->string('image_path', 300)->nullable();
            $table->string('url', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('event_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'source', 'source_id']);
            $table->index(['tenant_id', 'kind', 'posted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_feed_items');
    }
};
