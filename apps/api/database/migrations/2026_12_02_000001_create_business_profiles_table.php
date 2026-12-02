<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 11 slice 1: one business profile per workspace — the brand
 * voice AI generation writes in. The user fills it once (name, what
 * the business does, tone, audience) and AiGenerationService prepends
 * it to every text-generation prompt, so they never re-explain the
 * business in the prompt. No sensitive data lives here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained('workspaces')->cascadeOnDelete();
            $table->string('business_name')->nullable();
            $table->text('description')->nullable();
            $table->string('tone', 100)->nullable();
            $table->text('target_audience')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_profiles');
    }
};
