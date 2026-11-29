<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('billing_sslcommerz_fulfillments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->unique();
            $table->foreign('payment_id', 'sslc_ful_payment_fk')
                ->references('id')->on('billing_sslcommerz_payments')->restrictOnDelete();

            $table->foreignId('workspace_id');
            $table->foreign('workspace_id', 'sslc_ful_workspace_fk')
                ->references('id')->on('workspaces')->restrictOnDelete();

            $table->foreignId('workspace_subscription_id')->nullable();
            $table->foreign('workspace_subscription_id', 'sslc_ful_subscription_fk')
                ->references('id')->on('workspace_subscriptions')->restrictOnDelete();

            $table->string('status', 20); // applied or held
            $table->string('reason', 80)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at'], 'sslc_ful_status_date_idx');
            $table->index(['workspace_id', 'created_at'], 'sslc_ful_workspace_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_sslcommerz_fulfillments');
    }
};
