<?php
namespace App\Filament\Resources\Plans\Actions;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Enums\PlanStatus;
use App\Enums\PlatformPermission;
use App\Models\Plan;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PlanLifecycleActions
{
    public static function publish(Plan $plan): Action
    {
        return Action::make('publishPlan')
            ->label('Publish Plan')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (): bool => self::canPublish($plan))
            ->requiresConfirmation()
            ->modalHeading('Publish Subscription Plan')
            ->modalDescription(
                'The plan must have an active price, enabled social accounts, and scheduled post allowances. Publishing makes it publicly available.'
            )
            ->modalSubmitActionLabel('Publish Plan')
            ->action(function () use ($plan): void {
                self::execute($plan, 'publish');
            });
    }

    public static function hide(Plan $plan): Action
    {
        return Action::make('hidePlan')
            ->label('Hide Plan')
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->visible(fn (): bool => self::canHide($plan))
            ->requiresConfirmation()
            ->modalHeading('Hide Subscription Plan')
            ->modalDescription(
                'This removes the plan from public availability. It does not cancel existing subscriptions.'
            )
            ->modalSubmitActionLabel('Hide Plan')
            ->action(function () use ($plan): void {
                self::execute($plan, 'hide');
            });
    }

    public static function archive(Plan $plan): Action
    {
        return Action::make('archivePlan')
            ->label('Archive Plan')
            ->icon('heroicon-o-archive-box')
            ->color('danger')
            ->visible(fn (): bool => self::canArchive($plan))
            ->requiresConfirmation()
            ->modalHeading('Archive Subscription Plan')
            ->modalDescription(
                'This permanently removes the plan from new sales. It cannot be republished. Existing price and entitlement records will be preserved.'
            )
            ->modalSubmitActionLabel('Archive Permanently')
            ->action(function () use ($plan): void {
                self::execute($plan, 'archive');
            });
    }

    private static function canManage(): bool
    {
        return Gate::allows(
            PlatformPermission::ManagePlans->ability()
        );
    }

    private static function canPublish(Plan $plan): bool
    {
        if (! self::canManage()) {
            return false;
        }

        $current = $plan->fresh();

        return $current !== null && (
                $current->status === PlanStatus::Draft ||
                (
                    $current->status === PlanStatus::Active &&
                    ! $current->is_public
                )
            );
    }

    private static function canHide(Plan $plan): bool
    {
        if (! self::canManage()) {
            return false;
        }

        $current = $plan->fresh();

        return $current !== null &&
            $current->status === PlanStatus::Active &&
            $current->is_public;
    }

    private static function canArchive(Plan $plan): bool
    {
        if (! self::canManage()) {
            return false;
        }

        $current = $plan->fresh();

        return $current !== null &&
            $current->status !== PlanStatus::Archived;
    }

    private static function execute(
        Plan $plan,
        string $operation
    ): void {
        // Authorize again at execution time.
        Gate::authorize(
            PlatformPermission::ManagePlans->ability()
        );

        $service = app(PlanLifecycleService::class);

        try {
            match ($operation) {
                'publish' => $service->publish($plan),
                'hide' => $service->hide($plan),
                'archive' => $service->archive($plan),
            };
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())
                ->flatten()
                ->implode(' ');

            Notification::make()
                ->title('Plan action could not be completed')
                ->body($message)
                ->danger()
                ->send();

            return;
        }

        $plan->refresh();

        $title = match ($operation) {
            'publish' => 'Subscription plan published',
            'hide' => 'Subscription plan hidden',
            'archive' => 'Subscription plan archived',
        };

        Notification::make()
            ->title($title)
            ->success()
            ->send();
    }
}
