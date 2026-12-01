<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 10 (docs 6.1/6.2/7.2, slice 1): content posts.
 *
 * A post is the composer draft / scheduled item. Its per-account
 * outcomes live in post_targets; media is a JSON array of
 * {path, kind, url} entries pointing at files stored by the media
 * endpoint (public disk, social-media/{workspacePublicId}/).
 * scheduled_at is stored in UTC — see PostService::parseScheduledAt().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->text('text')->nullable();
            // draft|scheduled|queued|publishing|published|failed|partial
            $table->string('status', 24)->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('media')->nullable();
            $table->foreignId('ai_generation_id')->nullable()->constrained('ai_generations')->nullOnDelete();
            $table->string('error', 500)->nullable();
            // Set by the publish job when a post carries more than one
            // image: only the first is published to Facebook for now
            // (multi-photo is future work). Not an error — the post still
            // publishes.
            $table->string('publish_note', 500)->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status', 'scheduled_at']);
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
