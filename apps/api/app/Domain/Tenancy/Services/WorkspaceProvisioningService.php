<?php

namespace App\Domain\Tenancy\Services;

use App\Enums\MembershipStatus;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class WorkspaceProvisioningService
{
    /**
     * Create a workspace owned by $owner. When $slug is given it is used
     * as-is (callers validate uniqueness first); otherwise a slug is
     * derived from the name and suffixed with part of the public id, so
     * two workspaces with the same name never collide.
     */
    public function create(User $owner, string $name, string $timezone = 'UTC', ?string $slug = null): Workspace {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException(
                'Workspace name is required.'
            );
        }

        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException(
                'Invalid timezone.'
            );
        }

        return DB::transaction(function () use ($owner, $name, $timezone, $slug): Workspace {
            $publicId = (string) Str::ulid();
            $slug ??= Str::substr(Str::slug($name) ?: 'workspace', 0, 140) . '-' . Str::lower(Str::substr($publicId, -10));

            $workspace = new Workspace([
                'name' => $name,
                'slug' => $slug,
                'owner_id' => $owner->getKey(),
                'timezone' => $timezone,
                'status' => 'active',
            ]);

            $workspace->public_id = $publicId;
            $workspace->save();

            $workspace->memberships()->create([
                'user_id' => $owner->getKey(),
                'role' => WorkspaceRole::Owner->value,
                'status' => MembershipStatus::Active->value,
                'joined_at' => now(),
            ]);

            return $workspace->load([
                'owner',
                'memberships',
            ]);
        });
    }
}
