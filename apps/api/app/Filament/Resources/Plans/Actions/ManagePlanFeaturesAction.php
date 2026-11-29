<?php

namespace App\Filament\Resources\Plans\Actions;

use App\Domain\Billing\Services\PlanEntitlementService;
use App\Enums\PlanStatus;
use App\Enums\PlatformPermission;
use App\Filament\Resources\Plans\Support\PlanFeatureForm;
use App\Models\Plan;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;

final class ManagePlanFeaturesAction
{
    public static function make(Plan $plan): Action
    {
        return Action::make('manageFeatures')
            ->label('Manage Feature Limits')
            ->icon('heroicon-o-adjustments-horizontal')
            ->color('primary')
            ->visible(
                fn(): bool => Gate::allows(
                        PlatformPermission::ManagePlans->ability()
                    )
                    && $plan->fresh()?->status === PlanStatus::Draft
            )
            ->modalHeading('Manage Plan Features')
            ->modalDescription(
                'Configure workspace limits and monthly AI allowances.'
            )
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('Save Feature Limits')
            ->fillForm(
                fn(): array => PlanFeatureForm::fill($plan)
            )
            ->schema(PlanFeatureForm::schema())
            ->action(function (array $data) use ($plan): void {
                Gate::authorize(
                    PlatformPermission::ManagePlans->ability()
                );

                app(PlanEntitlementService::class)
                    ->updateDraft(
                        $plan,
                        PlanFeatureForm::changes($data)
                    );

                $plan->refresh();
                $plan->unsetRelation('entitlements');

                Notification::make()
                    ->title('Plan features updated')
                    ->body(
                        'The feature limits were saved successfully.'
                    )
                    ->success()
                    ->send();
            });
    }
}
