<?php

namespace App\Actions\Contracts;

use App\Enums\ContractStatus;
use App\Enums\MilestoneStatus;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveMilestoneAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    public function execute(Contract $contract, ContractMilestone $milestone, User $buyer): ContractMilestone
    {
        /** @var ContractMilestone $approved */
        $approved = DB::transaction(function () use ($contract, $milestone) {
            /** @var Contract $lockedContract */
            $lockedContract = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

            if ($lockedContract->status !== ContractStatus::Active) {
                throw ValidationException::withMessages([
                    'milestone' => __('Milestones cannot be modified while a contract is disputed or closed.'),
                ]);
            }

            /** @var ContractMilestone $lockedMilestone */
            $lockedMilestone = ContractMilestone::query()
                ->where('contract_id', $lockedContract->id)
                ->whereKey($milestone->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMilestone->status !== MilestoneStatus::Submitted) {
                throw ValidationException::withMessages([
                    'milestone' => __('Milestone must have submitted deliverables before it can be approved.'),
                ]);
            }

            $lockedMilestone->forceFill([
                'status' => MilestoneStatus::Approved,
                'approved_at' => CarbonImmutable::now(),
            ])->save();

            $this->ledger->releaseContractEscrowToSeller(
                contract: $lockedContract,
                sellerNetCents: $lockedMilestone->seller_net_cents,
                buyerFeeCents: $lockedMilestone->buyer_fee_cents,
                sellerCommissionCents: $lockedMilestone->seller_commission_cents,
                label: $lockedMilestone->title,
                refKey: "milestone_{$lockedMilestone->id}",
            );

            SellerProfile::query()->where('user_id', $lockedContract->seller_id)->increment('completed_orders_count');

            $hasUnapproved = $lockedContract->milestones()
                ->whereNotIn('status', [MilestoneStatus::Approved->value, MilestoneStatus::Refunded->value])
                ->exists();

            if (! $hasUnapproved) {
                $lockedContract->forceFill([
                    'status' => ContractStatus::Completed,
                    'completed_at' => CarbonImmutable::now(),
                ])->save();
            }

            return $lockedMilestone;
        });

        $seller = User::query()->find($contract->seller_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Milestone Approved ({$contract->contract_number})",
            body: "{$buyer->name} approved milestone \"{$approved->title}\" and released escrow to your pending clearance wallet.",
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'View Contract',
            meta: ['contract_id' => $contract->id, 'milestone_id' => $approved->id],
        ));

        return $approved;
    }
}
