<?php

namespace App\Actions\Reviews;

use App\Enums\ContractStatus;
use App\Enums\OrderStatus;
use App\Models\Contract;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\Reputation\SellerLevelEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitReviewAction
{
    public function __construct(
        private readonly SellerLevelEngine $levelEngine,
    ) {}

    public function forOrder(
        Order $order,
        User $reviewer,
        int $communication,
        int $quality,
        int $value,
        string $comment,
    ): Review {
        if ($order->status !== OrderStatus::Completed) {
            throw ValidationException::withMessages([
                'review' => __('Reviews can only be submitted after an order is completed.'),
            ]);
        }

        $isBuyer = $order->buyer_id === $reviewer->id;
        $isSeller = $order->seller_id === $reviewer->id;
        if (! $isBuyer && ! $isSeller) {
            throw ValidationException::withMessages([
                'review' => __('You are not a participant on this order.'),
            ]);
        }

        if (Review::query()->where('order_id', $order->id)->where('reviewer_id', $reviewer->id)->exists()) {
            throw ValidationException::withMessages([
                'review' => __('You have already submitted a review for this order.'),
            ]);
        }

        $revieweeId = $isBuyer ? $order->seller_id : $order->buyer_id;
        $role = $isBuyer ? 'buyer' : 'seller';
        $overall = round(($communication + $quality + $value) / 3, 2);

        /** @var Review $review */
        $review = DB::transaction(function () use ($order, $reviewer, $revieweeId, $role, $communication, $quality, $value, $overall, $comment) {
            return Review::query()->create([
                'order_id' => $order->id,
                'gig_id' => $order->gig_id,
                'reviewer_id' => $reviewer->id,
                'reviewee_id' => $revieweeId,
                'reviewer_role' => $role,
                'rating_communication' => $communication,
                'rating_quality' => $quality,
                'rating_value' => $value,
                'overall_rating' => $overall,
                'comment' => trim($comment),
                'is_public' => true,
            ]);
        });

        $this->afterPublish($review, route('orders.show', $order, absolute: false));

        return $review;
    }

    public function forContract(
        Contract $contract,
        User $reviewer,
        int $communication,
        int $quality,
        int $value,
        string $comment,
    ): Review {
        if (! in_array($contract->status, [ContractStatus::Completed, ContractStatus::Ended], true)) {
            throw ValidationException::withMessages([
                'review' => __('Reviews can only be submitted once a contract has completed or ended.'),
            ]);
        }

        $isBuyer = $contract->buyer_id === $reviewer->id;
        $isSeller = $contract->seller_id === $reviewer->id;
        if (! $isBuyer && ! $isSeller) {
            throw ValidationException::withMessages([
                'review' => __('You are not a participant on this contract.'),
            ]);
        }

        if (Review::query()->where('contract_id', $contract->id)->where('reviewer_id', $reviewer->id)->exists()) {
            throw ValidationException::withMessages([
                'review' => __('You have already submitted a review for this contract.'),
            ]);
        }

        $revieweeId = $isBuyer ? $contract->seller_id : $contract->buyer_id;
        $role = $isBuyer ? 'buyer' : 'seller';
        $overall = round(($communication + $quality + $value) / 3, 2);

        /** @var Review $review */
        $review = DB::transaction(function () use ($contract, $reviewer, $revieweeId, $role, $communication, $quality, $value, $overall, $comment) {
            return Review::query()->create([
                'contract_id' => $contract->id,
                'reviewer_id' => $reviewer->id,
                'reviewee_id' => $revieweeId,
                'reviewer_role' => $role,
                'rating_communication' => $communication,
                'rating_quality' => $quality,
                'rating_value' => $value,
                'overall_rating' => $overall,
                'comment' => trim($comment),
                'is_public' => true,
            ]);
        });

        $this->afterPublish($review, route('contracts.show', $contract, absolute: false));

        return $review;
    }

    private function afterPublish(Review $review, string $actionUrl): void
    {
        /** @var User|null $reviewee */
        $reviewee = User::query()->find($review->reviewee_id);

        if ($reviewee !== null) {
            if ($review->reviewer_role === 'buyer') {
                $this->levelEngine->evaluateSeller($reviewee);
            }

            $reviewee->notify(new MarketplaceAlert(
                category: 'orders',
                title: 'New '.number_format($review->overall_rating, 1).'-Star Review Received',
                body: 'Someone left public feedback on your recent engagement.',
                actionUrl: $review->reviewer_role === 'buyer' ? route('seller.reviews.index', absolute: false) : $actionUrl,
                actionLabel: 'Read Review',
                meta: ['review_id' => $review->id],
            ));
        }
    }
}
