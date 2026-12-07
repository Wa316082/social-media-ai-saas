<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Domain\AI\AiGenerationService;
use App\Domain\Billing\Services\WorkspaceEntitlementService;
use App\Domain\Content\CampaignPresenter;
use App\Domain\Content\MonthlyUsageGuard;
use App\Domain\Content\PostPresenter;
use App\Enums\PlanFeature;
use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateCampaignPostsJob;
use App\Models\Campaign;
use App\Models\Post;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Campaigns (Module 11 Phase 1): create a campaign, generate its
 * drafts with AI, then approve / reject / regenerate each draft by
 * hand. Owner-only, like billing and content (CustomerBilling::
 * ownedWorkspace — a non-owner gets 403, an unknown workspace 404,
 * a campaign from another workspace 404, never a leak).
 *
 * All responses use the ApiResponse envelope; the campaign payload
 * sits under data.campaign (list: data.campaigns, detail adds
 * data.posts). Generation never happens in the HTTP request: POST
 * /generate flips the campaign to `generating`, dispatches
 * GenerateCampaignPostsJob (database queue) and answers 202.
 *
 * Phase 1 only: total_posts is REQUIRED 1–50 (blank = 422, no
 * unlimited), and there is no scheduling or auto-publish — approved
 * posts publish through the existing publish-now endpoint.
 *
 * Phase 2: total_posts is OPTIONAL (a number 1–50 = the campaign
 * auto-completes after that many published posts; blank/null =
 * unlimited until Stop), interval_hours is user-picked 1–24
 * (default 2), and POST /start / /stop run the auto loop: start
 * flips a draft (or stopped) campaign to `active` with next_run_at =
 * now + interval, stop flips an active campaign to `stopped`. The
 * first auto post goes out after the first interval — never on start.
 */
final class CampaignController extends Controller
{
    use CustomerBilling;

    public function __construct(
        private WorkspaceEntitlementService $entitlements,
        private MonthlyUsageGuard $usage,
        private AiGenerationService $ai,
    ) {}

    public function index(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $campaigns = Campaign::query()
            ->where('workspace_id', $workspace->getKey())
            ->latest('id')
            ->paginate(15);

        return ApiResponse::success([
            'campaigns' => [
                'data' => $campaigns->getCollection()->map(
                    fn (Campaign $campaign): array => CampaignPresenter::toArray($campaign)
                )->values()->all(),
                'current_page' => $campaigns->currentPage(),
                'last_page' => $campaigns->lastPage(),
                'total' => $campaigns->total(),
                'per_page' => $campaigns->perPage(),
            ],
        ]);
    }

