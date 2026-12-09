<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Storico completo da Stripe: pagamenti importati, clienti, bonifici in banca; note e «risolto» dei titolari. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payable_orders', function (Blueprint $table) {
            $table->string('source', 20)->default('hub')->after('channel');
            $table->unsignedInteger('refunded_cents')->default(0)->after('stripe_refund_id');
            $table->string('stripe_customer_id', 80)->nullable()->after('stripe_charge_id');
            $table->timestamp('resolved_at')->nullable()->after('problem_notified_at');
            $table->text('staff_note')->nullable()->after('resolved_at');
            $table->index(['tenant_id', 'stripe_payment_intent_id']);
            $table->index(['tenant_id', 'stripe_session_id']);
        });

        Schema::create('stripe_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('stripe_customer_id', 80);
            $table->string('email')->nullable();
            $table->string('name')->nullable();
            $table->string('phone', 60)->nullable();
            $table->timestamp('stripe_created_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'stripe_customer_id']);
        });

        Schema::create('stripe_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('stripe_payout_id', 80);
            $table->integer('amount_cents');
            $table->string('currency', 3)->default('eur');
            $table->string('status', 20);
            $table->date('arrival_date')->nullable();
            $table->string('description')->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->timestamp('stripe_created_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'stripe_payout_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_payouts');
        Schema::dropIfExists('stripe_customers');

        Schema::table('payable_orders', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'stripe_payment_intent_id']);
            $table->dropIndex(['tenant_id', 'stripe_session_id']);
            $table->dropColumn(['source', 'refunded_cents', 'stripe_customer_id', 'resolved_at', 'staff_note']);
        });
    }
};
