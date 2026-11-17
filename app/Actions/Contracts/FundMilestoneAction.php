<?php

namespace App\Actions\Contracts;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\MilestoneStatus;
use App\Enums\PaymentStatus;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use App\Services\OrderFeeCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FundMilestoneAction
{
    public function __construct(
        private readonly OrderFeeCalculator $calculator,
        private readonly EscrowLedgerService $ledger,
        private readonly IssueInvoiceForPaymentAction $invoices,
    ) {}

    public function execute(Contract $contract, ContractMilestone $milestone, User $buyer): ContractMilestone
    {
        /** @var ContractMilestone $funded */
        $funded = DB::transaction(function () use ($contract, $milestone, $buyer) {
            /** @var Contract $lockedContract */
            $lockedContract = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

            /** @var ContractMilestone $lockedMilestone */
            $lockedMilestone = ContractMilestone::query()
                ->where('contract_id', $lockedContract->id)
                ->whereKey($milestone->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMilestone->status !== MilestoneStatus::Draft) {
                throw ValidationException::withMessages([
                    'milestone' => __('This milestone has already been funded into escrow.'),
                ]);
            }

            $breakdown = $this->calculator->calculate(
                unitPriceCents: $lockedMilestone->amount_cents,
                extrasCents: 0,
                baseDeliveryDays: 1,
            );

            $now = CarbonImmutable::now();

            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => null,
                'purpose' => 'milestone',
                'contract_id' => $lockedContract->id,
                'contract_milestone_id' => $lockedMilestone->id,
                'buyer_id' => $buyer->id,
                'gateway' => 'sandbox',
                'provider_payment_id' => 'pi_ms_'.Str::random(24),
                'idempotency_key' => 'ms_'.$lockedMilestone->id.'_'.Str::uuid()->toString(),
                'amount_cents' => $breakdown['total_cents'],
                'currency' => 'USD',
                'status' => PaymentStatus::Succeeded,
                'paid_at' => $now,
            ]);

            $this->ledger->recordContractPaymentCapture($lockedContract, $payment, $lockedMilestone->title);

            $lockedMilestone->forceFill([
                'buyer_fee_cents' => $breakdown['buyer_fee_cents'],
                'seller_commission_cents' => $breakdown['seller_commission_cents'],
                'seller_net_cents' => $breakdown['seller_net_cents'],
                'total_cents' => $breakdown['total_cents'],
                'status' => MilestoneStatus::Funded,
                'funded_at' => $now,
            ])->save();

            $this->invoices->execute($payment);

            return $lockedMilestone;
        });

        $seller = User::query()->find($contract->seller_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Milestone Funded in Escrow ({$contract->contract_number})",
            body: "{$buyer->name} funded milestone \"{$funded->title}\" into escrow. You can now submit deliverables.",
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'Open Contract',
            meta: ['contract_id' => $contract->id, 'milestone_id' => $funded->id],
        ));

        return $funded;
    }
}
