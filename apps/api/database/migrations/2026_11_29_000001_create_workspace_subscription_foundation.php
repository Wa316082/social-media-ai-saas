<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->foreignId('plan_price_id')->constrained('plan_prices')->restrictOnDelete();
            $table->string('status', 24)->default('pending');
            $table->string('source', 24); // trial, provider; not client-controlled
            $table->string('provider', 32)->nullable();
            $table->string('provider_customer_id', 191)->nullable();
            $table->string('provider_subscription_id', 191)->nullable();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor'); // agreed price snapshot
            $table->string('billing_interval', 20);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_starts_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
            $table->index(['status', 'current_period_ends_at']);
            $table->unique(['provider', 'provider_subscription_id'], 'workspace_subscription_provider_unique');
        });

        Schema::create('workspace_subscription_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_subscription_id');
            $table->foreign('workspace_subscription_id', 'ws_sub_ent_subscription_fk')->references('id')->on('workspace_subscriptions')->restrictOnDelete();
            $table->string('feature_key', 120);
            $table->boolean('is_enabled')->default(false);
            $table->unsignedBigInteger('limit_value')->nullable();
            $table->timestamps();
            $table->unique(['workspace_subscription_id', 'feature_key'], 'workspace_subscription_entitlement_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_subscription_entitlements');
        Schema::dropIfExists('workspace_subscriptions');
    }
};
