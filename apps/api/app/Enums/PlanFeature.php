<?php
namespace App\Enums;

enum PlanFeature: string
{
    case SocialAccounts = 'social_accounts.max';
    case Brands = 'brands.max';
    case TeamMembers = 'team_members.max';
    case ScheduledPosts = 'scheduled_posts.monthly';
    case AITextCredits = 'ai_text_credits.monthly';
    case AIImageCredits = 'ai_image_credits.monthly';
    case StorageBytes = 'storage_bytes.max';
    case ApprovalWorkflow = 'approval_workflow.enabled';

    public function isBoolean(): bool
    {
        return $this === self::ApprovalWorkflow;
    }

    /**
     * Safety ceiling for configured numeric limits.
     * This is not the customer's plan allowance.
     */
    public function maximum(): ?int
    {
        return match ($this) {
            self::SocialAccounts => 10_000,
            self::Brands => 10_000,
            self::TeamMembers => 10_000,
            self::ScheduledPosts => 1_000_000,
            self::AITextCredits => 100_000_000,
            self::AIImageCredits => 10_000_000,
            self::StorageBytes => 10_000_000_000_000,
            self::ApprovalWorkflow => null,
        };
    }
}
