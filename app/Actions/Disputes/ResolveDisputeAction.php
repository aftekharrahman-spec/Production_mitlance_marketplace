<?php

namespace App\Actions\Disputes;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\ContractStatus;
use App\Enums\DisputeResolution;
use App\Enums\DisputeStatus;
use App\Enums\MilestoneStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Reputation\SellerLevelEngine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveDisputeAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly PaymentGatewayManager $gateways,
        private readonly IssueInvoiceForPaymentAction $invoices,
        private readonly SellerLevelEngine $levelEngine,
    ) {}

    public function execute(
        Dispute $dispute,
        User $resolver,
        DisputeResolution $resolution,
        string $resolutionNote,
        ?int $buyerRefundCents = null,
    ): Dispute {
        if ($resolution === DisputeResolution::Withdrawn) {
            throw ValidationException::withMessages(['resolution' => __('Use withdrawal action to withdraw a dispute.')]);
        }

        /** @var Dispute $resolved */
        $resolved = DB::transaction(function () use ($dispute, $resolver, $resolution, $resolutionNote, $buyerRefundCents) {
            /** @var Dispute $lockedDispute */
            $lockedDispute = Dispute::query()->whereKey($dispute->id)->lockForUpdate()->firstOrFail();

            if ($lockedDispute->status->isTerminal()) {
                throw ValidationException::withMessages(['dispute' => __('This dispute has already been resolved.')]);
            }

            $now = CarbonImmutable::now();

            if ($lockedDispute->order_id !== null) {
                [$refundOut, $sellerOut, $feeOut] = $this->settleOrderDispute(
                    dispute: $lockedDispute,
                    resolver: $resolver,
                    resolution: $resolution,
                    note: $resolutionNote,
                    requestedRefundCents: $buyerRefundCents,
                    now: $now,
                );
            } elseif ($lockedDispute->contract_milestone_id !== null) {
                [$refundOut, $sellerOut, $feeOut] = $this->settleMilestoneDispute(
                    dispute: $lockedDispute,
                    resolution: $resolution,
                    note: $resolutionNote,
                    requestedRefundCents: $buyerRefundCents,
                    now: $now,
                );
            } else {
                throw ValidationException::withMessages(['dispute' => __('Dispute has no linked order or milestone escrow.')]);
            }

            $lockedDispute->forceFill([
                'status' => DisputeStatus::Resolved,
                'resolution_type' => $resolution,
                'resolution_note' => trim($resolutionNote),
                'buyer_refund_cents' => $refundOut,
                'seller_payout_cents' => $sellerOut,
                'platform_fee_cents' => $feeOut,
                'resolved_by' => $resolver->id,
                'resolved_at' => $now,
            ])->save();

            return $lockedDispute;
        });

        $seller = User::query()->find($resolved->seller_id);
        if ($seller !== null) {
            $this->levelEngine->evaluateSeller($seller);
        }

        foreach ([$resolved->buyer_id, $resolved->seller_id] as $memberId) {
            User::query()->find($memberId)?->notify(new MarketplaceAlert(
                category: 'orders',
                title: "Dispute Resolved ({$resolved->dispute_number})",
                body: "Resolution: {$resolution->label()}. Check the resolution summary for final settlement details.",
                actionUrl: route('disputes.show', $resolved->id, absolute: false),
                actionLabel: 'View Decision',
                meta: ['dispute_id' => $resolved->id],
            ));
        }

        return $resolved;
    }

    /**
     * @return array{int, int, int}
     */
    private function settleOrderDispute(
        Dispute $dispute,
        User $resolver,
        DisputeResolution $resolution,
        string $note,
        ?int $requestedRefundCents,
        CarbonImmutable $now,
    ): array {
        /** @var Order $order */
        $order = Order::query()->whereKey($dispute->order_id)->lockForUpdate()->firstOrFail();

        /** @var Payment $payment */
        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Succeeded->value)
            ->lockForUpdate()
            ->firstOrFail();

        if ($resolution === DisputeResolution::FullRefund) {
            $gateway = $this->gateways->resolve($payment->gateway);
            $refund = $gateway->refund($payment, $payment->amount_cents, $note);
            $payload = $payment->payload ?? [];
            $payload['dispute_refund'] = $refund;

            $payment->forceFill([
                'status' => PaymentStatus::Refunded,
                'refunded_cents' => $payment->amount_cents,
                'refunded_at' => $now,
                'payload' => $payload,
            ])->save();

            $this->ledger->recordEscrowRefund($order, $payment);
            $this->invoices->markRefundedForPayment($payment);

            $order->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => $now,
                'cancellation_reason' => "Dispute {$dispute->dispute_number} — Full Refund",
                'auto_complete_at' => null,
            ])->save();

            $order->recordEvent($resolver->id, 'dispute_resolved', "Dispute {$dispute->dispute_number} settled with full buyer refund.");

            return [$payment->amount_cents, 0, 0];
        }

        if ($resolution === DisputeResolution::ReleaseToSeller) {
            $this->ledger->releaseEscrowToSeller($order);
            SellerProfile::query()->where('user_id', $order->seller_id)->increment('completed_orders_count');

            $order->forceFill([
                'status' => OrderStatus::Completed,
                'completed_at' => $now,
                'auto_complete_at' => null,
            ])->save();

            $order->recordEvent($resolver->id, 'dispute_resolved', "Dispute {$dispute->dispute_number} settled with full escrow release to seller.");

            return [0, $order->seller_net_cents, $order->buyer_fee_cents + $order->seller_commission_cents];
        }

        // Partial split settlement
        if ($requestedRefundCents === null || $requestedRefundCents < 100 || $requestedRefundCents >= $payment->amount_cents) {
            throw ValidationException::withMessages([
                'buyer_refund_dollars' => __('Partial refund must be between $1.00 and less than total captured escrow.'),
            ]);
        }

        $remaining = $payment->amount_cents - $requestedRefundCents;
        $sellerOut = min($remaining, max(0, (int) round(($remaining * $order->seller_net_cents) / max(1, $payment->amount_cents))));
        $feeOut = $remaining - $sellerOut;

        $gateway = $this->gateways->resolve($payment->gateway);
        $refund = $gateway->refund($payment, $requestedRefundCents, $note);
        $payload = $payment->payload ?? [];
        $payload['dispute_partial_refund'] = $refund;

        $payment->forceFill([
            'status' => PaymentStatus::PartiallyRefunded,
            'refunded_cents' => $requestedRefundCents,
            'refunded_at' => $now,
            'payload' => $payload,
        ])->save();

        $this->ledger->recordDisputePartialSettlement(
            sellerId: $order->seller_id,
            refundCents: $requestedRefundCents,
            sellerPayoutCents: $sellerOut,
            platformShareCents: $feeOut,
            label: $order->order_number,
            refKey: "dispute_{$dispute->id}",
            orderId: $order->id,
            paymentId: $payment->id,
        );

        SellerProfile::query()->where('user_id', $order->seller_id)->increment('completed_orders_count');

        $order->forceFill([
            'status' => OrderStatus::Completed,
            'completed_at' => $now,
            'auto_complete_at' => null,
        ])->save();

        $order->recordEvent($resolver->id, 'dispute_resolved', "Dispute {$dispute->dispute_number} settled with partial split.");

        return [$requestedRefundCents, $sellerOut, $feeOut];
    }

    /**
     * @return array{int, int, int}
     */
    private function settleMilestoneDispute(
        Dispute $dispute,
        DisputeResolution $resolution,
        string $note,
        ?int $requestedRefundCents,
        CarbonImmutable $now,
    ): array {
        /** @var Contract $contract */
        $contract = Contract::query()->whereKey($dispute->contract_id)->lockForUpdate()->firstOrFail();

        /** @var ContractMilestone $milestone */
        $milestone = ContractMilestone::query()->whereKey($dispute->contract_milestone_id)->lockForUpdate()->firstOrFail();

        /** @var Payment $payment */
        $payment = Payment::query()
            ->where('contract_milestone_id', $milestone->id)
            ->where('status', PaymentStatus::Succeeded->value)
            ->lockForUpdate()
            ->firstOrFail();

        if ($resolution === DisputeResolution::FullRefund) {
            $gateway = $this->gateways->resolve($payment->gateway);
            $refund = $gateway->refund($payment, $payment->amount_cents, $note);
            $payload = $payment->payload ?? [];
            $payload['dispute_refund'] = $refund;

            $payment->forceFill([
                'status' => PaymentStatus::Refunded,
                'refunded_cents' => $payment->amount_cents,
                'refunded_at' => $now,
                'payload' => $payload,
            ])->save();

            $this->ledger->recordContractEscrowRefund($contract, $payment, $milestone->title);
            $this->invoices->markRefundedForPayment($payment);

            $milestone->forceFill([
                'status' => MilestoneStatus::Refunded,
                'refunded_at' => $now,
                'revision_note' => trim($note),
            ])->save();

            $contract->forceFill(['status' => ContractStatus::Active])->save();

            return [$payment->amount_cents, 0, 0];
        }

        if ($resolution === DisputeResolution::ReleaseToSeller) {
            $this->ledger->releaseContractEscrowToSeller(
                contract: $contract,
                sellerNetCents: $milestone->seller_net_cents,
                buyerFeeCents: $milestone->buyer_fee_cents,
                sellerCommissionCents: $milestone->seller_commission_cents,
                label: $milestone->title,
                refKey: "milestone_{$milestone->id}",
            );

            $milestone->forceFill([
                'status' => MilestoneStatus::Approved,
                'approved_at' => $now,
            ])->save();

            SellerProfile::query()->where('user_id', $contract->seller_id)->increment('completed_orders_count');

            $hasPending = $contract->milestones()
                ->whereNotIn('status', [MilestoneStatus::Approved->value, MilestoneStatus::Refunded->value])
                ->exists();

            $contract->forceFill([
                'status' => $hasPending ? ContractStatus::Active : ContractStatus::Completed,
                'completed_at' => $hasPending ? null : $now,
            ])->save();

            return [0, $milestone->seller_net_cents, $milestone->buyer_fee_cents + $milestone->seller_commission_cents];
        }

        if ($requestedRefundCents === null || $requestedRefundCents < 100 || $requestedRefundCents >= $payment->amount_cents) {
            throw ValidationException::withMessages([
                'buyer_refund_dollars' => __('Partial refund must be between $1.00 and less than total milestone escrow.'),
            ]);
        }

        $remaining = $payment->amount_cents - $requestedRefundCents;
        $sellerOut = min($remaining, max(0, (int) round(($remaining * $milestone->seller_net_cents) / max(1, $payment->amount_cents))));
        $feeOut = $remaining - $sellerOut;

        $gateway = $this->gateways->resolve($payment->gateway);
        $refund = $gateway->refund($payment, $requestedRefundCents, $note);
        $payload = $payment->payload ?? [];
        $payload['dispute_partial_refund'] = $refund;

        $payment->forceFill([
            'status' => PaymentStatus::PartiallyRefunded,
            'refunded_cents' => $requestedRefundCents,
            'refunded_at' => $now,
            'payload' => $payload,
        ])->save();

        $this->ledger->recordDisputePartialSettlement(
            sellerId: $contract->seller_id,
            refundCents: $requestedRefundCents,
            sellerPayoutCents: $sellerOut,
            platformShareCents: $feeOut,
            label: "{$contract->contract_number} — {$milestone->title}",
            refKey: "dispute_{$dispute->id}",
            contractId: $contract->id,
            paymentId: $payment->id,
        );

        $milestone->forceFill([
            'status' => MilestoneStatus::Approved,
            'approved_at' => $now,
        ])->save();

        SellerProfile::query()->where('user_id', $contract->seller_id)->increment('completed_orders_count');

        $hasPending = $contract->milestones()
            ->whereNotIn('status', [MilestoneStatus::Approved->value, MilestoneStatus::Refunded->value])
            ->exists();

        $contract->forceFill([
            'status' => $hasPending ? ContractStatus::Active : ContractStatus::Completed,
            'completed_at' => $hasPending ? null : $now,
        ])->save();

        return [$requestedRefundCents, $sellerOut, $feeOut];
    }
}
