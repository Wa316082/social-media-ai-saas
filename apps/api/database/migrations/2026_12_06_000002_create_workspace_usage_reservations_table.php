<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_usage_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->string('feature_key', 120);
            $table->char('period', 7); // UTC YYYY-MM
            $table->unsignedInteger('units')->default(1);
            $table->string('status', 16); // reserved / consumed / released
            $table->foreignId('ai_generation_id')->nullable()
                ->constrained('ai_generations')->nullOnDelete();
            $table->timestamps();

            $table->index(['workspace_id', 'feature_key', 'period', 'status'], 'ws_usage_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_usage_reservations');
    }
};
