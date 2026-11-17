<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Reviews\SubmitReviewAction;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\Reputation\SellerLevelEngine;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function sellerIndex(Request $request, SellerLevelEngine $levelEngine): Response
    {
        /** @var User $seller */
        $seller = $request->user();

        $reviews = $seller->reviewsReceived()
            ->where('is_public', true)
            ->with([
                'reviewer:id,name,username,avatar_path,country_code',
                'gig:id,title,slug',
                'order:id,order_number',
                'contract:id,contract_number,title',
            ])
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('seller/reviews', [
            'levelProgress' => $levelEngine->progressBreakdown($seller),
            'reviews' => collect($reviews->items())->map(fn (Review $r) => [
                'id' => $r->id,
                'reviewer' => [
                    'name' => $r->reviewer->name,
                    'username' => $r->reviewer->username,
                    'avatar' => $r->reviewer->avatar,
                    'country_code' => $r->reviewer->country_code,
                ],
                'context_label' => $r->order !== null
                    ? "Order {$r->order->order_number}"
                    : ($r->contract !== null ? "Contract {$r->contract->contract_number}" : 'Engagement'),
                'gig_title' => $r->gig !== null ? $r->gig->title : $r->contract?->title,
                'rating_communication' => $r->rating_communication,
                'rating_quality' => $r->rating_quality,
                'rating_value' => $r->rating_value,
                'overall_rating' => $r->overall_rating,
                'comment' => $r->comment,
                'reply' => $r->reply,
                'replied_at' => $r->replied_at?->toIso8601String(),
                'can_reply' => Gate::forUser($seller)->allows('reply', $r),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'total' => $reviews->total(),
                'prev_url' => $reviews->previousPageUrl(),
                'next_url' => $reviews->nextPageUrl(),
            ],
        ]);
    }

    public function storeForOrder(Request $request, Order $order, SubmitReviewAction $action): RedirectResponse
    {
        $data = $request->validate([
            'rating_communication' => ['required', 'integer', 'min:1', 'max:5'],
            'rating_quality' => ['required', 'integer', 'min:1', 'max:5'],
            'rating_value' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        /** @var User $reviewer */
        $reviewer = $request->user();

        $action->forOrder(
            order: $order,
            reviewer: $reviewer,
            communication: (int) $data['rating_communication'],
            quality: (int) $data['rating_quality'],
            value: (int) $data['rating_value'],
            comment: (string) $data['comment'],
        );

        return back()->with('success', __('Thank you! Your review has been published.'));
    }

    public function storeForContract(Request $request, Contract $contract, SubmitReviewAction $action): RedirectResponse
    {
        $data = $request->validate([
            'rating_communication' => ['required', 'integer', 'min:1', 'max:5'],
            'rating_quality' => ['required', 'integer', 'min:1', 'max:5'],
            'rating_value' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        /** @var User $reviewer */
        $reviewer = $request->user();

        $action->forContract(
            contract: $contract,
            reviewer: $reviewer,
            communication: (int) $data['rating_communication'],
            quality: (int) $data['rating_quality'],
            value: (int) $data['rating_value'],
            comment: (string) $data['comment'],
        );

        return back()->with('success', __('Thank you! Your contract review has been published.'));
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        Gate::authorize('reply', $review);

        $data = $request->validate([
            'reply' => ['required', 'string', 'min:5', 'max:1500'],
        ]);

        $review->forceFill([
            'reply' => trim((string) $data['reply']),
            'replied_at' => CarbonImmutable::now(),
        ])->save();

        /** @var User|null $reviewer */
        $reviewer = User::query()->find($review->reviewer_id);
        $reviewer?->notify(new MarketplaceAlert(
            category: 'orders',
            title: 'Public Reply on Your Review',
            body: 'The recipient posted a public response to your feedback.',
            actionUrl: route('dashboard', absolute: false),
            actionLabel: 'View Dashboard',
            meta: ['review_id' => $review->id],
        ));

        return back()->with('success', __('Public reply published cleanly.'));
    }
}
