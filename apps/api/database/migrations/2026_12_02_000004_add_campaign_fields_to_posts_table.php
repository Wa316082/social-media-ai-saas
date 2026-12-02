<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 11 Phase 1: link posts to the campaign that generated them
 * and mark manual approval.
 *
 * - campaign_id: the campaign the draft belongs to (null for
 *   hand-written composer posts); nullOnDelete so deleting a campaign
 *   detaches already-published/scheduled posts instead of losing them.
 * - approved_at: the approval marker — null = still pending, set =
 *   approved and publishable via publish-now.
 *
 * ai_generation_id is NOT added here: the posts table has carried it
 * since Module 10 (2026_12_01_000004_create_posts_table).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            if (!Schema::hasColumn('posts', 'campaign_id')) {
                $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete()->after('ai_generation_id');
            }

            if (!Schema::hasColumn('posts', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('campaign_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            if (Schema::hasColumn('posts', 'approved_at')) {
                $table->dropColumn('approved_at');
            }

            if (Schema::hasColumn('posts', 'campaign_id')) {
                $table->dropForeign(['campaign_id']);
                $table->dropColumn('campaign_id');
            }
        });
    }
};
