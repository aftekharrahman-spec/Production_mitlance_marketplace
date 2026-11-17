<?php

namespace App\Presenters;

use App\Enums\OrderRequestStatus;
use App\Enums\OrderStatus;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\OrderCancellationRequest;
use App\Models\OrderDelivery;
use App\Models\OrderEvent;
use App\Models\OrderExtensionRequest;
use App\Models\OrderRequirementAnswer;
use App\Models\OrderRevision;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class OrderPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Order $order, User $viewer): array
    {
        $isBuyer = $order->buyer_id === $viewer->id;
        $counterparty = $isBuyer ? $order->seller : $order->buyer;
        $cover = $order->gig?->media->first();

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'gig_title' => $order->gig_title,
            'gig_slug' => $order->gig->slug,
            'cover_url' => $cover?->url,
            'package_tier' => $order->package_tier->value,
            'package_name' => $order->package_name,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'is_buyer' => $isBuyer,
            'counterparty' => [
                'name' => $counterparty->name,
                'username' => $counterparty->username,
                'avatar' => $counterparty->avatar,
            ],
            'subtotal_cents' => $order->subtotal_cents,
            'total_cents' => $order->total_cents,
            'seller_net_cents' => $order->seller_net_cents,
            'delivery_days' => $order->delivery_days,
            'due_at' => $order->due_at?->toIso8601String(),
            'auto_complete_at' => $order->auto_complete_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /**
     * Full Order Workspace payload (all relations must be eager-loaded cleanly).
     *
     * @return array<string, mixed>
     */
    public static function workspace(Order $order, User $viewer): array
    {
        $isBuyer = $order->buyer_id === $viewer->id;
        $isSeller = $order->seller_id === $viewer->id;
        $cover = $order->gig?->media->first();

        /** @var Dispute|null $dispute */
        $dispute = $order->dispute;

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'is_active' => $order->status->isActive(),
            'is_terminal' => $order->status->isTerminal(),
            'role' => $isBuyer ? 'buyer' : ($isSeller ? 'seller' : 'staff'),
            'gig' => [
                'id' => $order->gig_id,
                'title' => $order->gig_title,
                'slug' => $order->gig->slug,
                'seller_username' => $order->seller->username,
                'cover_url' => $cover?->url,
            ],
            'buyer' => [
                'id' => $order->buyer_id,
                'name' => $order->buyer->name,
                'username' => $order->buyer->username,
                'avatar' => $order->buyer->avatar,
                'country_code' => $order->buyer->country_code,
            ],
            'seller' => [
                'id' => $order->seller_id,
                'name' => $order->seller->name,
                'username' => $order->seller->username,
                'avatar' => $order->seller->avatar,
                'country_code' => $order->seller->country_code,
            ],
            'package' => [
                'tier' => $order->package_tier->value,
                'name' => $order->package_name,
                'description' => $order->package_description,
                'delivery_days' => $order->delivery_days,
                'extra_days' => $order->extra_days,
                'revisions_allowed' => $order->revisions_allowed,
                'revisions_used' => $order->revisions_used,
                'has_remaining_revisions' => $order->hasRemainingRevisions(),
            ],
            'financials' => [
                'unit_price_cents' => $order->unit_price_cents,
                'extras_cents' => $order->extras_cents,
                'subtotal_cents' => $order->subtotal_cents,
                'buyer_fee_cents' => $order->buyer_fee_cents,
                'seller_commission_cents' => $order->seller_commission_cents,
                'seller_net_cents' => $order->seller_net_cents,
                'total_cents' => $order->total_cents,
                'currency' => $order->currency,
                'payment_status' => $order->latestPayment?->status->value,
                'payment_status_label' => $order->latestPayment?->status->label(),
                'gateway' => $order->latestPayment?->gateway,
                'invoice_id' => $order->latestPayment?->invoice?->id,
                'invoice_number' => $order->latestPayment?->invoice?->invoice_number,
            ],
            'extras_snapshot' => $order->extras_snapshot ?? [],
            'requirements_snapshot' => $order->requirements_snapshot ?? [],
            'requirement_answers' => $order->requirementAnswers->map(fn (OrderRequirementAnswer $ans) => [
                'id' => $ans->id,
                'question' => $ans->question,
                'type' => $ans->type,
                'answer_text' => $ans->answer_text,
                'answer_json' => $ans->answer_json,
                'file_name' => $ans->file_original_name,
                'file_size_bytes' => $ans->file_size_bytes,
                'download_url' => $ans->file_path
                    ? route($viewer->isStaff() ? 'support.orders.requirements.download' : 'orders.requirements.download', ['order' => $order->id, 'answer' => $ans->id])
                    : null,
            ])->values()->all(),
            'deliveries' => $order->deliveries->map(fn (OrderDelivery $delivery) => [
                'id' => $delivery->id,
                'version' => $delivery->version,
                'message' => $delivery->message,
                'is_final' => $delivery->is_final,
                'created_at' => $delivery->created_at?->toIso8601String(),
                'files' => collect($delivery->files ?? [])->map(fn (array $f, int $idx) => [
                    'original_name' => $f['original_name'],
                    'size_bytes' => $f['size_bytes'],
                    'mime_type' => $f['mime_type'],
                    'download_url' => route($viewer->isStaff() ? 'support.orders.deliveries.download' : 'orders.deliveries.download', [
                        'order' => $order->id,
                        'delivery' => $delivery->id,
                        'index' => $idx,
                    ]),
                ])->values()->all(),
            ])->values()->all(),
            'revisions' => $order->revisions->map(fn (OrderRevision $rev) => [
                'id' => $rev->id,
                'reason' => $rev->reason,
                'created_at' => $rev->created_at?->toIso8601String(),
            ])->values()->all(),
            'extension_requests' => $order->extensionRequests->map(fn (OrderExtensionRequest $ext) => [
                'id' => $ext->id,
                'extra_days' => $ext->extra_days,
                'reason' => $ext->reason,
                'status' => $ext->status->value,
                'is_pending' => $ext->status === OrderRequestStatus::Pending,
                'created_at' => $ext->created_at?->toIso8601String(),
            ])->values()->all(),
            'cancellation_requests' => $order->cancellationRequests->map(fn (OrderCancellationRequest $cancel) => [
                'id' => $cancel->id,
                'requested_by' => $cancel->requested_by,
                'requester_name' => $cancel->requested_by === $order->buyer_id ? $order->buyer->name : $order->seller->name,
                'reason' => $cancel->reason,
                'status' => $cancel->status->value,
                'is_pending' => $cancel->status === OrderRequestStatus::Pending,
                'can_respond' => $cancel->status === OrderRequestStatus::Pending
                    && Gate::forUser($viewer)->allows('respondCancellation', [$order, $cancel]),
                'created_at' => $cancel->created_at?->toIso8601String(),
            ])->values()->all(),
            'events' => $order->events->map(fn (OrderEvent $ev) => [
                'id' => $ev->id,
                'type' => $ev->type,
                'summary' => $ev->summary,
                'actor_name' => $ev->actor?->name,
                'created_at' => $ev->created_at?->toIso8601String(),
            ])->values()->all(),
            'dates' => [
                'paid_at' => $order->paid_at?->toIso8601String(),
                'requirements_submitted_at' => $order->requirements_submitted_at?->toIso8601String(),
                'started_at' => $order->started_at?->toIso8601String(),
                'due_at' => $order->due_at?->toIso8601String(),
                'delivered_at' => $order->delivered_at?->toIso8601String(),
                'auto_complete_at' => $order->auto_complete_at?->toIso8601String(),
                'completed_at' => $order->completed_at?->toIso8601String(),
                'cancelled_at' => $order->cancelled_at?->toIso8601String(),
                'created_at' => $order->created_at?->toIso8601String(),
            ],
            'cancellation_reason' => $order->cancellation_reason,
            'dispute' => $dispute !== null ? [
                'id' => $dispute->id,
                'dispute_number' => $dispute->dispute_number,
                'status' => $dispute->status->value,
                'status_label' => $dispute->status->label(),
            ] : null,
            'reviews' => $order->reviews->map(fn (Review $r) => [
                'id' => $r->id,
                'reviewer_id' => $r->reviewer_id,
                'reviewer_name' => $r->reviewer->name,
                'reviewer_role' => $r->reviewer_role,
                'overall_rating' => $r->overall_rating,
                'rating_communication' => $r->rating_communication,
                'rating_quality' => $r->rating_quality,
                'rating_value' => $r->rating_value,
                'comment' => $r->comment,
                'reply' => $r->reply,
                'can_reply' => Gate::forUser($viewer)->allows('reply', $r),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values()->all(),
            'abilities' => [
                'can_pay' => Gate::forUser($viewer)->allows('pay', $order),
                'can_cancel_unpaid' => Gate::forUser($viewer)->allows('cancelUnpaid', $order),
                'can_submit_requirements' => Gate::forUser($viewer)->allows('submitRequirements', $order),
                'can_deliver' => Gate::forUser($viewer)->allows('deliver', $order),
                'can_accept' => Gate::forUser($viewer)->allows('acceptDelivery', $order),
                'can_request_revision' => Gate::forUser($viewer)->allows('requestRevision', $order) && $order->hasRemainingRevisions(),
                'can_request_extension' => Gate::forUser($viewer)->allows('requestExtension', $order),
                'can_request_cancellation' => Gate::forUser($viewer)->allows('requestCancellation', $order)
                    && $order->status !== OrderStatus::Delivered,
                'can_review' => $order->status === OrderStatus::Completed
                    && ($isBuyer || $isSeller)
                    && ! $order->reviews->contains('reviewer_id', $viewer->id),
                'can_open_dispute' => $order->status->isActive()
                    && ($isBuyer || $isSeller)
                    && $dispute === null,
            ],
        ];
    }
}
