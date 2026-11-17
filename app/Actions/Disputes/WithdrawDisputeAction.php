<?php

namespace App\Actions\Disputes;

use App\Enums\ContractStatus;
use App\Enums\DisputeResolution;
use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Models\Contract;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawDisputeAction
{
    public function execute(Dispute $dispute, User $actor): Dispute
    {
        /** @var Dispute $closed */
        $closed = DB::transaction(function () use ($dispute, $actor) {
            /** @var Dispute $locked */
            $locked = Dispute::query()->whereKey($dispute->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages(['dispute' => __('This dispute is already closed.')]);
            }

            $now = CarbonImmutable::now();

            if ($locked->order_id !== null) {
                /** @var Order|null $order */
                $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->first();
                if ($order !== null && $order->status === OrderStatus::Disputed) {
                    $restore = OrderStatus::tryFrom($locked->previous_target_status) ?? OrderStatus::InProgress;
                    $order->forceFill([
                        'status' => $restore,
                        'auto_complete_at' => $restore === OrderStatus::Delivered ? $now->addDays(3) : null,
                    ])->save();
                    $order->recordEvent(
                        actorId: $actor->id,
                        type: 'dispute_withdrawn',
                        summary: "Dispute {$locked->dispute_number} withdrawn; order returned to {$restore->label()}.",
                    );
                }
            }

            if ($locked->contract_id !== null) {
                /** @var Contract|null $contract */
                $contract = Contract::query()->whereKey($locked->contract_id)->lockForUpdate()->first();
                if ($contract !== null && $contract->status === ContractStatus::Disputed) {
                    $contract->forceFill(['status' => ContractStatus::Active])->save();
                }
            }

            $locked->forceFill([
                'status' => DisputeStatus::Closed,
                'resolution_type' => DisputeResolution::Withdrawn,
                'resolution_note' => 'Withdrawn by claimant before administrative resolution.',
                'closed_at' => $now,
            ])->save();

            return $locked;
        });

        $otherId = $actor->id === $closed->buyer_id ? $closed->seller_id : $closed->buyer_id;
        User::query()->find($otherId)?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Dispute Withdrawn ({$closed->dispute_number})",
            body: "{$actor->name} withdrew the dispute. Work has resumed under normal escrow terms.",
            actionUrl: route('disputes.show', $closed->id, absolute: false),
            actionLabel: 'View Case',
            meta: ['dispute_id' => $closed->id],
        ));

        return $closed;
    }
}
