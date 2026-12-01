<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutController extends Controller
{
    /**
     * Revoke ONLY the token used for this request. Other tokens the user
     * holds (other devices / browsers) keep working — signing out here
     * must not sign the user out everywhere.
     *
     * Response envelope matches LoginController (ApiResponse::success):
     * {success, message, data, errors}.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::success(null, 'Signed out.');
    }
}
