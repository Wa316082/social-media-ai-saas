<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Billing\Services\WorkspaceEntitlementService;
use App\Enums\MembershipStatus;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class WorkspaceTeamController extends Controller
{
    private function workspace(string $publicId): Workspace
    {
        return Workspace::query()->where('public_id', $publicId)->firstOrFail();
    }

    private function shape(WorkspaceMember $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->user?->name,
            'email' => $member->user?->email,
            'role' => $member->role->value,
            'status' => $member->status->value,
            'joined_at' => $member->joined_at?->toIso8601String(),
        ];
    }


    public function pending(Request $request): JsonResponse
    {
        $invites = WorkspaceMember::query()
            ->with('workspace')
            ->where('user_id', $request->user()->id)
            ->where('status', MembershipStatus::Invited->value)
            ->orderByDesc('id')
            ->get()
            ->map(fn (WorkspaceMember $m): array => [
                'workspace_id' => $m->workspace?->public_id,
                'workspace_name' => $m->workspace?->name,
                'role' => $m->role->value,
            ])->filter(fn ($i) => $i['workspace_id'] !== null)->values()->all();

        return ApiResponse::success($invites);
    }

    public function index(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->workspace($workspacePublicId);
        Gate::authorize('view', $workspace);

        $members = $workspace->memberships()->with('user')->orderBy('id')->get();
        return ApiResponse::success($members->map(fn ($m) => $this->shape($m))->all());
    }

    public function invite(
        Request $request,
        string $workspacePublicId,
        WorkspaceEntitlementService $entitlements
    ): JsonResponse {
        $workspace = $this->workspace($workspacePublicId);
        Gate::authorize('manageMembers', $workspace);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in([
                WorkspaceRole::Admin->value,
                WorkspaceRole::Manager->value,
                WorkspaceRole::Editor->value,
                WorkspaceRole::Viewer->value,
            ])],
        ]);

        $invitee = User::query()->where('email', strtolower($data['email']))->first();
        if (!$invitee || !$invitee->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => ['The user must register and verify their email before being invited.'],
            ]);
        }

        $member = DB::transaction(function () use (
            $workspace, $request, $invitee, $data, $entitlements
        ): WorkspaceMember {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            Gate::authorize('manageMembers', $locked);

            if ($data['role'] === WorkspaceRole::Admin->value &&
                $request->user()->id !== $locked->owner_id) {
                abort(403, 'Only the owner can invite a workspace administrator.');
            }

            $existing = $locked->memberships()->where('user_id', $invitee->id)->first();
            if ($existing && $existing->status !== MembershipStatus::Suspended) {
                throw ValidationException::withMessages([
                    'email' => ['That user is already a member or has a pending invitation.'],
                ]);
            }
            if ($invitee->id === $locked->owner_id) {
                throw ValidationException::withMessages(['email' => ['The owner is already a member.']]);
            }

            $allowance = $entitlements->allowance($locked, PlanFeature::TeamMembers);
            if (!$allowance->enabled) {
                throw ValidationException::withMessages([
                    'team' => ['The current subscription does not allow team members.'],
                ]);
            }

            $count = $locked->memberships()
                ->whereIn('status', [
                    MembershipStatus::Active->value,
                    MembershipStatus::Invited->value,
                ])->count();

            if ($allowance->limit !== null && $count >= $allowance->limit) {
                throw ValidationException::withMessages([
                    'team' => ["Your plan allows {$allowance->limit} member(s), including the owner."],
                ]);
            }

            if ($existing) {
                $existing->update([
                    'role' => $data['role'],
                    'status' => MembershipStatus::Invited->value,
                    'joined_at' => null,
                ]);
                return $existing->load('user');
            }

            return $locked->memberships()->create([
                'user_id' => $invitee->id,
                'role' => $data['role'],
                'status' => MembershipStatus::Invited->value,
            ])->load('user');
        }, attempts: 3);

        // Invitation is tied to the authenticated user ID, not a guessed email link.
        return ApiResponse::success($this->shape($member), 'Invitation created.', 201);
    }

    public function accept(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->workspace($workspacePublicId);
        $member = DB::transaction(function () use ($workspace, $request): WorkspaceMember {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);

            $member = $locked->memberships()
                ->where('user_id', $request->user()->id)
                ->where('status', MembershipStatus::Invited->value)
                ->lockForUpdate()
                ->firstOrFail();

            $member->update([
                'status' => MembershipStatus::Active->value,
                'joined_at' => now(),
            ]);
            return $member->load('user');
        });

        return ApiResponse::success($this->shape($member), 'Workspace invitation accepted.');
    }

    public function update(Request $request, string $workspacePublicId, int $memberId): JsonResponse
    {
        $workspace = $this->workspace($workspacePublicId);
        Gate::authorize('manageMembers', $workspace);

        $data = $request->validate([
            'role' => ['sometimes', Rule::in([
                WorkspaceRole::Admin->value,
                WorkspaceRole::Manager->value,
                WorkspaceRole::Editor->value,
                WorkspaceRole::Viewer->value,
            ])],
            'status' => ['sometimes', Rule::in([
                MembershipStatus::Active->value,
                MembershipStatus::Suspended->value,
            ])],
        ]);

        if ($data === []) {
            throw ValidationException::withMessages(['member' => ['No changes provided.']]);
        }

        $member = DB::transaction(function () use ($workspace, $request, $memberId, $data): WorkspaceMember {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            Gate::authorize('manageMembers', $locked);
            $member = $locked->memberships()->whereKey($memberId)->lockForUpdate()->firstOrFail();

            if ($member->user_id === $locked->owner_id ||
                $member->role === WorkspaceRole::Owner) {
                abort(403, 'The workspace owner cannot be modified.');
            }
            if ($member->status === MembershipStatus::Invited && ($data['status'] ?? null) === 'active') {
                throw ValidationException::withMessages([
                    'status' => ['Only the invited user can accept their invitation.'],
                ]);
            }
            if ($request->user()->id !== $locked->owner_id &&
                ($member->role === WorkspaceRole::Admin ||
                    ($data['role'] ?? null) === WorkspaceRole::Admin->value)) {
                abort(403, 'Only the owner can change an administrator.');
            }

            $member->update($data);
            return $member->load('user');
        }, attempts: 3);

        return ApiResponse::success($this->shape($member), 'Team member updated.');
    }

    public function remove(Request $request, string $workspacePublicId, int $memberId): JsonResponse
    {
        $workspace = $this->workspace($workspacePublicId);
        Gate::authorize('manageMembers', $workspace);

        DB::transaction(function () use ($workspace, $request, $memberId): void {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            Gate::authorize('manageMembers', $locked);
            $member = $locked->memberships()->whereKey($memberId)->lockForUpdate()->firstOrFail();
            if ($member->user_id === $locked->owner_id ||
                ($member->role === WorkspaceRole::Admin &&
                 $request->user()->id !== $locked->owner_id)) {
                abort(403, 'Cannot remove this member.');
            }
            $member->delete();
        }, attempts: 3);

        return ApiResponse::success(null, 'Team member removed.');
    }
}
