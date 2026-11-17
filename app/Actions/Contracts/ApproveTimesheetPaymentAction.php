<?php

namespace App\Actions\Contracts;

use App\Actions\Billing\IssueInvoiceForPaymentAction;
use App\Enums\PaymentStatus;
use App\Enums\TimesheetStatus;
use App\Models\Contract;
use App\Models\ContractTimesheet;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use App\Services\OrderFeeCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApproveTimesheetPaymentAction
{
    public function __construct(
        private readonly OrderFeeCalculator $calculator,
        private readonly EscrowLedgerService $ledger,
        private readonly IssueInvoiceForPaymentAction $invoices,
    ) {}

    public function execute(Contract $contract, ContractTimesheet $timesheet, User $buyer, ?string $reviewNote = null): ContractTimesheet
    {
        /** @var ContractTimesheet $paid */
        $paid = DB::transaction(function () use ($contract, $timesheet, $buyer, $reviewNote) {
            /** @var Contract $lockedContract */
            $lockedContract = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

            /** @var ContractTimesheet $lockedTs */
            $lockedTs = ContractTimesheet::query()
                ->where('contract_id', $lockedContract->id)
                ->whereKey($timesheet->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTs->status !== TimesheetStatus::Submitted) {
                throw ValidationException::withMessages([
                    'timesheet' => __('Timesheet must be in submitted status before approval & settlement.'),
                ]);
            }

            $breakdown = $this->calculator->calculate(
                unitPriceCents: $lockedTs->subtotal_cents,
                extrasCents: 0,
                baseDeliveryDays: 1,
            );

            $now = CarbonImmutable::now();

            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'order_id' => null,
                'purpose' => 'timesheet',
                'contract_id' => $lockedContract->id,
                'contract_timesheet_id' => $lockedTs->id,
                'buyer_id' => $buyer->id,
                'gateway' => 'sandbox',
                'provider_payment_id' => 'pi_ts_'.Str::random(24),
                'idempotency_key' => 'ts_'.$lockedTs->id.'_'.Str::uuid()->toString(),
                'amount_cents' => $breakdown['total_cents'],
                'currency' => 'USD',
                'status' => PaymentStatus::Succeeded,
                'paid_at' => $now,
            ]);

            $weekLabel = "Week {$lockedTs->week_start->format('M d')} – {$lockedTs->week_end->format('M d')}";

            $this->ledger->recordContractPaymentCapture($lockedContract, $payment, $weekLabel);
            $this->ledger->releaseContractEscrowToSeller(
                contract: $lockedContract,
                sellerNetCents: $breakdown['seller_net_cents'],
                buyerFeeCents: $breakdown['buyer_fee_cents'],
                sellerCommissionCents: $breakdown['seller_commission_cents'],
                label: $weekLabel,
                refKey: "timesheet_{$lockedTs->id}",
            );

            $lockedTs->forceFill([
                'buyer_fee_cents' => $breakdown['buyer_fee_cents'],
                'seller_commission_cents' => $breakdown['seller_commission_cents'],
                'seller_net_cents' => $breakdown['seller_net_cents'],
                'total_cents' => $breakdown['total_cents'],
                'status' => TimesheetStatus::Paid,
                'review_note' => $reviewNote ? trim($reviewNote) : null,
                'approved_at' => $now,
                'paid_at' => $now,
            ])->save();

            $this->invoices->execute($payment);

            return $lockedTs;
        });

        $seller = User::query()->find($contract->seller_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Hourly Timesheet Settled ({$contract->contract_number})",
            body: "{$buyer->name} approved your weekly timesheet and released earnings to pending clearance.",
            actionUrl: route('contracts.show', $contract, absolute: false),
            actionLabel: 'View Timesheet',
            meta: ['contract_id' => $contract->id, 'timesheet_id' => $paid->id],
        ));

        return $paid;
    }
}
