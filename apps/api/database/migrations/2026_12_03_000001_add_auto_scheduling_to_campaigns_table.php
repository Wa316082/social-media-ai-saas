<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: automated campaign scheduling.
 *
 * - total_posts becomes NULLABLE: a number (1–50) still means the
 *   campaign auto-completes after that many published posts; null
 *   means unlimited until the Stop button is pressed (Model 1).
 *   (Phase 1 required it — that validation moves with this change.)
 * - interval_hours: the hours between auto posts, user-picked 1–24,
 *   default 2. Never a fixed interval.
 * - next_run_at: when the next auto post is due (UTC). Null while the
 *   campaign is not running. The due check claims a campaign by
 *   advancing this inside a transaction, so a second worker can never
 *   generate the same slot twice.
 *
 * The total_posts change uses a raw ALTER: doctrine/dbal is not
 * installed, and this app is MySQL-only (see docs).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE campaigns MODIFY total_posts INT UNSIGNED NULL');

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->unsignedTinyInteger('interval_hours')->default(2)->after('total_posts');
            $table->timestamp('next_run_at')->nullable()->after('interval_hours');
            $table->index(['status', 'next_run_at']);
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropIndex(['status', 'next_run_at']);
            $table->dropColumn(['interval_hours', 'next_run_at']);
        });

        DB::statement('ALTER TABLE campaigns MODIFY total_posts INT UNSIGNED NOT NULL DEFAULT 10');
    }
};
