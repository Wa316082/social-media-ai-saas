<?php

namespace App\Http\Controllers\Api\V1\Social;

use App\Domain\Social\SocialAccountPresenter;
use App\Domain\Social\SocialConnectionService;
use App\Domain\Social\SocialProviderFactory;
use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Workspace-scoped social accounts (Module 9). Owner-only, like billing:
 * the workspace is looked up by public_id, a non-owner gets 403 and an
 * unknown workspace 404 (CustomerBilling::ownedWorkspace).
 *
 * No endpoint here ever returns a token — see SocialAccountPresenter.
 */
final class SocialAccountController extends Controller
{
    use CustomerBilling;

    public function __construct(
        private SocialConnectionService $connections,
    ) {}

    public function index(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        return response()->json($this->connections->listData($workspace));
    }

    public function connect(Request $request, string $workspacePublicId, string $provider): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        // Unknown provider (including a disabled test provider) is a 404,
        // never a leak of which providers exist.
        abort_unless(SocialProviderFactory::isKnownProvider($provider), 404);

        return response()->json(
            $this->connections->connect($workspace, $request->user(), $provider)
        );
    }

    public function pages(Request $request, string $workspacePublicId, string $provider): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);
        abort_unless(in_array($provider, ['facebook', 'instagram'], true), 404);

        $data = $request->validate([
            'pending' => ['required', 'string', 'max:128'],
        ]);

        return response()->json([
            'pages' => $this->connections->pendingPages($workspace, $request->user(), $provider, $data['pending']),
        ]);
    }

    public function finalize(Request $request, string $workspacePublicId, string $provider): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);
        abort_unless(in_array($provider, ['facebook', 'instagram'], true), 404);

        $data = $request->validate([
            'pending' => ['required', 'string', 'max:128'],
            'page_id' => ['required', 'string', 'max:64'],
        ]);

        $account = $this->connections->finalizePage(
            $workspace, $request->user(), $provider, $data['pending'], $data['page_id']
        );

        return response()->json(['account' => SocialAccountPresenter::toArray($account)]);
    }

    public function disconnect(Request $request, string $workspacePublicId, string $accountId): JsonResponse
    {
        $account = $this->workspaceAccount($request, $workspacePublicId, $accountId);

        $this->connections->disconnectAccount($account);

        return response()->json(['status' => 'disconnected']);
    }

    public function refresh(Request $request, string $workspacePublicId, string $accountId): JsonResponse
    {
        $account = $this->workspaceAccount($request, $workspacePublicId, $accountId);

        $account = $this->connections->refreshAccount($account);

        return response()->json(['account' => SocialAccountPresenter::toArray($account)]);
    }

    public function health(Request $request, string $workspacePublicId, string $accountId): JsonResponse
    {
        $account = $this->workspaceAccount($request, $workspacePublicId, $accountId);

        return response()->json($this->connections->health($account));
    }

    /**
     * The account must belong to this workspace — another workspace's
     * account id is a 404, never a leak of cross-workspace existence.
     */
    private function workspaceAccount(Request $request, string $workspacePublicId, string $accountId): SocialAccount
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $account = SocialAccount::query()
            ->where('id', $accountId)
            ->where('workspace_id', $workspace->getKey())
            ->first();

        abort_unless($account !== null, 404);

        return $account;
    }
}
