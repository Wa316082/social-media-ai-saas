<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('section', 60)->unique();
            $table->json('payload');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('platform_setting_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_setting_id')->constrained('platform_settings')->restrictOnDelete();
            $table->string('section', 60)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('before_values');
            $table->json('after_values');
            $table->timestamp('created_at')->useCurrent();
        });

        $email = (string) (config('mail.from.address') ?: 'support@example.test');
        $defaults = [
            'general' => [
                'business_name' => (string) config('app.name', 'Social AI SaaS'),
                'legal_name' => null, 'support_email' => $email, 'support_phone' => null,
                'website_url' => null, 'business_timezone' => 'UTC', 'logo_path' => null,
            ],
            'billing' => [
                'default_currency' => 'USD', 'billing_contact_email' => $email,
                'invoice_prefix' => 'SAAS', 'invoice_due_days' => 14,
                'default_trial_days' => 0, 'payment_grace_days' => 3,
            ],
            'ai' => [
                'text_provider' => 'disabled', 'image_provider' => 'disabled',
                'preferred_text_model' => null, 'preferred_image_model' => null,
                'daily_text_budget_usd_minor' => 0, 'daily_image_budget_usd_minor' => 0,
                'generation_retry_limit' => 2,
            ],
            'social' => [
                'supported_platforms' => [], 'default_schedule_timezone' => 'UTC',
                'max_schedule_days' => 180, 'publishing_retry_limit' => 3,
                'approval_required_by_default' => false,
            ],
            'notifications' => [
                'admin_alert_email' => $email, 'failed_payment_alerts' => true,
                'failed_publish_alerts' => true, 'daily_summary_enabled' => false,
                'daily_summary_hour_utc' => 9,
            ],
            'security' => [
                'staff_invite_ttl_hours' => 48, 'security_contact_email' => $email,
                'audit_retention_days' => 365,
            ],
        ];

        foreach ($defaults as $section => $payload) {
            DB::table('platform_settings')->insert([
                'section' => $section,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_setting_audits');
        Schema::dropIfExists('platform_settings');
    }
};
