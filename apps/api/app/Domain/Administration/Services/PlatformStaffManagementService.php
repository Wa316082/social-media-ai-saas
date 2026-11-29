<?php
namespace App\Domain\Administration\Services;

use App\Domain\Administration\Data\StaffAccountData;
use App\Enums\PlatformRole;
use App\Models\PlatformStaff;
use App\Models\PlatformStaffAuditLog;
use App\Models\PlatformStaffInvitation;
use App\Models\User;
use App\Mail\PlatformStaffInvitationMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PlatformStaffManagementService
{
    public function create(StaffAccountData $data, User $actor): PlatformStaff
    {
        $this->authorize($actor);
        $token = Str::random(64);
        $staff = DB::transaction(function () use ($data, $actor, $token): PlatformStaff {
            $user = User::query()->create([
                'name' => $data->name,
                'email' => $data->email,
                // A random, unknown password until the email owner accepts the invitation.
                'password' => Hash::make(Str::password(48)),
            ]);
            $staff = $user->platformStaff()->create([
                'role' => $data->role->value,
                'status' => $data->status->value,
                'permissions' => $data->permissions,
                'granted_by' => $actor->getKey(),
            ]);
            $this->writeInvitation($user, $actor, $token);
            $this->audit($staff, $actor, 'staff_created', null, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $data->role->value,
                'status' => $data->status->value,
                'permissions' => $data->permissions,
            ]);
            return $staff;
        }, attempts: 3);

        // Mail is intentionally dispatched AFTER the transaction commits.
        // If SMTP fails, the account stays unverified and access is denied;
        // the Super Admin can use "Resend invitation" after mail is fixed.
        $this->mailInvitation($staff->user()->firstOrFail(), $token);
        return $staff;
    }

    public function update(PlatformStaff $staff, StaffAccountData $data, User $actor): PlatformStaff
    {
        $this->authorize($actor);
        return DB::transaction(function () use ($staff, $data, $actor): PlatformStaff {
            $locked = PlatformStaff::query()->lockForUpdate()->findOrFail($staff->getKey());
            if ($locked->role === PlatformRole::SuperAdmin) {
                throw ValidationException::withMessages(['role' => 'Super Admin accounts cannot be edited here.']);
            }
            $user = $locked->user()->lockForUpdate()->firstOrFail();
            $before = [
                'name' => $user->name, 'role' => $locked->role->value,
                'status' => $locked->status->value, 'permissions' => $locked->permissions,
            ];
            $user->name = $data->name;
            $user->save();
            $locked->fill([
                'role' => $data->role->value,
                'status' => $data->status->value,
                'permissions' => $data->permissions,
            ])->save();
            $this->audit($locked, $actor, 'staff_updated', $before, [
                'name' => $user->name, 'role' => $data->role->value,
                'status' => $data->status->value, 'permissions' => $data->permissions,
            ]);
            return $locked->refresh();
        }, attempts: 3);
    }

    public function resendInvitation(PlatformStaff $staff, User $actor): void
    {
        $this->authorize($actor);
        $token = Str::random(64);
        $user = DB::transaction(function () use ($staff, $actor, $token): User {
            $locked = PlatformStaff::query()->lockForUpdate()->findOrFail($staff->getKey());
            if ($locked->role === PlatformRole::SuperAdmin) {
                throw ValidationException::withMessages(['user' => 'Cannot invite a Super Admin.']);
            }
            $user = $locked->user()->firstOrFail();
            if ($user->email_verified_at !== null) {
                throw ValidationException::withMessages(['email' => 'This staff member already accepted an invitation.']);
            }
            $this->writeInvitation($user, $actor, $token);
            $this->audit($locked, $actor, 'invitation_resent', null, ['user_id' => $user->id]);
            return $user;
        }, attempts: 3);
        $this->mailInvitation($user, $token);
    }

    private function authorize(User $actor): void
    {
        if (!app(PlatformAccessService::class)->isSuperAdmin($actor)) {
            abort(403, 'Only a verified, active Super Admin can manage platform staff.');
        }
    }

    private function writeInvitation(User $user, User $actor, string $token): void
    {
        PlatformStaffInvitation::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'invited_by' => $actor->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(48),
                'accepted_at' => null,
            ]
        );
    }

    private function mailInvitation(User $user, string $token): void
    {
        $url = URL::temporarySignedRoute(
            'platform.staff.invitation',
            now()->addHours(48),
            ['token' => $token],
        );
        Mail::to($user->email)->send(new PlatformStaffInvitationMail($user->name, $url));
    }

    private function audit(PlatformStaff $staff, User $actor, string $action, ?array $before, ?array $after): void
    {
        PlatformStaffAuditLog::query()->create([
            'staff_id' => $staff->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'before' => $before,
            'after' => $after,
        ]);
    }
}
