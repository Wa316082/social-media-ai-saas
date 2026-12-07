<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    /**
     * Issue a Sanctum token for a customer. The error is deliberately
     * generic for both an unknown email and a wrong password, so the
     * response does not reveal whether an email is registered.
     *
     * Response envelope matches RegisterController (ApiResponse::success):
     * {success, message, data, errors}. Register does NOT issue a token —
     * a new account signs in here afterwards.
     */
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()->where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return ApiResponse::error('Invalid credentials.', 401);
        }

        if (! $user->hasVerifiedEmail()) {
            return ApiResponse::error('Verify your email before signing in.', 403);
        }

        $token = $user->createToken(
            'customer-web',
            ['*'],
            now()->addDays((int) config('socirova.customer_token_days', 7))
        )->plainTextToken;

        return ApiResponse::success(
            [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at,
                ],
            ],
            'Signed in successfully.'
        );
    }
}
