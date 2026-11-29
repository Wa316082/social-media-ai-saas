<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Subscription plans
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 80)->unique();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->string('status', 24)->default('draft');
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['status', 'is_public', 'sort_order',]);
        });

        // Pricing versions for plans
        Schema::create('plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('code', 120)->unique();
            $table->char('currency', 3);
            $table->string('billing_interval', 20);
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 24)->default('draft');
            $table->timestamps();
            $table->index(['plan_id', 'status', 'currency']);
        });

        // Feature access and usage limits
        Schema::create('plan_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('feature_key', 120);
            $table->boolean('is_enabled')->default(true);
            $table->unsignedBigInteger('limit_value')->nullable();
            $table->timestamps();
            $table->unique(['plan_id', 'feature_key',]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_entitlements');
        Schema::dropIfExists('plan_prices');
        Schema::dropIfExists('plans');
    }
};
