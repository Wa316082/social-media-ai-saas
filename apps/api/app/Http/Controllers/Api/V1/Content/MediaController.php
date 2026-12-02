<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Media upload for the composer (Module 10).
 *
 * Images only (jpeg/png/webp/gif, max 10 MB), stored on the `public`
 * disk under social-media/{workspacePublicId}/ with a random filename.
 * The returned path is what POST /content/posts takes in its `media`
 * array. Production should move this to S3/cloud storage (see the
 * Module 10 note in apps/api/README.md) — the path shape stays the
 * same, only the disk changes.
 */
final class MediaController extends Controller
{
    use CustomerBilling;

    public function store(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $data = $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpeg,png,webp,gif', 'max:10240'],
        ]);

        $file = $data['file'];
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $filename = Str::random(40).'.'.$extension;

        $path = $file->storeAs(
            'social-media/'.$workspace->public_id,
            $filename,
            'public',
        );

        return ApiResponse::success([
            'path' => $path,
            'kind' => 'image',
            'url' => Storage::disk('public')->url($path),
            'filename' => $filename,
        ], 'File uploaded.', 201);
    }
}
