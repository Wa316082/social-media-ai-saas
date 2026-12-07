<?php

use App\Http\Controllers\Api\V1\Ai\AiTextController;
use App\Http\Controllers\Api\V1\Ai\BusinessProfileController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\VerifyCustomerEmailController;
use App\Http\Controllers\Api\V1\Auth\ResendVerificationController;
use App\Http\Controllers\Api\V1\Billing\PublicPlanCatalogController;
use App\Http\Controllers\Api\V1\Billing\PublicPricingController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzCallbackController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzCheckoutController;
use App\Http\Controllers\Api\V1\Billing\SslCommerzRenewalCheckoutController;
use App\Http\Controllers\Api\V1\Billing\TestPaymentController;
use App\Http\Controllers\Api\V1\Billing\WorkspaceBillingHistoryController;
use App\Http\Controllers\Api\V1\Billing\WorkspacePaymentsController;
use App\Http\Controllers\Api\V1\Billing\WorkspaceSubscriptionController;
use App\Http\Controllers\Api\V1\Billing\WorkspaceTrialController;
use App\Http\Controllers\Api\V1\Content\CampaignController;
use App\Http\Controllers\Api\V1\Content\MediaController;
use App\Http\Controllers\Api\V1\Content\PostController;
use App\Http\Controllers\Api\V1\Social\SocialAccountController;
use App\Http\Controllers\Api\V1\Social\SocialCallbackController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceTeamController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PublicContactController;


