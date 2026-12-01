<?php

namespace App\Jobs;

use App\Domain\Social\Exceptions\PublishFailedException;
use App\Domain\Social\Exceptions\PublishNotSupportedException;
use App\Domain\Social\SocialProviderFactory;
use App\Models\Post;
use App\Models\PostTarget;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Publishes one post to all its claimed targets (Module 10).
 *
 * NO DUPLICATE POSTS: the job claims work BEFORE publishing, inside
 * a transaction — the post (scheduled/queued/failed/partial →
 * publishing) and each claimable target (pending/queued/failed →
 * publishing) are locked with lockForUpdate first. A second worker
 * or a second dispatch therefore finds nothing claimable and returns
 * without calling any provider. Retry only ever touches targets with
 * status failed (via the claimable set, which excludes published).
 *
 * EDGE (future work — reconcile step): if a provider call succeeds
 * but the response is lost (timeout after the post went live), the
 * target stays `publishing` and is never retried automatically, so
 * the provider post exists but we hold no id for it. A reconcile
 * command that re-checks `publishing` targets is future work.
 */
final class PublishPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** Backoff between attempts: 60s, 5m, 15m. */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly int $postId,
    ) {}

    public function handle(): void
    {
        // -- claim -------------------------------------------------------
        $claimed = DB::transaction(function (): ?array {
            $post = Post::query()->whereKey($this->postId)->lockForUpdate()->first();

            if ($post === null) {
                return null;
            }

            // Already claimed by another worker, or in a terminal state.
            if (!in_array($post->status, [
                Post::STATUS_SCHEDULED,
                Post::STATUS_QUEUED,
                Post::STATUS_FAILED,
                Post::STATUS_PARTIAL,
            ], true)) {
                return null;
            }

            $targets = PostTarget::query()
                ->where('post_id', $post->getKey())
                ->whereIn('status', PostTarget::CLAIMABLE_STATUSES)
                ->lockForUpdate()
                ->get();

            if ($targets->isEmpty()) {
                return null;
            }

            $post->update(['status' => Post::STATUS_PUBLISHING]);

            // More than one image: only the first is published to
            // Facebook for now (multi-photo is future work). Record it
            // on the post so the composer can tell the user.
            if (count($post->images()) > 1) {
                $post->update([
                    'publish_note' => 'Only the first image was published; multi-photo posts are not supported yet.',
                ]);
            }

            foreach ($targets as $target) {
                $target->update(['status' => PostTarget::STATUS_PUBLISHING]);
            }

            return [$post, $targets];
        });

        if ($claimed === null) {
            return;
        }

        /** @var Post $post */
        [$post, $targets] = $claimed;

        // -- publish each claimed target --------------------------------
        foreach ($targets as $target) {
            $this->publishTarget($post, $target);
        }

        // -- roll the post status up -------------------------------------
        $fresh = $post->fresh(['targets']);
        $statuses = $fresh->targets->pluck('status')->all();

        $published = count(array_filter($statuses, fn ($s): bool => $s === PostTarget::STATUS_PUBLISHED));
        $failed = count(array_filter($statuses, fn ($s): bool => $s === PostTarget::STATUS_FAILED));

        $fresh->update([
            'status' => match (true) {
                $published > 0 && $failed === 0 => Post::STATUS_PUBLISHED,
                $published > 0 && $failed > 0 => Post::STATUS_PARTIAL,
                default => Post::STATUS_FAILED,
            },
            'published_at' => $published > 0 ? ($fresh->published_at ?? now()) : $fresh->published_at,
        ]);
    }

    private function publishTarget(Post $post, PostTarget $target): void
    {
        $account = $target->socialAccount()->first();

        if ($account === null) {
            $target->update([
                'status' => PostTarget::STATUS_FAILED,
                'error' => 'The social account no longer exists.',
            ]);

            return;
        }

        try {
            $driver = SocialProviderFactory::make($account->provider);

            if ($driver === null) {
                throw PublishNotSupportedException::forProvider($account->provider);
            }

            $result = $driver->publish($account, $post);

            $target->update([
                'status' => PostTarget::STATUS_PUBLISHED,
                'provider_post_id' => $result->providerPostId,
                'provider_post_url' => $result->providerPostUrl,
                'error' => null,
                'published_at' => now(),
            ]);
        } catch (PublishNotSupportedException $e) {
            $target->update([
                'status' => PostTarget::STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);
        } catch (PublishFailedException $e) {
            $target->update([
                'status' => PostTarget::STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);

            // An expired token also marks the account itself, so the
            // accounts list shows it as expired and the user reconnects.
            if ($e->isTokenExpired) {
                $account->update([
                    'status' => 'expired',
                    'last_error' => $e->getMessage(),
                ]);
            }
        } catch (Throwable) {
            // Never leak an exception message (it may carry a provider
            // body) into the stored error.
            $target->update([
                'status' => PostTarget::STATUS_FAILED,
                'error' => 'Publishing failed. Please try again.',
            ]);
        }
    }
}
