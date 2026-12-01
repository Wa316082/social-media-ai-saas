<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\SslCommerz\Services\SslCommerzCheckoutService;
use App\Http\Controllers\Controller;
use App\Models\PlanPrice;
use App\Models\Workspace;
use App\Support\TestPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class SslCommerzCheckoutController extends Controller
{
    public function __invoke(
        Request $request,
        string $workspacePublicId,
        SslCommerzCheckoutService $service
    ): JsonResponse {
        $data = $request->validate([
            'plan_price_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:50'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:50'],
            'postcode' => ['required', 'string', 'max:30'],
            'country' => ['required', 'string', 'max:50'],
        ]);

        $workspace = Workspace::query()->where('public_id', $workspacePublicId)->firstOrFail();

        // An unrelated customer must not discover another workspace's
        // billing eligibility. Access control is also repeated in the service.
        abort_unless((int) $workspace->owner_id === (int) $request->user()->getKey(), 403);

        $price = PlanPrice::query()->findOrFail((int) $data['plan_price_id']);
        $payment = $service->begin($workspace, $request->user(), $price, $data);

        // The web app never decides test mode itself: the server announces
        // it here. In test mode checkout_url is null and the client must
        // offer the test-pay card at test_pay_url instead of redirecting.
        $response = [
            'transaction_id' => $payment->tran_id,
            'checkout_url' => $payment->gateway_url,
            'status' => $payment->status,
            'test_mode' => TestPayments::enabled(),
        ];
        if (TestPayments::enabled()) {
            $response['test_pay_url'] = '/workspaces/' . $workspacePublicId . '/billing/test-pay';
        }

        return response()->json($response, 201);
    }
}
