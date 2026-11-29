<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkspaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Workspace::class);

        $workspaces = Workspace::query()
            ->visibleTo($request->user())
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Workspace $workspace) => [
                'id' => $workspace->public_id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'timezone' => $workspace->timezone,
                'status' => $workspace->status,
            ])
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
            [
                'id' => $workspace->public_id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'timezone' => $workspace->timezone,
                'status' => $workspace->status,
            ],
            'Workspace retrieved successfully.'
        );
    }
}
