<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('billing_sslcommerz_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('tran_id', 30)->unique();
            $table->foreignId('workspace_id');
            $table->foreign('workspace_id', 'sslc_pay_ws_fk')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreignId('plan_price_id');
            $table->foreign('plan_price_id', 'sslc_pay_price_fk')->references('id')->on('plan_prices')->restrictOnDelete();
            $table->foreignId('initiated_by');
            $table->foreign('initiated_by', 'sslc_pay_user_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('status', 24)->default('pending'); // pending, redirect_ready, session_failed, verified, risky
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('provider_session_key', 191)->nullable()->unique();
            $table->text('gateway_url')->nullable();
            $table->string('validation_id', 80)->nullable()->unique();
            $table->string('bank_transaction_id', 100)->nullable();
            $table->unsignedTinyInteger('risk_level')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status'], 'sslc_pay_ws_status_ix');
        });

        Schema::create('billing_sslcommerz_callbacks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->nullable();
            $table->foreign('payment_id', 'sslc_cb_payment_fk')
                ->references('id')->on('billing_sslcommerz_payments')->restrictOnDelete();
            $table->string('source', 16);
            $table->char('payload_sha256', 64);
            $table->string('result', 32);
            $table->timestamps();
            $table->index(['payment_id', 'created_at'], 'sslc_cb_payment_date_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_sslcommerz_callbacks');
        Schema::dropIfExists('billing_sslcommerz_payments');
    }
};
