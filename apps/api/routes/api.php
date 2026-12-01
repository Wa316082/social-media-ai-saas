<?php

use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Billing\PublicPlanCatalogController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzCallbackController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzCheckoutController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzRenewalCheckoutController;
use App\Http\Controllers\Api\V1\Billing\TestPaymentController;
use App\Http\Controllers\Api\V1\Billing\WorkspaceBillingHistoryController;
use App\Http\Controllers\Api\V1\Billing\WorkspacePaymentsController;
use App\Http\Controllers\Api\V1\Billing\WorkspaceSubscriptionController;
use App\Http\Controllers\Api\V1\Billing\WorkspaceTrialController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\HealthController;


Route::prefix('v1')->group(function () {

    Route::get('/health', HealthController::class);

    // Customer auth (4.7.5): register issues no token — sign in here after.
    Route::middleware('throttle:5,1')->group(function () {
        Route::post('/auth/register', RegisterController::class);
        Route::post('/auth/login', LoginController::class);
    });

    Route::middleware('auth:sanctum')->group(function () {
        // Logout (Module 6): revokes only the current token. Throttled so
        // a signed-in client cannot hammer token deletion.
        Route::post('/auth/logout', LogoutController::class)->middleware('throttle:10,1');
        Route::get('/user', function (Request $request) {
            return $request->user();
        });
        Route::get('/workspaces', [WorkspaceController::class, 'index']);
        // Customer workspace creation (Module 7): owner creates a
        // workspace for themselves; throttled so one account cannot
        // spam workspace creation.
        Route::post('/workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/workspaces/{workspace}', [WorkspaceController::class, 'show']);

        // Customer billing (4.7.5): plan catalog.
        Route::get('/billing/plans', PublicPlanCatalogController::class);

        // SslCommerz Checkout Route
        Route::prefix('/workspaces/{workspacePublicId}/billing')->middleware('throttle:10,1')->group(function () {
            Route::post('/sslcommerz/checkout', SslCommerzCheckoutController::class);
            Route::post('/renewals/checkout', SslCommerzRenewalCheckoutController::class);
            // Dev-only test payment (Module 8): 404s when test mode is off.
            Route::post('/test-pay', TestPaymentController::class);
            Route::get('/subscription', [WorkspaceSubscriptionController::class, 'show']);
            Route::get('/payments', [WorkspacePaymentsController::class, 'index']);
            Route::post('/trial', [WorkspaceTrialController::class, 'store']);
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
