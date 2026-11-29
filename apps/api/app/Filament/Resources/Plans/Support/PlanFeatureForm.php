<?php
namespace App\Filament\Resources\Plans\Support;

use App\Enums\PlanFeature;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

final class PlanFeatureForm
{
    public static function schema(): array
    {
        return [
            Section::make('Accounts & Team')
                ->description('Workspace and collaboration limits.')
                ->schema(self::fields([
                    PlanFeature::SocialAccounts,
                    PlanFeature::Brands,
                    PlanFeature::TeamMembers,
                ])),

            Section::make('Publishing & AI')
                ->description(
                    'Monthly publishing and AI generation allowances.'
                )
                ->schema(self::fields([
                    PlanFeature::ScheduledPosts,
                    PlanFeature::AITextCredits,
                    PlanFeature::AIImageCredits,
                ])),

            Section::make('Storage & Advanced')
                ->description(
                    'File storage and premium collaboration features.'
                )
                ->schema(self::fields([
                    PlanFeature::StorageBytes,
                    PlanFeature::ApprovalWorkflow,
                ])),
        ];
    }

    private static function fields(array $features): array
    {
        $rows = [];

        foreach ($features as $feature) {
            $key = self::key($feature);

            $components = [
                Toggle::make("{$key}_enabled")
                    ->label(self::label($feature))
                    ->helperText(self::help($feature))
                    ->live(),
            ];

            if (!$feature->isBoolean()) {
                $components[] = TextInput::make("{$key}_limit")
                    ->label('Allowed Limit')
                    ->numeric()
                    ->step(1)
                    ->minValue(1)
                    ->maxValue($feature->maximum())
                    ->placeholder('Unlimited')
                    ->helperText(
                        'Leave empty for unlimited access.'
                    )
                    ->visible(
                        fn(Get $get): bool => (bool)$get("{$key}_enabled")
                    );
            }

            $rows[] = Grid::make(2)
                ->schema($components);
        }

        return $rows;
    }

    public static function fill(Plan $plan): array
    {
        $existing = $plan->entitlements()
            ->get()
            ->keyBy(
                fn(PlanEntitlement $item): string => $item->feature_key->value
            );

        $data = [];

        foreach (PlanFeature::cases() as $feature) {
            $key = self::key($feature);
            $item = $existing->get($feature->value);

            $data["{$key}_enabled"] =
                (bool)($item?->is_enabled ?? false);

            if (!$feature->isBoolean()) {
                $data["{$key}_limit"] =
                    $item?->limit_value;
            }
        }

        return $data;
    }

    public static function changes(array $data): array
    {
        $changes = [];

        foreach (PlanFeature::cases() as $feature) {
            $key = self::key($feature);
            $enabledKey = "{$key}_enabled";

            if (!array_key_exists($enabledKey, $data)) {
                continue;
            }

            $enabled = $data[$enabledKey];

            $isEnabled = in_array(
                $enabled,
                [true, 1, '1'],
                true
            );

            $limit = null;

            if ($isEnabled && !$feature->isBoolean()) {
                $limit = $data["{$key}_limit"] ?? null;

                if ($limit === '') {
                    $limit = null;
                }
            }

            $changes[] = [
                'feature_key' => $feature->value,
                'is_enabled' => $enabled,
                'limit_value' => $limit,
            ];
        }

        return $changes;
    }


    public static function key(PlanFeature $feature): string
    {
        if ($feature === PlanFeature::ApprovalWorkflow) {
            return 'approval_workflow';
        }

        return str_replace('.', '_', $feature->value);
    }


    public static function label(PlanFeature $feature): string
    {
        return match ($feature) {
            PlanFeature::SocialAccounts => 'Connected Social Accounts',
            PlanFeature::Brands => 'Brands / Organizations',
            PlanFeature::TeamMembers => 'Team Members',
            PlanFeature::ScheduledPosts => 'Scheduled Posts / Month',
            PlanFeature::AITextCredits => 'AI Text Credits / Month',
            PlanFeature::AIImageCredits => 'AI Image Credits / Month',
            PlanFeature::StorageBytes => 'File Storage (Bytes)',
            PlanFeature::ApprovalWorkflow => 'Approval Workflow',
        };
    }

    private static function help(PlanFeature $feature): string
    {
        return match ($feature) {
            PlanFeature::SocialAccounts => 'Maximum social media accounts per workspace.',
            PlanFeature::Brands => 'Maximum brands managed by a workspace.',
            PlanFeature::TeamMembers => 'Maximum workspace team members.',
            PlanFeature::ScheduledPosts => 'Monthly scheduled publishing allowance.',
            PlanFeature::AITextCredits => 'Monthly text generation credits.',
            PlanFeature::AIImageCredits => 'Monthly AI image generation credits.',
            PlanFeature::StorageBytes => 'Storage in bytes. 1 GB = 1,000,000,000 bytes.',
            PlanFeature::ApprovalWorkflow => 'Enable team approval workflows.',
        };
    }
}
