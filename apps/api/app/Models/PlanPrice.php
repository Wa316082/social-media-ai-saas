<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\PlanPriceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PlanPrice extends Model
{
    protected $fillable = [
        'code',
        'currency',
        'billing_interval',
        'amount_minor',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'billing_interval' => BillingInterval::class,
            'amount_minor' => 'integer',
            'status' => PlanPriceStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $price): void {
            $originalStatus = $price->getRawOriginal('status');

            if ($originalStatus === PlanPriceStatus::Archived->value) {
                throw new LogicException(
                    'Archived prices cannot be modified.'
                );
            }

            $identityFields = [
                'code',
                'currency',
                'billing_interval',
                'amount_minor',
                'plan_id',
            ];

            // Once active, a price's identity and amount are frozen.
            if ($originalStatus === PlanPriceStatus::Active->value) {
                foreach ($identityFields as $field) {
                    if ($price->isDirty($field)) {
                        throw new LogicException(
                            "Published price field '{$field}' is immutable."
                        );
                    }
                }

                if (
                    $price->isDirty('status') &&
                    $price->status !== PlanPriceStatus::Archived
                ) {
                    throw new LogicException(
                        'Active prices can only be archived.'
                    );
                }
            }

            // Draft activation cannot also change price details.
            if (
                $originalStatus === PlanPriceStatus::Draft->value &&
                $price->isDirty('status') &&
                $price->status === PlanPriceStatus::Active
            ) {
                foreach ($identityFields as $field) {
                    if ($price->isDirty($field)) {
                        throw new LogicException(
                            'Price details cannot change during activation.'
                        );
                    }
                }
            }
        });

        static::deleting(function (self $price): void {
            if (
                $price->getRawOriginal('status') !==
                PlanPriceStatus::Draft->value
            ) {
                throw new LogicException(
                    'Published price records cannot be deleted.'
                );
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
