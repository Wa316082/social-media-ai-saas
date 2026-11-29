<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('billing_renewal_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->unique();
            $table->foreign('payment_id', 'bill_renew_payment_fk')->references('id')->on('billing_sslcommerz_payments')->restrictOnDelete();
            $table->foreignId('workspace_id');
            $table->foreign('workspace_id', 'bill_renew_workspace_fk')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreignId('subscription_id');
            $table->foreign('subscription_id', 'bill_renew_sub_fk')->references('id')->on('workspace_subscriptions')->restrictOnDelete();
            $table->string('status', 20)->default('pending'); // pending, paid, held, failed
            $table->timestamp('checkout_expires_at');
            $table->timestamp('expected_period_ends_at'); // renewal anchor: stale/duplicate payments cannot extend twice
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->timestamps();
            $table->index(['subscription_id', 'status'], 'bill_renew_sub_status_ix');
        });

        // Payment receipt, NOT a tax invoice; no tax claims are calculated here.
        Schema::create('billing_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number', 48)->unique();
            $table->foreignId('payment_id')->unique();
            $table->foreign('payment_id', 'bill_inv_payment_fk')->references('id')->on('billing_sslcommerz_payments')->restrictOnDelete();
            $table->foreignId('workspace_id');
            $table->foreign('workspace_id', 'bill_inv_workspace_fk')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreignId('subscription_id');
            $table->foreign('subscription_id', 'bill_inv_sub_fk')->references('id')->on('workspace_subscriptions')->restrictOnDelete();
            $table->string('document_type', 30)->default('payment_receipt');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('merchant_name', 191);
            $table->string('workspace_name', 191);
            $table->string('plan_name', 191);
            $table->string('buyer_email', 191);
            $table->timestamp('period_starts_at');
            $table->timestamp('period_ends_at');
            $table->timestamp('paid_at');
            $table->timestamps();
            $table->index(['workspace_id', 'paid_at'], 'bill_inv_ws_date_ix');
        });

        Schema::create('billing_renewal_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id');
            $table->foreign('subscription_id', 'bill_rem_sub_fk')->references('id')->on('workspace_subscriptions')->restrictOnDelete();
            $table->timestamp('period_ends_at');
            $table->unsignedSmallInteger('days_before');
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['subscription_id', 'period_ends_at', 'days_before'], 'bill_rem_one_per_period_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_renewal_reminders');
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('billing_renewal_orders');
    }
};
