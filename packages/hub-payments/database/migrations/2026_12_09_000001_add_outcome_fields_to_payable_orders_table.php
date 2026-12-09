<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payable_orders', function (Blueprint $table) {
            // Cassa di Stripe da riaprire finché non scade, e ricevuta vera di Stripe una volta pagato.
            $table->text('checkout_url')->nullable()->after('stripe_session_id');
            $table->string('receipt_url', 500)->nullable()->after('checkout_url');
            // Tentativi non riusciti (Klarna, Scalapay, carta rifiutata...) e cassa scaduta senza pagamento.
            $table->string('payment_method_type', 40)->nullable()->after('receipt_url');
            $table->string('failure_reason', 500)->nullable()->after('payment_method_type');
            $table->unsignedSmallInteger('failed_attempts')->default(0)->after('failure_reason');
            $table->timestamp('failed_at')->nullable()->after('failed_attempts');
            $table->timestamp('expired_at')->nullable()->after('failed_at');
            $table->timestamp('problem_notified_at')->nullable()->after('expired_at');
            $table->index(['tenant_id', 'customer_email']);
        });
    }

    public function down(): void
    {
        Schema::table('payable_orders', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'customer_email']);
            $table->dropColumn(['checkout_url', 'receipt_url', 'payment_method_type', 'failure_reason', 'failed_attempts', 'failed_at', 'expired_at', 'problem_notified_at']);
        });
    }
};
