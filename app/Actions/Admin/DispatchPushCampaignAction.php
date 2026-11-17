<?php

namespace App\Actions\Admin;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\PlatformSetting;
use App\Models\PushCampaign;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\AuditLogger;
use App\Services\Mail\DynamicMailConfigurator;
use App\Services\Notifications\WebPushService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

class DispatchPushCampaignAction
{
    public function __construct(
        private readonly WebPushService $webPush,
        private readonly DynamicMailConfigurator $mailConfigurator,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(PushCampaign $campaign, ?User $actor = null): PushCampaign
    {
        if (in_array($campaign->status, ['sending', 'sent', 'cancelled'], true)) {
            return $campaign;
        }

        $campaign->forceFill(['status' => 'sending'])->save();

        $channels = $campaign->channels;
        $sendPush = $channels['push'];
        $sendInApp = $channels['in_app'];
        $sendEmail = $channels['email'];

        $pushConfig = PlatformSetting::pushSettings();
        $pushAllowedGlobally = $pushConfig['enabled'] && $pushConfig['push_categories']['announcements'];
        $emailAllowedGlobally = $this->mailConfigurator->isEmailCategoryAllowed('announcements');

        $targetCount = 0;
        $deliveredCount = 0;
        $failedCount = 0;
        $inAppCount = 0;
        $emailCount = 0;

        $this->audienceQuery($campaign)
            ->orderBy('id')
            ->chunkById(100, function ($users) use (
                $campaign,
                $sendPush,
                $sendInApp,
                $sendEmail,
                $pushAllowedGlobally,
                $emailAllowedGlobally,
                $pushConfig,
                &$targetCount,
                &$deliveredCount,
                &$failedCount,
                &$inAppCount,
                &$emailCount,
            ) {
                foreach ($users as $user) {
                    /** @var User $user */
                    $targetCount++;
                    $prefs = $user->notificationPreferences();

                    if ($sendPush && $pushAllowedGlobally && $prefs['push_announcements']) {
                        $result = $this->webPush->sendToUser(
                            user: $user,
                            payload: [
                                'title' => $campaign->title,
                                'body' => $campaign->body,
                                'url' => url($campaign->action_url ?: '/dashboard'),
                                'tag' => "hirely-campaign-{$campaign->id}",
                                'icon' => $campaign->icon_url ?: $pushConfig['default_icon_url'],
                                'badge' => $pushConfig['default_badge_url'],
                                'campaign_id' => $campaign->id,
                            ],
                            urgency: $campaign->urgency,
                        );
                        $deliveredCount += $result['sent'];
                        $failedCount += $result['failed'];
                    }

                    if ($sendInApp && $prefs['in_app_announcements']) {
                        Notification::sendNow($user, new MarketplaceAlert(
                            category: 'announcements',
                            title: $campaign->title,
                            body: $campaign->body,
                            actionUrl: $campaign->action_url ?: '/dashboard',
                            actionLabel: 'View Update',
                            meta: ['campaign_id' => $campaign->id],
                        ), ['database']);
                        $inAppCount++;
                    }

                    if ($sendEmail && $emailAllowedGlobally && $prefs['email_announcements']) {
                        $user->notify(new MarketplaceAlert(
                            category: 'announcements',
                            title: $campaign->title,
                            body: $campaign->body,
                            actionUrl: $campaign->action_url ?: '/dashboard',
                            actionLabel: 'View Update',
                            meta: ['campaign_id' => $campaign->id],
                            forcedChannels: ['mail'],
                        ));
                        $emailCount++;
                    }
                }
            });

        $finalStatus = match (true) {
            $sendPush && ! $sendInApp && ! $sendEmail && $deliveredCount === 0 && $failedCount > 0 => 'failed',
            $failedCount > 0 => 'partial',
            default => 'sent',
        };

        $campaign->forceFill([
            'status' => $finalStatus,
            'sent_at' => CarbonImmutable::now(),
            'target_count' => $targetCount,
            'delivered_count' => $deliveredCount,
            'failed_count' => $failedCount,
            'in_app_count' => $inAppCount,
            'email_count' => $emailCount,
        ])->save();

        if ($actor) {
            $this->audit->log(
                action: 'push_campaign.dispatched',
                summary: "Dispatched campaign \"{$campaign->title}\" ({$finalStatus})",
                actor: $actor,
                auditable: $campaign,
                metadata: [
                    'target_count' => $targetCount,
                    'delivered_count' => $deliveredCount,
                    'failed_count' => $failedCount,
                    'in_app_count' => $inAppCount,
                    'email_count' => $emailCount,
                ],
            );
        }

        return $campaign->fresh() ?? $campaign;
    }

    /**
     * @return Builder<User>
     */
    public function audienceQuery(PushCampaign $campaign): Builder
    {
        $base = User::query()->where('status', UserStatus::Active->value);

        return match ($campaign->audience_type) {
            'all_subscribed' => $base->whereHas('pushSubscriptions', fn (Builder $q) => $q->where('is_active', true)),
            'buyers' => $base
                ->where('is_staff', false)
                ->whereDoesntHave('roles', fn (Builder $q) => $q->where('name', Role::Seller->value)),
            'sellers' => $base
                ->where('is_staff', false)
                ->whereHas('roles', fn (Builder $q) => $q->where('name', Role::Seller->value)),
            'staff' => $base->where('is_staff', true),
            'specific_users' => $this->specificUsersQuery($base, $campaign),
            default => $base->whereRaw('1 = 0'),
        };
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function specificUsersQuery(Builder $query, PushCampaign $campaign): Builder
    {
        $rawIds = $campaign->audience_filter['user_ids'] ?? [];
        $ids = is_array($rawIds) ? array_values(array_filter(array_map('intval', $rawIds), fn (int $id) => $id > 0)) : [];

        return $ids !== [] ? $query->whereIn('id', $ids) : $query->whereRaw('1 = 0');
    }
}
