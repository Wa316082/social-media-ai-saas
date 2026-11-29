<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\SslCommerz\Services\SslCommerzRenewalCheckoutService;
use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SslCommerzRenewalCheckoutController extends Controller
{
    public function __invoke(Request $request, string $workspacePublicId, SslCommerzRenewalCheckoutService $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:50'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:50'],
            'postcode' => ['required', 'string', 'max:30'],
            'country' => ['required', 'string', 'max:50'],
        ]);
        $workspace = Workspace::query()->where('public_id', $workspacePublicId)->firstOrFail();
        abort_unless((int) $workspace->owner_id === (int) $request->user()->getKey(), 403);

        $payment = $service->begin($workspace, $request->user(), $data);
        return response()->json([
            'transaction_id' => $payment->tran_id,
            'checkout_url' => $payment->gateway_url,
            'status' => $payment->status,
        ], 201);
    }
}