    public function store(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        // Creation needs current access (subscription or trial) — access
        // check only, no usage counting here.
        $allowance = $this->entitlements->allowance($workspace, PlanFeature::ScheduledPosts);

        if (!$allowance->enabled) {
            throw ValidationException::withMessages([
                'workspace' => ['An active subscription or trial is required'],
            ]);
        }

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:2000'],
            // Phase 2: OPTIONAL 1–50 — a missing or blank value means
            // unlimited (runs until Stop); a number auto-completes the
            // campaign after that many published posts.
            'total_posts' => ['nullable', 'integer', 'min:1', 'max:50'],
            // User-picked gap between auto posts, 1–24 hours, default
            // 2. Never a fixed interval.
            'interval_hours' => ['nullable', 'integer', 'min:1', 'max:24'],
            'social_account_ids' => ['required', 'array', 'min:1'],
            'social_account_ids.*' => [
                'required',
                'integer',
                Rule::exists('social_accounts', 'id')->where('workspace_id', $workspace->getKey()),
            ],
        ]);

        $campaign = Campaign::create([
            'workspace_id' => $workspace->getKey(),
            'created_by' => $request->user()->getKey(),
            'subject' => $data['subject'],
            'total_posts' => $data['total_posts'] ?? null,
            'interval_hours' => $data['interval_hours'] ?? 2,
            'social_account_ids' => array_values((array) $data['social_account_ids']),
            'status' => Campaign::STATUS_DRAFT,
        ]);

        return ApiResponse::success(
            ['campaign' => CampaignPresenter::toArray($campaign)],
            'Campaign created.',
            201,
        );
    }

    public function show(Request $request, string $workspacePublicId, int $campaignId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);

        $posts = Post::query()
            ->with(['targets.socialAccount'])
            ->where('campaign_id', $campaign->getKey())
            ->latest('id')
            ->get();

        return ApiResponse::success([
            'campaign' => CampaignPresenter::toArray($campaign),
            'posts' => $posts->map(fn (Post $post): array => PostPresenter::toArray($post))->values()->all(),
        ]);
    }

    public function destroy(Request $request, string $workspacePublicId, int $campaignId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);

        // Still-pending drafts go with the campaign; anything already
        // decided or published is detached (campaign_id nulled) so no
        // approved or published work is ever deleted with it.
        Post::query()
            ->where('campaign_id', $campaign->getKey())
            ->where('status', Post::STATUS_DRAFT)
            ->whereNull('approved_at')
            ->delete();

        Post::query()
            ->where('campaign_id', $campaign->getKey())
            ->update(['campaign_id' => null]);

        $campaign->delete();

        return ApiResponse::success(['deleted' => true], 'Campaign deleted.');
    }

    /**
     * Start the auto loop (Phase 2): a draft — or a stopped campaign
     * that still has posts left — becomes `active` with the next post
     * due after one interval. Nothing publishes on start itself.
     * Restarting a completed campaign is refused: its limit was
     * reached, so a new campaign is the way to post more.
     */
    public function start(Request $request, string $workspacePublicId, int $campaignId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);

        if (!in_array($campaign->status, [Campaign::STATUS_DRAFT, Campaign::STATUS_STOPPED], true)) {
            throw ValidationException::withMessages([
                'status' => ["Only a draft or stopped campaign can be started (current status: {$campaign->status})."],
            ]);
        }

        if ($campaign->social_account_ids === []) {
            throw ValidationException::withMessages([
                'social_account_ids' => ['This campaign has no social accounts to publish to.'],
            ]);
        }

        $campaign->update([
            'status' => Campaign::STATUS_ACTIVE,
            'next_run_at' => now()->addHours((int) $campaign->interval_hours),
            'last_error' => null,
        ]);

        return ApiResponse::success(
            ['campaign' => CampaignPresenter::toArray($campaign->fresh())],
            'Auto-publishing started. The first post goes out after the first interval.',
        );
    }

    /**
     * Stop the auto loop (Phase 2): an active campaign becomes
     * `stopped` and no further post is due. Published posts stay
     * published; a stopped campaign can be started again.
     */
    public function stop(Request $request, string $workspacePublicId, int $campaignId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);

        if ($campaign->status !== Campaign::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'status' => ["Only an active campaign can be stopped (current status: {$campaign->status})."],
            ]);
        }

        $campaign->update([
            'status' => Campaign::STATUS_STOPPED,
            'next_run_at' => null,
        ]);

        return ApiResponse::success(
            ['campaign' => CampaignPresenter::toArray($campaign->fresh())],
            'Auto-publishing stopped.',
        );
    }

    public function generate(Request $request, string $workspacePublicId, int $campaignId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);

        if ($campaign->status !== Campaign::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => ["Only a draft campaign can be generated (current status: {$campaign->status})."],
            ]);
        }

        $campaign->update(['status' => Campaign::STATUS_GENERATING]);

        GenerateCampaignPostsJob::dispatch($campaign->getKey());

        return ApiResponse::success(
            ['campaign' => CampaignPresenter::toArray($campaign->fresh())],
            'Generation started.',
            202,
        );
    }

    public function approvePost(Request $request, string $workspacePublicId, int $campaignId, int $postId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);
        $post = $this->campaignPost($campaign, $postId);

        if ($post->status !== Post::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => ["Only a draft post can be approved (current status: {$post->status})."],
            ]);
        }

        $post->update(['approved_at' => now()]);

        $this->recomputeReady($campaign);

        return ApiResponse::success(
            ['post' => PostPresenter::toArray($post->fresh(['targets.socialAccount']))],
            'Post approved.',
        );
    }

    public function rejectPost(Request $request, string $workspacePublicId, int $campaignId, int $postId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);
        $post = $this->campaignPost($campaign, $postId);

        if ($post->status !== Post::STATUS_DRAFT || $post->approved_at !== null) {
            throw ValidationException::withMessages([
                'status' => ['Only an unapproved draft post can be rejected.'],
            ]);
        }

        $post->delete();

        $this->recomputeReady($campaign);

        return ApiResponse::success(['deleted' => true], 'Post rejected and removed.');
    }

    public function regeneratePost(Request $request, string $workspacePublicId, int $campaignId, int $postId): JsonResponse
    {
        $campaign = $this->workspaceCampaign($request, $workspacePublicId, $campaignId);
        $post = $this->campaignPost($campaign, $postId);

        if ($post->status !== Post::STATUS_DRAFT || $post->approved_at !== null) {
            throw ValidationException::withMessages([
                'status' => ['Only an unapproved draft post can be regenerated.'],
            ]);
        }

        // A regeneration is a fresh generation — it costs a credit.
        $this->usage->checkAiTextCredits($campaign->workspace);

        $result = $this->ai->generateText(
            $campaign->workspace,
            $request->user(),
            $campaign->subject.' (regenerated post variation '.Str::random(6).')',
            'friendly',
            'medium',
        );

        $post->update([
            'text' => $result['text'],
            'ai_generation_id' => $result['generation']->getKey(),
            'approved_at' => null,
        ]);

        return ApiResponse::success(
            ['post' => PostPresenter::toArray($post->fresh(['targets.socialAccount']))],
            'Post regenerated.',
        );
    }

    /**
     * When a campaign is awaiting approval and no unapproved draft is
     * left, every draft has been decided — the campaign is ready.
     * (A campaign whose drafts were all rejected becomes ready with
     * zero posts; there is nothing left to decide.)
     */
    private function recomputeReady(Campaign $campaign): void
    {
        $campaign->refresh();

        if ($campaign->status !== Campaign::STATUS_AWAITING_APPROVAL) {
            return;
        }

        if ($campaign->pendingPosts()->count() === 0) {
            $campaign->update(['status' => Campaign::STATUS_READY]);
        }
    }

    /** The campaign must belong to this workspace — another workspace's id is a 404. */
    private function workspaceCampaign(Request $request, string $workspacePublicId, int $campaignId): Campaign
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $campaign = Campaign::query()
            ->where('id', $campaignId)
            ->where('workspace_id', $workspace->getKey())
            ->first();

        abort_unless($campaign !== null, 404);

        return $campaign;
    }

    /** The post must belong to this campaign — otherwise a 404, never a leak. */
    private function campaignPost(Campaign $campaign, int $postId): Post
    {
        $post = Post::query()
            ->where('id', $postId)
            ->where('campaign_id', $campaign->getKey())
            ->first();

        abort_unless($post !== null, 404);

        return $post;
    }
}
