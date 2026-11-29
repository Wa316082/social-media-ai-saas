<?php

use App\Http\Controllers\Api\V1\Billing\SslCommerzCallbackController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzCheckoutController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzRenewalCheckoutController;
use App\Http\Controllers\Api\V1\Billing\WorkspaceBillingHistoryController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\HealthController;


Route::prefix('v1')->group(function () {

    Route::get('/health', HealthController::class);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/user', function (Request $request) {
            return $request->user();
        });
        Route::get('/workspaces', [WorkspaceController::class, 'index']);
        Route::get('/workspaces/{workspace}', [WorkspaceController::class, 'show']);

        // SslCommerz Checkout Route
        Route::prefix('/workspaces/{workspacePublicId}/billing')->middleware('throttle:10,1')->group(function () {
            Route::post('/sslcommerz/checkout', SslCommerzCheckoutController::class);
            Route::post('/renewals/checkout', SslCommerzRenewalCheckoutController::class);
            Route::get('/history', [WorkspaceBillingHistoryController::class, 'index']);
            Route::get('/receipts/{invoiceNumber}', [WorkspaceBillingHistoryController::class, 'receipt']);
        });

    });

    // SslCommerz Callback Routes
    Route::prefix('billing/sslcommerz')->middleware('throttle:120,1')->group(function () {
        Route::post('/ipn', [SslCommerzCallbackController::class, 'ipn']);
        Route::match(['get', 'post'], '/success', [SslCommerzCallbackController::class, 'success']);
        Route::match(['get', 'post'], '/fail', [SslCommerzCallbackController::class, 'fail']);
        Route::match(['get', 'post'], '/cancel', [SslCommerzCallbackController::class, 'cancel']);
    });
});
