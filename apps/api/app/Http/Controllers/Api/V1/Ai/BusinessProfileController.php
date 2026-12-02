<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Business profile (Module 11 slice 1): the brand voice for a
 * workspace — business name, what it does, tone, target audience.
 * Owner-only. One row per workspace, upserted by PUT; GET answers
 * null fields when no profile exists yet, so the web form can render
 * an empty state without a 404. Empty strings are stored as null.
 *
 * The profile is never sent to the browser anywhere else, and it is
 * only ever prepended to AI prompts server-side (see
 * AiGenerationService) — the stored ai_generations prompt stays the
 * user's original prompt.
 */
final class BusinessProfileController extends Controller
{
    use CustomerBilling;

    public function show(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        return ApiResponse::success($this->shape($workspace->businessProfile));
    }

    public function update(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $data = $request->validate([
            'business_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'tone' => ['nullable', 'string', 'max:100'],
            'target_audience' => ['nullable', 'string', 'max:1000'],
        ]);

        // An empty form field arrives as "" — store null so "no value"
        // and "cleared" are the same thing everywhere downstream.
        $data = array_map(fn ($value) => $value === '' ? null : $value, $data);

        $profile = BusinessProfile::updateOrCreate(
            ['workspace_id' => $workspace->getKey()],
            $data,
        );

        return ApiResponse::success($this->shape($profile), 'Business profile saved.');
    }

    /** @return array{business_name: string|null, description: string|null, tone: string|null, target_audience: string|null, updated_at: string|null} */
    private function shape(?BusinessProfile $profile): array
    {
        return [
            'business_name' => $profile?->business_name,
            'description' => $profile?->description,
            'tone' => $profile?->tone,
            'target_audience' => $profile?->target_audience,
            'updated_at' => $profile?->updated_at?->toIso8601String(),
        ];
    }
}
