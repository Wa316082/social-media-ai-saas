<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 10: every AI text generation is recorded — completed AND
 * failed — so the monthly ai_text_credits count is a real row count
 * (see MonthlyUsageGuard). The stub driver records is_test=true.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_generations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('model', 128)->nullable();
            $table->text('prompt');
            $table->text('result_text')->nullable();
            // completed|failed
            $table->string('status', 24)->default('completed');
            $table->unsignedInteger('tokens')->nullable();
            $table->boolean('is_test')->default(false);
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generations');
    }
};
