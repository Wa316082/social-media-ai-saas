<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Tenancy\Services\WorkspaceProvisioningService;
use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    /**
     * The shape every workspace endpoint returns — keep store() identical
     * to index()/show() so clients can treat them interchangeably.
     *
     * @return array{id: string, name: string, slug: string, timezone: string, status: string}
     */
    private function shape(Workspace $workspace): array
    {
        return [
            'id' => $workspace->public_id,
            'name' => $workspace->name,
            'slug' => $workspace->slug,
            'timezone' => $workspace->timezone,
            'status' => $workspace->status,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Workspace::class);

        $workspaces = Workspace::query()
            ->visibleTo($request->user())
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Workspace $workspace) => $this->shape($workspace))
            ->values();

        return ApiResponse::success(
            $workspaces,
            'Workspaces retrieved successfully.'
        );
    }

    public function show(
        Workspace $workspace
    ): JsonResponse {
        Gate::authorize('view', $workspace);

        return ApiResponse::success(
            $this->shape($workspace),
            'Workspace retrieved successfully.'
        );
    }

    /**
     * Customer workspace creation (Module 7 / docs 5.1 onboarding gap):
     * a brand-new registered user has no workspace, and until now the
     * only way to get one was the admin panel. The caller becomes the
     * owner (active Owner membership) via WorkspaceProvisioningService,
     * exactly as tenancy provisioning does elsewhere.
     */
    public function store(
        Request $request,
        WorkspaceProvisioningService $provisioning
    ): JsonResponse {
        Gate::authorize('create', Workspace::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:160',
                'alpha_dash',
                Rule::unique('workspaces', 'slug'),
            ],
            'timezone' => [
                'nullable',
                'string',
                'timezone',
            ],
        ]);

        $workspace = $provisioning->create(
            $request->user(),
            $validated['name'],
            $validated['timezone'] ?? config('app.timezone'),
            $validated['slug'] ?? null,
        );

        return ApiResponse::success(
            $this->shape($workspace),
            'Workspace created successfully.',
            201
        );
    }
}
