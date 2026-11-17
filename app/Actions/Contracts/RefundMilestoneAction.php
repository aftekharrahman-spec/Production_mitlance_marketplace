<?php

namespace App\Actions\Contracts;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\ContractStatus;
use App\Enums\MilestoneStatus;
use App\Enums\PaymentStatus;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use App\Services\Payments\PaymentGatewayManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RefundMilestoneAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly PaymentGatewayManager $gateways,
        private readonly IssueInvoiceForPaymentAction $invoices,
    ) {}

    public function execute(Contract $contract, ContractMilestone $milestone, User $actor, string $reason): ContractMilestone
    {
        /** @var ContractMilestone $refunded */
        $refunded = DB::transaction(function () use ($contract, $milestone, $reason) {
            /** @var Contract $lockedContract */
            $lockedContract = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

            if ($lockedContract->status !== ContractStatus::Active) {
                throw ValidationException::withMessages([
                    'milestone' => __('Milestones cannot be refunded directly while a contract is disputed or closed.'),
                ]);
            }

            /** @var ContractMilestone $lockedMilestone */
            $lockedMilestone = ContractMilestone::query()
                ->where('contract_id', $lockedContract->id)
                ->whereKey($milestone->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedMilestone->status, [MilestoneStatus::Funded, MilestoneStatus::RevisionRequested, MilestoneStatus::Submitted], true)) {
                throw ValidationException::withMessages([
                    'milestone' => __('Only active funded milestones can be refunded from escrow.'),
                ]);
            }

            /** @var Payment $payment */
            $payment = Payment::query()
                ->where('contract_milestone_id', $lockedMilestone->id)
                ->where('status', PaymentStatus::Succeeded->value)
                ->lockForUpdate()
                ->firstOrFail();

            $gateway = $this->gateways->resolve($payment->gateway);
            $refund = $gateway->refund($payment, $payment->amount_cents, $reason);

            $now = CarbonImmutable::now();
            $payload = $payment->payload ?? [];
            $payload['refund'] = $refund;

            $payment->forceFill([
                'status' => PaymentStatus::Refunded,
                'refunded_cents' => $payment->amount_cents,
                'refunded_at' => $now,
                'payload' => $payload,
            ])->save();

            $this->ledger->recordContractEscrowRefund($lockedContract, $payment, $lockedMilestone->title);
            $this->invoices->markRefundedForPayment($payment);

            $lockedMilestone->forceFill([
                'status' => MilestoneStatus::Refunded,
                'refunded_at' => $now,
                'revision_note' => trim($reason),
            ])->save();

            return $lockedMilestone;
        });

        $recipientId = $actor->id === $contract->buyer_id ? $contract->seller_id : $contract->buyer_id;
        $recipient = User::query()->find($recipientId);
        $recipient?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Milestone Escrow Refunded ({$contract->contract_number})",
            body: "Milestone \"{$refunded->title}\" escrow was refunded to the buyer.",
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'View Contract',
            meta: ['contract_id' => $contract->id, 'milestone_id' => $refunded->id],
        ));

        return $refunded;
    }
}
