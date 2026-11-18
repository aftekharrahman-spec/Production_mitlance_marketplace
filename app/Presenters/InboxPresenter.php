<?php

namespace App\Presenters;

use App\Enums\CustomOfferStatus;
use App\Models\Conversation;
use App\Models\CustomOffer;
use App\Models\Gig;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class InboxPresenter
{
    /**
     * @param  array<int, int>  $unreadCounts
     * @return array<string, mixed>
     */
    public static function threadSummary(Conversation $conv, User $viewer, array $unreadCounts = []): array
    {
        $other = $conv->participant_one_id === $viewer->id ? $conv->participantTwo : $conv->participantOne;
        /** @var Message|null $latest */
        $latest = $conv->latestMessage;
        /** @var Gig|null $contextGig */
        $contextGig = $conv->contextGig;

        $preview = match (true) {
            $latest === null => 'No messages yet',
            $latest->type->value === 'custom_offer' => 'Sent a Custom Offer',
            $latest->body !== null && $latest->body !== '' => Str::limit($latest->body, 75),
            is_array($latest->attachments) && count($latest->attachments) > 0 => 'Sent an attachment',
            default => 'Message',
        };

        return [
            'id' => $conv->id,
            'other_user' => [
                'id' => $other->id,
                'name' => $other->name,
                'username' => $other->username,
                'avatar' => $other->avatar,
                'is_online' => $other->isOnline(),
                'headline' => $other->headline,
            ],
            'context_gig' => $contextGig !== null ? [
                'id' => $contextGig->id,
                'title' => $contextGig->title,
                'slug' => $contextGig->slug,
            ] : null,
            'last_message_preview' => $preview,
            'last_message_at' => $conv->last_message_at?->toIso8601String(),
            'unread_count' => $unreadCounts[$conv->id] ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function message(Message $msg, User $viewer): array
    {
        /** @var CustomOffer|null $offer */
        $offer = $msg->customOffer;

        return [
            'id' => $msg->id,
            'conversation_id' => $msg->conversation_id,
            'sender_id' => $msg->sender_id,
            'is_mine' => $msg->sender_id === $viewer->id,
            'sender_name' => $msg->sender->name,
            'sender_avatar' => $msg->sender->avatar,
            'type' => $msg->type->value,
            'body' => $msg->body,
            'is_flagged' => $msg->is_flagged,
            'flag_reasons' => $msg->flag_reasons ?? [],
            'created_at' => $msg->created_at?->toIso8601String(),
            'attachments' => collect($msg->attachments ?? [])->map(fn (array $f, int $idx) => [
                'original_name' => $f['original_name'],
                'size_bytes' => $f['size_bytes'],
                'human_size' => self::formatBytes((int) $f['size_bytes']),
                'mime_type' => $f['mime_type'],
                'kind' => self::classifyAttachmentKind((string) $f['mime_type'], (string) $f['original_name']),
                'preview_url' => route('inbox.attachments.preview', [
                    'conversation' => $msg->conversation_id,
                    'message' => $msg->id,
                    'index' => $idx,
                ]),
                'download_url' => route('inbox.attachments.download', [
                    'conversation' => $msg->conversation_id,
                    'message' => $msg->id,
                    'index' => $idx,
                ]),
            ])->values()->all(),
            'custom_offer' => $offer !== null ? self::offerPayload($offer, $viewer) : null,
        ];
    }

    public static function classifyAttachmentKind(string $mimeType, string $filename): string
    {
        $mime = strtolower(trim($mimeType));
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'avif', 'svg'], true)) {
            return 'image';
        }

        if (str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'], true)) {
            return 'video';
        }

        if (str_starts_with($mime, 'audio/') || in_array($ext, ['mp3', 'wav', 'ogg', 'm4a', 'aac'], true)) {
            return 'audio';
        }

        if ($mime === 'application/pdf' || $ext === 'pdf') {
            return 'pdf';
        }

        if (in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz'], true)) {
            return 'archive';
        }

        return 'document';
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 2).' MB';
    }

    /**
     * @return array<string, mixed>
     */
    private static function offerPayload(CustomOffer $offer, User $viewer): array
    {
        $expired = $offer->isExpired();
        $effectiveStatus = ($offer->status === CustomOfferStatus::Pending && $expired)
            ? CustomOfferStatus::Expired
            : $offer->status;

        $isPending = $effectiveStatus === CustomOfferStatus::Pending;

        return [
            'id' => $offer->id,
            'title' => $offer->title,
            'description' => $offer->description,
            'price_cents' => $offer->price_cents,
            'delivery_days' => $offer->delivery_days,
            'revisions' => $offer->revisions,
            'status' => $effectiveStatus->value,
            'status_label' => $effectiveStatus->label(),
            'expires_at' => $offer->expires_at?->toIso8601String(),
            'gig_id' => $offer->gig_id,
            'gig_title' => $offer->gig->title,
            'order_id' => $offer->order_id,
            'can_accept' => $isPending && Gate::forUser($viewer)->allows('accept', $offer),
            'can_decline' => $isPending && Gate::forUser($viewer)->allows('decline', $offer),
            'can_withdraw' => $isPending && Gate::forUser($viewer)->allows('withdraw', $offer),
        ];
    }
}
