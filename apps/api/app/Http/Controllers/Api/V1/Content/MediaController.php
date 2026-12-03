<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Media upload for the composer (Modules 10 + 12).
 *
 * Images (jpeg/png/webp/gif, max 10 MB) and one video per post
 * (mp4/mov/webm, max 250 MB), stored on the `public` disk under
 * social-media/{workspacePublicId}/ with a random filename. The
 * returned path is what POST /content/posts takes in its `media`
 * array. Production should move this to S3/cloud storage (see the
 * Module 10 note in apps/api/README.md) — the path shape stays the
 * same, only the disk changes.
 *
 * NOTE: a 250 MB video only uploads if PHP allows it — see the
 * deployment note in apps/api/README.md (upload_max_filesize /
 * post_max_size).
 */
final class MediaController extends Controller
{
    use CustomerBilling;

    /** Video extensions (lowercase, no dot). */
    public const VIDEO_EXTENSIONS = ['mp4', 'mov', 'webm'];

    /** Image extensions (lowercase, no dot). */
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public function store(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $data = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:jpeg,png,webp,gif,mp4,mov,webm',
                // Video cap (250 MB); images are capped at 10 MB by the
                // closure below — one `max` cannot express both.
                'max:256000',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $extension = strtolower((string) $value->getClientOriginalExtension());

                    if (in_array($extension, self::IMAGE_EXTENSIONS, true)
                        && $value->getSize() > 10 * 1024 * 1024
                    ) {
                        $fail('The image may not be greater than 10 megabytes.');
                    }
                },
            ],
        ]);

        $file = $data['file'];
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $kind = in_array($extension, self::VIDEO_EXTENSIONS, true) ? 'video' : 'image';
        $filename = Str::random(40).'.'.$extension;

        $path = $file->storeAs(
            'social-media/'.$workspace->public_id,
            $filename,
            'public',
        );

        return ApiResponse::success([
            'path' => $path,
            'kind' => $kind,
            'url' => Storage::disk('public')->url($path),
            'filename' => $filename,
        ], 'File uploaded.', 201);
    }
}
