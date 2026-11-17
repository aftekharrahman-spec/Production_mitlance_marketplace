<?php

namespace App\Http\Controllers\Support;

use App\Actions\Disputes\ResolveDisputeAction;
use App\Enums\DisputeResolution;
use App\Enums\DisputeStatus;
use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DisputeModerationController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $staff */
        $staff = $request->user();
        abort_unless($staff->can('disputes.mediate') || $staff->can('disputes.resolve'), 403);

        $statusFilter = $request->string('status', 'active')->toString();

        $disputes = Dispute::query()
            ->when($statusFilter === 'active', fn ($q) => $q->whereIn('status', [
                DisputeStatus::Open->value,
                DisputeStatus::UnderReview->value,
                DisputeStatus::Escalated->value,
            ]))
            ->when(
                in_array($statusFilter, ['open', 'under_review', 'escalated', 'resolved', 'closed'], true),
                fn ($q) => $q->where('status', $statusFilter),
            )
            ->with([
                'buyer:id,name,username',
                'seller:id,name,username',
                'assignedAgent:id,name',
                'order:id,order_number',
                'contract:id,contract_number',
            ])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('support/disputes', [
            'statusFilter' => $statusFilter,
            'summary' => [
                'open_count' => Dispute::query()->whereIn('status', [DisputeStatus::Open->value, DisputeStatus::UnderReview->value])->count(),
                'escalated_count' => Dispute::query()->where('status', DisputeStatus::Escalated->value)->count(),
                'resolved_count' => Dispute::query()->where('status', DisputeStatus::Resolved->value)->count(),
                'escrow_disputed_cents' => (int) Dispute::query()->whereIn('status', [
                    DisputeStatus::Open->value,
                    DisputeStatus::UnderReview->value,
                    DisputeStatus::Escalated->value,
                ])->sum('escrow_amount_cents'),
            ],
            'disputes' => collect($disputes->items())->map(fn (Dispute $d) => [
                'id' => $d->id,
                'dispute_number' => $d->dispute_number,
                'status' => $d->status->value,
                'status_label' => $d->status->label(),
                'reason_category' => $d->reason_category,
                'summary' => $d->summary,
                'escrow_amount_cents' => $d->escrow_amount_cents,
                'resolution_label' => $d->resolution_type?->label(),
                'target_label' => $d->order !== null
                    ? "Order {$d->order->order_number}"
                    : ($d->contract !== null ? "Contract {$d->contract->contract_number}" : 'Case'),
                'buyer_name' => $d->buyer->name,
                'seller_name' => $d->seller->name,
                'assigned_agent_name' => $d->assignedAgent?->name,
                'created_at' => $d->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $disputes->currentPage(),
                'last_page' => $disputes->lastPage(),
                'total' => $disputes->total(),
                'prev_url' => $disputes->previousPageUrl(),
                'next_url' => $disputes->nextPageUrl(),
            ],
        ]);
    }

    public function claim(Request $request, Dispute $dispute): RedirectResponse
    {
        Gate::authorize('mediate', $dispute);

        /** @var User $staff */
        $staff = $request->user();

        $dispute->forceFill([
            'assigned_agent_id' => $staff->id,
            'status' => $dispute->status === DisputeStatus::Open ? DisputeStatus::UnderReview : $dispute->status,
        ])->save();

        return back()->with('success', __("Assigned {$dispute->dispute_number} to your moderation queue."));
    }

    public function escalate(Request $request, Dispute $dispute): RedirectResponse
    {
        Gate::authorize('mediate', $dispute);

        $data = $request->validate([
            'note' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        /** @var User $staff */
        $staff = $request->user();

        $dispute->forceFill([
            'status' => DisputeStatus::Escalated,
            'assigned_agent_id' => $dispute->assigned_agent_id ?? $staff->id,
            'escalated_by' => $staff->id,
            'escalated_at' => CarbonImmutable::now(),
        ])->save();

        $dispute->evidence()->create([
            'user_id' => $staff->id,
            'author_role' => 'support',
            'is_internal_note' => true,
            'body' => 'Escalated to Admin: '.trim((string) $data['note']),
        ]);

        foreach ([$dispute->buyer_id, $dispute->seller_id] as $id) {
            User::query()->find($id)?->notify(new MarketplaceAlert(
                category: 'orders',
                title: "Dispute Escalated ({$dispute->dispute_number})",
                body: 'Support escalated your dispute to a Senior Admin for binding settlement review.',
                actionUrl: route('disputes.show', $dispute->id, absolute: false),
                actionLabel: 'View Case',
                meta: ['dispute_id' => $dispute->id],
            ));
        }

        return back()->with('success', __("Dispute {$dispute->dispute_number} escalated to Admin."));
    }

    public function resolve(Request $request, Dispute $dispute, ResolveDisputeAction $action): RedirectResponse
    {
        Gate::authorize('resolve', $dispute);

        $data = $request->validate([
            'resolution_type' => ['required', Rule::in(['release_to_seller', 'full_refund', 'partial_split'])],
            'resolution_note' => ['required', 'string', 'min:10', 'max:2000'],
            'buyer_refund_dollars' => ['nullable', 'numeric', 'min:1'],
        ]);

        /** @var User $resolver */
        $resolver = $request->user();

        $resolution = DisputeResolution::from((string) $data['resolution_type']);
        $refundCents = isset($data['buyer_refund_dollars'])
            ? (int) round(((float) $data['buyer_refund_dollars']) * 100)
            : null;

        $action->execute(
            dispute: $dispute,
            resolver: $resolver,
            resolution: $resolution,
            resolutionNote: (string) $data['resolution_note'],
            buyerRefundCents: $refundCents,
        );

        return back()->with('success', __("Dispute {$dispute->dispute_number} settled cleanly."));
    }
}
