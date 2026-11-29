<?php
namespace App\Domain\Billing\Data;

use App\Enums\PlanFeature;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class UpdatePlanEntitlementData
{
    private function __construct(
        public PlanFeature $feature,
        public bool $enabled,
        public ?int $limitValue,
    ) {}

    public static function fromArray(array $input): self
    {
        $allowed = [
            'feature_key',
            'is_enabled',
            'limit_value',
        ];

        $unexpected = array_diff(
            array_keys($input),
            $allowed
        );

        if ($unexpected !== []) {
            throw ValidationException::withMessages([
                'payload' => [
                    'Unsupported entitlement fields: ' .
                    implode(', ', $unexpected),
                ],
            ]);
        }

        $validated = Validator::make($input, [
            'feature_key' => [
                'required',
                'string',
                Rule::enum(PlanFeature::class),
            ],
            'is_enabled' => [
                'required',
                'boolean',
            ],
            'limit_value' => [
                'present',
                'nullable',
                'integer',
                'min:1',
            ],
        ])->validate();

        $feature = PlanFeature::from(
            $validated['feature_key']
        );

        $enabled = (bool) $validated['is_enabled'];

        $limit = $validated['limit_value'] === null
            ? null
            : (int) $validated['limit_value'];

        if (!$enabled && $limit !== null) {
            throw ValidationException::withMessages([
                'limit_value' => [
                    'Disabled features cannot have a limit.',
                ],
            ]);
        }

        if ($feature->isBoolean() && $limit !== null) {
            throw ValidationException::withMessages([
                'limit_value' => [
                    'Boolean features cannot have numeric limits.',
                ],
            ]);
        }

        $maximum = $feature->maximum();

        if (
            $limit !== null &&
            $maximum !== null &&
            $limit > $maximum
        ) {
            throw ValidationException::withMessages([
                'limit_value' => [
                    "The maximum allowed value is {$maximum}.",
                ],
            ]);
        }

        return new self(
            feature: $feature,
            enabled: $enabled,
            limitValue: $limit,
        );
    }
}
