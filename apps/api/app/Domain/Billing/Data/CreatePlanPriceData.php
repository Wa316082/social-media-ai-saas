<?php
namespace App\Domain\Billing\Data;
use App\Enums\BillingInterval;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class CreatePlanPriceData
{
    public function __construct(
        public string $currency,
        public BillingInterval $billingInterval,
        public int $amountMinor,
    ) {}

    public static function fromArray(array $input): self
    {
        $allowed = ['currency', 'billing_interval', 'amount_minor',];
        $unexpected = array_diff(array_keys($input), $allowed);
        if ($unexpected !== []) {
            throw ValidationException::withMessages([
                'payload' => [
                    'Unsupported fields: ' .
                    implode(', ', $unexpected),
                ],
            ]);
        }

        if (isset($input['currency']) &&
            is_string($input['currency'])) {
            $input['currency'] = strtoupper(
                trim($input['currency'])
            );
        }

        if (isset($input['billing_interval']) &&
            is_string($input['billing_interval'])) {
            $input['billing_interval'] = strtolower(
                trim($input['billing_interval'])
            );
        }

        $validated = Validator::make($input, [
            'currency' => ['required', 'string', 'size:3', Rule::in(config('saas_billing.supported_currencies')),],
            'billing_interval' => ['required', Rule::enum(BillingInterval::class),],
            'amount_minor' => ['required', 'integer', 'min:0', 'max:' . config('saas_billing.max_price_minor'),
            ],
        ])->validate();

        return new self(
            currency: $validated['currency'],
            billingInterval: BillingInterval::from(
                $validated['billing_interval']
            ),
            amountMinor: (int) $validated['amount_minor'],
        );
    }
}
