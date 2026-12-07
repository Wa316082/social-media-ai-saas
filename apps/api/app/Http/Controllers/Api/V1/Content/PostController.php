<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Domain\Content\PostPresenter;
use App\Domain\Content\PostService;
use App\Domain\Content\SchedulingQuotaService;
use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Jobs\PublishPostJob;
use App\Models\Post;
use App\Models\PostTarget;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Content posts (Module 10, docs 6.2/7.2). Owner-only, like billing:
 * the workspace is looked up by public_id, a non-owner gets 403 and
 * an unknown workspace 404 (CustomerBilling::ownedWorkspace). A post
 * from another workspace is a 404, never a leak.
 *
 * All responses use the ApiResponse envelope ({success, message, data,
 * errors}); the post payload sits under data.post (list: data.posts).
 * No response ever contains an access token.
 */
final class PostController extends Controller
{
    use CustomerBilling;

    public function __construct(
        private PostService $posts,
    ) {}

    public function index(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $page = Post::query()
            ->with(['targets.socialAccount'])
            ->where('workspace_id', $workspace->getKey())
            ->latest('id')
            ->paginate(15);

        return ApiResponse::success([
            'posts' => [
                'data' => $page->getCollection()->map(
                    fn (Post $post): array => PostPresenter::toArray($post)
                )->values()->all(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
        ]);
    }

    public function store(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:5000'],
            'media' => ['nullable', 'array', 'max:10'],
            'media.*' => ['string', 'max:1024'],
            'social_account_ids' => ['required', 'array', 'min:1'],
            'social_account_ids.*' => ['required'],
            'scheduled_at' => ['nullable', 'string', 'max:64'],
        ]);

        $scheduledAt = $this->posts->parseScheduledAt($data['scheduled_at'] ?? null, $workspace);

        $post = $this->posts->createPost(
            $workspace,
            $request->user(),
            $data['text'] ?? null,
            array_values((array) ($data['media'] ?? [])),
            array_values((array) $data['social_account_ids']),
            $scheduledAt,
        );

        return ApiResponse::success(
            ['post' => PostPresenter::toArray($post)],
            $scheduledAt !== null ? 'Post scheduled.' : 'Draft created.',
            201,
        );
    }

    public function show(Request $request, string $workspacePublicId, int $postId): JsonResponse
    {
        $post = $this->workspacePost($request, $workspacePublicId, $postId);

        return ApiResponse::success(['post' => PostPresenter::toArray($post)]);
    }

    public function publishNow(Request $request, string $workspacePublicId, int $postId): JsonResponse
    {
        $post = $this->workspacePost($request, $workspacePublicId, $postId);

        // Campaign drafts publish only after manual approval (Module 11
        // Phase 1). Hand-written composer posts have no campaign_id and
        // are unaffected.
        if ($post->campaign_id !== null && $post->approved_at === null) {
            throw ValidationException::withMessages([
                'status' => ['Approve this post first'],
            ]);
        }

        if (in_array($post->status, [Post::STATUS_QUEUED, Post::STATUS_PUBLISHING, Post::STATUS_PUBLISHED], true)) {
            throw ValidationException::withMessages([
                'status' => ["A post with status {$post->status} cannot be published now."],
            ]);
        }

        $post->update(['status' => Post::STATUS_QUEUED]);
        PublishPostJob::dispatch($post->getKey());

        return ApiResponse::success(
            ['post' => PostPresenter::toArray($post->fresh(['targets.socialAccount']))],
            'Publishing started.',
        );
    }

    public function schedule(Request $request, string $workspacePublicId, int $postId): JsonResponse
    {
        $post = $this->workspacePost($request, $workspacePublicId, $postId);

        if (in_array($post->status, [Post::STATUS_QUEUED, Post::STATUS_PUBLISHING, Post::STATUS_PUBLISHED], true)) {
            throw ValidationException::withMessages([
                'status' => ["A post with status {$post->status} cannot be scheduled."],
            ]);
        }

        $data = $request->validate([
            'scheduled_at' => ['required', 'string', 'max:64'],
        ]);

        $workspace = $post->workspace;
        $scheduledAt = $this->posts->parseScheduledAt($data['scheduled_at'], $workspace);

        $post = app(SchedulingQuotaService::class)->schedule($post, $scheduledAt);

        return ApiResponse::success(
            ['post' => PostPresenter::toArray($post->fresh(['targets.socialAccount']))],
            'Post scheduled.',
        );
    }

    public function cancel(Request $request, string $workspacePublicId, int $postId): JsonResponse
    {
        $post = $this->workspacePost($request, $workspacePublicId, $postId);

        if ($post->status !== Post::STATUS_SCHEDULED) {
            throw ValidationException::withMessages([
                'status' => ['Only a scheduled post can be cancelled.'],
            ]);
        }

        $post->update([
            'status' => Post::STATUS_DRAFT,
            'scheduled_at' => null,
        ]);

        return ApiResponse::success(
            ['post' => PostPresenter::toArray($post->fresh(['targets.socialAccount']))],
            'Schedule cancelled — back to draft.',
        );
    }

    public function destroy(Request $request, string $workspacePublicId, int $postId): JsonResponse
    {
        $post = $this->workspacePost($request, $workspacePublicId, $postId);

        if (!in_array($post->status, Post::DELETABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => ["A post with status {$post->status} cannot be deleted — published history is kept."],
            ]);
        }

        $post->delete();

        return ApiResponse::success(['deleted' => true], 'Post deleted.');
    }

    public function retry(Request $request, string $workspacePublicId, int $postId): JsonResponse
    {
        $post = $this->workspacePost($request, $workspacePublicId, $postId);

        if (in_array($post->status, [Post::STATUS_QUEUED, Post::STATUS_PUBLISHING, Post::STATUS_PUBLISHED], true)) {
            throw ValidationException::withMessages([
                'status' => ["A post with status {$post->status} cannot be retried."],
            ]);
        }

        $failed = $post->targets()->where('status', PostTarget::STATUS_FAILED)->count();

        if ($failed === 0) {
            throw ValidationException::withMessages([
                'status' => ['There are no failed targets to retry.'],
            ]);
        }

        // The job only claims targets in pending/queued/failed — a
        // published target is never re-published by a retry.
        $post->update(['status' => Post::STATUS_QUEUED]);
        PublishPostJob::dispatch($post->getKey());

        return ApiResponse::success(
            ['post' => PostPresenter::toArray($post->fresh(['targets.socialAccount']))],
            'Retrying failed targets.',
        );
    }

    /** The post must belong to this workspace — another workspace's post id is a 404. */
    private function workspacePost(Request $request, string $workspacePublicId, int $postId): Post
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $post = Post::query()
            ->where('id', $postId)
            ->where('workspace_id', $workspace->getKey())
            ->first();

        abort_unless($post !== null, 404);

        return $post;
    }
}
