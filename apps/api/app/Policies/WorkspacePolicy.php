<?php

namespace App\Policies;

use App\Enums\MembershipStatus;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

class WorkspacePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Any signed-in user may create a workspace they own. */
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Workspace $workspace): bool {
        return $this->activeMembership(
                $user,
                $workspace
            ) !== null;
    }

    public function update(User $user, Workspace $workspace): bool {
        $member = $this->activeMembership($user, $workspace);

        if (!$member) {
            return false;
        }

        if ($member->role === WorkspaceRole::Owner && $workspace->owner_id === $user->getKey()) {
            return true;
        }

        return $member->role === WorkspaceRole::Admin;
    }

    public function manageMembers(User $user, Workspace $workspace): bool {
        return $this->update($user, $workspace);
    }

    public function delete(User $user, Workspace $workspace): bool {
        $member = $this->activeMembership(
            $user,
            $workspace
        );

        return $member !== null && $member->role === WorkspaceRole::Owner && $workspace->owner_id === $user->getKey();
    }

    public function transferOwnership(User $user, Workspace $workspace): bool {
        return $this->delete($user, $workspace);
    }

    private function activeMembership(User $user, Workspace $workspace): ?WorkspaceMember {
        if ($workspace->status !== 'active') {
            return null;
        }
        return $workspace->memberships()->where('user_id', $user->getKey())
            ->where('status', MembershipStatus::Active->value)->first();
    }
}
