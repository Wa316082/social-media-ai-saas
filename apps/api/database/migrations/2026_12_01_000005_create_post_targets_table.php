<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 10: one row per (post, social account) publish target.
 *
 * The unique (post_id, social_account_id) pair plus the job's
 * claim-before-publish (lockForUpdate, queued→publishing) is what
 * stops the same target being published twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('social_account_id')->constrained('social_accounts')->cascadeOnDelete();
            // pending|queued|publishing|published|failed
            $table->string('status', 24)->default('pending');
            $table->string('provider_post_id', 191)->nullable();
            $table->string('provider_post_url', 1024)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'social_account_id']);
            $table->index(['post_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_targets');
    }
};
