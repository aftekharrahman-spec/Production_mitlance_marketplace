<?php

namespace App\Observers;

use App\Models\Category;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\KbArticle;
use App\Models\Message;
use App\Models\Order;
use App\Models\ProjectJob;
use App\Models\Review;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Cache\MarketplaceCacheService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Automatically advances read-through cache version namespaces whenever core
 * marketplace catalog entities or per-user inbox/notification counts mutate.
 */
class MarketplaceCacheObserver
{
    public function __construct(
        private readonly MarketplaceCacheService $cache,
    ) {}

    public function saved(Model $model): void
    {
        $this->invalidateFor($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidateFor($model);
    }

    private function invalidateFor(Model $model): void
    {
        match (true) {
            $model instanceof Category => $this->cache->bumpAll(),
            $model instanceof Gig,
            $model instanceof GigPackage,
            $model instanceof GigMedia,
            $model instanceof ProjectJob,
            $model instanceof Contest,
            $model instanceof ContestBid,
            $model instanceof SellerProfile,
            $model instanceof Review,
            $model instanceof Order => $this->cache->bumpMarketplaceCatalog(),
            $model instanceof CmsPage,
            $model instanceof CmsPost,
            $model instanceof KbArticle => $this->cache->bump(MarketplaceCacheService::NS_SITEMAP),
            $model instanceof DatabaseNotification => $this->invalidateNotification($model),
            $model instanceof Message => $this->invalidateConversationMessages($model),
            $model instanceof ConversationParticipant => $this->cache->bumpUserBadges((int) $model->user_id),
            $model instanceof User => $this->handleUserMutation($model),
            default => null,
        };
    }

    private function invalidateNotification(DatabaseNotification $notification): void
    {
        if ($notification->notifiable_type === User::class && $notification->notifiable_id > 0) {
            $this->cache->bumpUserBadges($notification->notifiable_id);
        }
    }

    private function invalidateConversationMessages(Message $message): void
    {
        /** @var Conversation|null $conversation */
        $conversation = $message->conversation()->first(['id', 'participant_one_id', 'participant_two_id']);
        if (! $conversation) {
            return;
        }

        $this->cache->bumpUserBadges((int) $conversation->participant_one_id);
        $this->cache->bumpUserBadges((int) $conversation->participant_two_id);
    }

    private function handleUserMutation(User $user): void
    {
        if ($user->wasChanged(['status', 'is_staff', 'country_code', 'name', 'username', 'avatar_path'])) {
            $this->cache->bumpMarketplaceCatalog();
        }
    }
}
