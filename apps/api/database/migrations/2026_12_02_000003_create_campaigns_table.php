<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 11 Phase 1: campaigns — a subject + a fixed number of posts
 * to generate (1–50, no unlimited in Phase 1), the accounts to publish
 * them to, and a manual-approval workflow (draft → generating →
 * awaiting_approval → ready). Automatic scheduling / auto-publish
 * arrives in Phase 2; Phase 1 only generates drafts for approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->text('subject');
            $table->unsignedInteger('total_posts')->default(10);
            $table->json('social_account_ids');
            // draft|generating|awaiting_approval|ready
            $table->string('status', 24)->default('draft');
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