Route::prefix('v1')->group(function () {

    Route::get('/health', HealthController::class);
    Route::get('/public/plans', PublicPricingController::class)->middleware('throttle:api-read');
    Route::post('/contact', PublicContactController::class)->middleware('throttle:5,1');
    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/register', RegisterController::class);
        Route::post('/auth/login', LoginController::class);
        Route::post('/auth/email/resend', ResendVerificationController::class);
    });

    // Public signed route used by Laravel's MustVerifyEmail notification.
    // A valid signature + email hash is required; never trust the user id alone.
    Route::get('/auth/email/verify/{id}/{hash}', VerifyCustomerEmailController::class)
        ->middleware(['signed', 'throttle:auth'])
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', LogoutController::class)->middleware('throttle:api-write');
        Route::get('/user', function (Request $request) {
            return $request->user();
        })->middleware('throttle:api-read');
        Route::get('/workspaces', [WorkspaceController::class, 'index'])->middleware('throttle:api-read');
        Route::post('/workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:api-write');
        Route::get('/workspaces/{workspace}', [WorkspaceController::class, 'show'])->middleware('throttle:api-read');
        Route::get('/billing/plans', PublicPlanCatalogController::class)->middleware('throttle:api-read');

        Route::get('/team/invitations', [WorkspaceTeamController::class, 'pending'])->middleware('throttle:api-read');

        Route::prefix('/workspaces/{workspacePublicId}/team')->group(function () {
            Route::get('/', [WorkspaceTeamController::class, 'index'])->middleware('throttle:api-read');
            Route::post('/invitations', [WorkspaceTeamController::class, 'invite'])->middleware('throttle:api-write');
            Route::post('/accept', [WorkspaceTeamController::class, 'accept'])->middleware('throttle:api-write');
            Route::patch('/{memberId}', [WorkspaceTeamController::class, 'update'])->middleware('throttle:api-write');
            Route::delete('/{memberId}', [WorkspaceTeamController::class, 'remove'])->middleware('throttle:api-write');
        });

        Route::prefix('/workspaces/{workspacePublicId}/billing')->group(function () {
            Route::middleware('throttle:api-write')->group(function () {
                Route::post('/sslcommerz/checkout', SslCommerzCheckoutController::class);
                Route::post('/renewals/checkout', SslCommerzRenewalCheckoutController::class);
                // Dev-only test payment (Module 8): 404s when test mode is off.
                Route::post('/test-pay', TestPaymentController::class);
                Route::post('/trial', [WorkspaceTrialController::class, 'store']);
            });
            Route::middleware('throttle:api-read')->group(function () {
                Route::get('/subscription', [WorkspaceSubscriptionController::class, 'show']);
                Route::get('/payments', [WorkspacePaymentsController::class, 'index']);
                Route::get('/history', [WorkspaceBillingHistoryController::class, 'index']);
                Route::get('/receipts/{invoiceNumber}', [WorkspaceBillingHistoryController::class, 'receipt']);
            });
        });

        Route::prefix('/workspaces/{workspacePublicId}/social-accounts')->group(function () {
            Route::middleware('throttle:api-write')->group(function () {
                Route::post('/{provider}/connect', [SocialAccountController::class, 'connect']);
                Route::post('/{provider}/finalize', [SocialAccountController::class, 'finalize']);
                Route::post('/{accountId}/disconnect', [SocialAccountController::class, 'disconnect']);
                Route::post('/{accountId}/refresh', [SocialAccountController::class, 'refresh']);
            });
            Route::middleware('throttle:api-read')->group(function () {
                Route::get('/', [SocialAccountController::class, 'index']);
                Route::get('/{provider}/pages', [SocialAccountController::class, 'pages']);
                Route::get('/{accountId}/health', [SocialAccountController::class, 'health']);
            });
        });

        Route::prefix('/workspaces/{workspacePublicId}/content')->group(function () {
            Route::middleware('throttle:api-write')->group(function () {
                Route::post('/posts', [PostController::class, 'store']);
                Route::post('/posts/{postId}/publish-now', [PostController::class, 'publishNow']);
                Route::post('/posts/{postId}/schedule', [PostController::class, 'schedule']);
                Route::post('/posts/{postId}/cancel', [PostController::class, 'cancel']);
                Route::delete('/posts/{postId}', [PostController::class, 'destroy']);
                Route::post('/posts/{postId}/retry', [PostController::class, 'retry']);
                Route::post('/media', [MediaController::class, 'store']);
            });
            Route::middleware('throttle:api-read')->group(function () {
                Route::get('/posts', [PostController::class, 'index']);
                Route::get('/posts/{postId}', [PostController::class, 'show']);
            });
        });


        Route::prefix('/workspaces/{workspacePublicId}/campaigns')->group(function () {
            Route::middleware('throttle:api-read')->group(function () {
                Route::get('/', [CampaignController::class, 'index']);
                Route::get('/{campaignId}', [CampaignController::class, 'show']);
            });
            Route::middleware('throttle:api-write')->group(function () {
                Route::post('/', [CampaignController::class, 'store']);
                Route::delete('/{campaignId}', [CampaignController::class, 'destroy']);
                Route::post('/{campaignId}/generate', [CampaignController::class, 'generate']);
                Route::post('/{campaignId}/start', [CampaignController::class, 'start']);
                Route::post('/{campaignId}/stop', [CampaignController::class, 'stop']);
                Route::post('/{campaignId}/posts/{postId}/approve', [CampaignController::class, 'approvePost']);
                Route::post('/{campaignId}/posts/{postId}/reject', [CampaignController::class, 'rejectPost']);
                Route::post('/{campaignId}/posts/{postId}/regenerate', [CampaignController::class, 'regeneratePost']);
            });
        });

        Route::prefix('/workspaces/{workspacePublicId}/ai')->middleware('throttle:api-write')->group(function () {
            Route::post('/generate-text', [AiTextController::class, 'generate']);
        });
        Route::prefix('/workspaces/{workspacePublicId}')->group(function () {
            Route::get('/business-profile', [BusinessProfileController::class, 'show'])
                ->middleware('throttle:api-read');
            Route::put('/business-profile', [BusinessProfileController::class, 'update'])
                ->middleware('throttle:api-write');
        });

    });

    Route::get('/social-accounts/callback/{provider}', SocialCallbackController::class)
        ->middleware('throttle:oauth-callback');

    Route::prefix('billing/sslcommerz')->middleware('throttle:sslcommerz')->group(function () {
        Route::post('/ipn', [SslCommerzCallbackController::class, 'ipn']);
        Route::match(['get', 'post'], '/success', [SslCommerzCallbackController::class, 'success']);
        Route::match(['get', 'post'], '/fail', [SslCommerzCallbackController::class, 'fail']);
        Route::match(['get', 'post'], '/cancel', [SslCommerzCallbackController::class, 'cancel']);
    });
});
