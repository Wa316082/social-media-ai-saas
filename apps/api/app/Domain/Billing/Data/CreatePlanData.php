<?php
namespace App\Domain\Billing\Data;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class CreatePlanData
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $description,
        public int $trialDays,
        public int $sortOrder,
    ) {}

    public static function fromArray(array $input): self
    {
        $allowedFields = ['code', 'name', 'description', 'trial_days', 'sort_order',];
        $unexpected = array_diff(array_keys($input), $allowedFields);
        if ($unexpected !== []) {
            throw ValidationException::withMessages([
                'payload' => ['Unsupported fields: ' . implode(', ', $unexpected),],
            ]);
        }

        if (isset($input['code']) &&
            is_string($input['code'])) {
            $input['code'] = strtolower(
                trim($input['code'])
            );
        }

        if (isset($input['name']) &&
            is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        $validated = Validator::make($input, [
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('plans', 'code'),],
            'name' => ['required', 'string', 'max:160',],
            'description' => ['nullable', 'string', 'max:2000',],
            'trial_days' => ['sometimes', 'integer', 'between:0,365',],
            'sort_order' => ['sometimes', 'integer', 'between:0,1000000',],
        ])->validate();

        return new self(
            code: $validated['code'],
            name: $validated['name'],
            description: $validated['description'] ?? null,
            trialDays: (int) (
                $validated['trial_days'] ?? 0
            ),
            sortOrder: (int) (
                $validated['sort_order'] ?? 0
            ),
        );
    }
}
