<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

final class VerifyCustomerEmailController extends Controller
{
    public function __invoke(Request $request, string $id, string $hash): JsonResponse
    {
        // Route MUST use signed middleware; never remove it.
        $user = User::query()->findOrFail($id);

        if (!hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, 'Invalid email verification link.');
        }

        if (!$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return ApiResponse::success(
            ['verified' => true],
            'Email verified. You can now sign in.'
        );
    }
}
