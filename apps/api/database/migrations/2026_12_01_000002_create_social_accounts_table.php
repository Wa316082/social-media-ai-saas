<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 9 (docs Phase 7.1): one row per connected provider account.
 *
 * Tokens are stored with Laravel's `encrypted` cast (see the model), so
 * the raw columns hold ciphertext — never a plain token. No API response
 * ever serialises the token columns (see SocialAccountPresenter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            // One of facebook|instagram|linkedin|x|pinterest|tiktok|youtube|test.
            $table->string('provider', 32);
            // The provider's own id for this account (Facebook Page id,
            // Instagram business account id, X user id, YouTube channel id…).
            $table->string('provider_account_id', 191);
            $table->string('name', 191)->nullable();
            $table->string('username', 191)->nullable();
            $table->string('avatar_url', 1024)->nullable();
            $table->json('scopes')->nullable();
            // connected|expired|error|disconnected
            $table->string('status', 24)->default('connected');
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->string('token_type', 32)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_refreshed_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->boolean('is_test')->default(false);
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'provider', 'provider_account_id']);
            $table->index(['workspace_id', 'provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
