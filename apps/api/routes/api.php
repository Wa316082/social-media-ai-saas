<?php

use App\Http\Controllers\Api\V1\Ai\AiTextController;
use App\Http\Controllers\Api\V1\Ai\BusinessProfileController;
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
use App\Http\Controllers\Api\V1\Content\CampaignController;
use App\Http\Controllers\Api\V1\Content\MediaController;
use App\Http\Controllers\Api\V1\Content\PostController;
use App\Http\Controllers\Api\V1\Social\SocialAccountController;
use App\Http\Controllers\Api\V1\Social\SocialCallbackController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\HealthController;


Route::prefix('v1')->group(function () {

    Route::get('/health', HealthController::class);

    // Customer auth (4.7.5): register issues no token — sign in here after.
    // Named limiter `auth`: 5/min per IP, register + login share one
    // bucket (same brute-force protection `throttle:5,1` gave before).
    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/register', RegisterController::class);
        Route::post('/auth/login', LoginController::class);
    });

    Route::middleware('auth:sanctum')->group(function () {
        // Logout (Module 6): revokes only the current token. Write
        // limiter, so a signed-in client cannot hammer token deletion.
        Route::post('/auth/logout', LogoutController::class)->middleware('throttle:api-write');
        Route::get('/user', function (Request $request) {
            return $request->user();
        })->middleware('throttle:api-read');
        Route::get('/workspaces', [WorkspaceController::class, 'index'])->middleware('throttle:api-read');
        // Customer workspace creation (Module 7): owner creates a
        // workspace for themselves; write limiter so one account cannot
        // spam workspace creation.
        Route::post('/workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:api-write');
        Route::get('/workspaces/{workspace}', [WorkspaceController::class, 'show'])->middleware('throttle:api-read');

        // Customer billing (4.7.5): plan catalog.
        Route::get('/billing/plans', PublicPlanCatalogController::class)->middleware('throttle:api-read');

        // SslCommerz Checkout Route. Reads and writes are separate
        // named limiters: the billing status page polls subscription +
        // payments every 3s (40/min against one route), so the reads
        // must never share a bucket with the writes.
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

        // Customer social accounts (Module 9, docs Phase 7.1): owner-only.
        // The OAuth callback itself lives outside auth:sanctum below —
        // the browser arrives from the provider and the encrypted state
        // is the only trust there.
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

        // Content posts + media (Module 10, docs 6.2/7.2): owner-only.
        // Publish/schedule run through PublishPostJob (database queue);
        // due posts are dispatched by `php artisan posts:publish-due`
        // (see apps/api/README.md).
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

        // Campaigns (Module 11 Phase 1): create, generate drafts via
        // GenerateCampaignPostsJob (database queue), approve / reject /
        // regenerate by hand. No scheduling or auto-publish in Phase 1 —
        // approved posts publish through publish-now above.
        Route::prefix('/workspaces/{workspacePublicId}/campaigns')->middleware('throttle:10,1')->group(function () {
            Route::get('/', [CampaignController::class, 'index']);
            Route::post('/', [CampaignController::class, 'store']);
            Route::get('/{campaignId}', [CampaignController::class, 'show']);
            Route::delete('/{campaignId}', [CampaignController::class, 'destroy']);
            Route::post('/{campaignId}/generate', [CampaignController::class, 'generate']);
            Route::post('/{campaignId}/posts/{postId}/approve', [CampaignController::class, 'approvePost']);
            Route::post('/{campaignId}/posts/{postId}/reject', [CampaignController::class, 'rejectPost']);
            Route::post('/{campaignId}/posts/{postId}/regenerate', [CampaignController::class, 'regeneratePost']);
        });

        // AI text generation (Module 10, docs 6.1): owner-only, throttled
        // like billing. Stub driver is dev-only (AI_STUB + local/testing);
        // OpenAI needs OPENAI_API_KEY or the endpoint answers 422.
        Route::prefix('/workspaces/{workspacePublicId}/ai')->middleware('throttle:api-write')->group(function () {
            Route::post('/generate-text', [AiTextController::class, 'generate']);
        });

        // Business profile (Module 11 slice 1): the brand voice
        // prepended to every generation prompt server-side. Same
        // owner-only, throttled shape as the /ai group above.
        Route::prefix('/workspaces/{workspacePublicId}')->middleware('throttle:10,1')->group(function () {
            Route::get('/business-profile', [BusinessProfileController::class, 'show']);
            Route::put('/business-profile', [BusinessProfileController::class, 'update']);
        });

    });

    // Social OAuth callback (Module 9): no auth:sanctum — see
    // SocialCallbackController. The redirect URI registered in each
    // provider app is {APP_URL}/api/v1/social-accounts/callback/{provider}.
    // Named limiter `oauth-callback`: 30/min per IP, as before.
    Route::get('/social-accounts/callback/{provider}', SocialCallbackController::class)
        ->middleware('throttle:oauth-callback');

    // SslCommerz Callback Routes. Named limiter `sslcommerz`: 120/min
    // per IP, as before — the provider's servers retry IPN delivery.
    Route::prefix('billing/sslcommerz')->middleware('throttle:sslcommerz')->group(function () {
        Route::post('/ipn', [SslCommerzCallbackController::class, 'ipn']);
        Route::match(['get', 'post'], '/success', [SslCommerzCallbackController::class, 'success']);
        Route::match(['get', 'post'], '/fail', [SslCommerzCallbackController::class, 'fail']);
        Route::match(['get', 'post'], '/cancel', [SslCommerzCallbackController::class, 'cancel']);
    });
});
