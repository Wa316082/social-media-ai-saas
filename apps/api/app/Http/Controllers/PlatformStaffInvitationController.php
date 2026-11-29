<?php
namespace App\Http\Controllers;

use App\Models\PlatformStaffInvitation;
use App\Models\PlatformStaffAuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PlatformStaffInvitationController extends Controller
{
    public function show(string $token): View
    {
        $invitation = $this->findValidInvitation($token);
        return view('platform.staff-invitation', [
            'url' => request()->fullUrl(),
            'email' => $invitation->user()->firstOrFail()->email,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        DB::transaction(function () use ($token, $data): void {
            $invitation = PlatformStaffInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()->firstOrFail();
            abort_if($invitation->accepted_at !== null || $invitation->expires_at->isPast(), 410);
            $user = $invitation->user()->lockForUpdate()->firstOrFail();
            $user->forceFill([
                'password' => Hash::make($data['password']),
                'email_verified_at' => now(),
            ])->save();
            $invitation->accepted_at = now();
            $invitation->save();
            $staff = $user->platformStaff()->firstOrFail();
            PlatformStaffAuditLog::query()->create([
                'staff_id' => $staff->id,
                'actor_id' => null,
                'action' => 'invitation_accepted',
                'before' => null,
                'after' => ['user_id' => $user->id],
            ]);
        }, attempts: 3);
        return redirect('/admin/login')->with('status', 'Account activated. You can now sign in.');
    }

    private function findValidInvitation(string $token): PlatformStaffInvitation
    {
        $invitation = PlatformStaffInvitation::query()
            ->where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($invitation->accepted_at !== null || $invitation->expires_at->isPast(), 410);
        return $invitation;
    }
}
