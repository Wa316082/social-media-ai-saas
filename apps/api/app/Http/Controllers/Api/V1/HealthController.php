<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(
            [
                'status' => 'ok',
                'api_version' => 'v1',
                'timestamp' => now()->toIso8601String(),
            ],
            'AI Social Media SaaS API is running'
        );
    }
}
