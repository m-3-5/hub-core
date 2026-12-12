<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat in app tra chi compra e chi vende (Max, 08/12/2026): ogni «Messaggio cliente» diventa una chat.
 * Max la legge solo se qualcuno la segnala o se l'avviso automatico la trova sospetta; ogni sua lettura resta scritta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('payable_service_id')->nullable()->after('classified_ad_id')->index();
            $table->string('chat_token', 64)->nullable()->unique()->after('status');
            $table->timestamp('last_message_at')->nullable()->after('chat_token');
            $table->timestamp('suspicious_at')->nullable()->after('last_message_at');
            $table->json('suspicious_reasons')->nullable()->after('suspicious_at');
            $table->timestamp('reported_at')->nullable()->after('suspicious_reasons');
            $table->string('reported_by', 20)->nullable()->after('reported_at');
            $table->text('report_reason')->nullable()->after('reported_by');
            $table->timestamp('review_closed_at')->nullable()->after('report_reason');
        });

        Schema::create('customer_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_ticket_id')->constrained()->cascadeOnDelete();
            $table->string('sender', 20); // cliente, venditore, max
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->json('warnings')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Registro delle letture del team M 3.5 (chi, quando, perché).
        Schema::create('customer_ticket_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 40);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_ticket_accesses');
        Schema::dropIfExists('customer_ticket_messages');
        Schema::table('customer_tickets', function (Blueprint $table) {
            $table->dropUnique(['chat_token']);
            $table->dropIndex(['payable_service_id']);
            $table->dropColumn(['payable_service_id', 'chat_token', 'last_message_at', 'suspicious_at', 'suspicious_reasons', 'reported_at', 'reported_by', 'report_reason', 'review_closed_at']);
        });
    }
};
