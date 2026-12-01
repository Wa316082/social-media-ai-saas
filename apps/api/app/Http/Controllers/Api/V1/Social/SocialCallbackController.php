<?php

namespace App\Http\Controllers\Api\V1\Social;

use App\Domain\Social\SocialConnectionService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Browser return from a social provider (OAuth callback).
 *
 * NO auth:sanctum here — the browser arrives from the provider with no
 * session. The encrypted state is the only trust (see
 * SocialConnectionService::handleCallback): it is decrypted, checked for
 * provider match + expiry, its nonce must be single-use, and the
 * workspace in it must be owned by the user in it.
 *
 * Every outcome redirects to the web app — success, denial, tampering,
 * provider error — never a raw error page. This grants nothing by
 * itself beyond the verified OAuth exchange it performs.
 */
final class SocialCallbackController extends Controller
{
    public function __construct(
        private SocialConnectionService $connections,
    ) {}

    public function __invoke(Request $request, string $provider): RedirectResponse
    {
        return redirect()->away($this->connections->handleCallback($provider, $request));
    }
}
