<?php

namespace App\Services;

use App\Enums\LedgerBucket;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Models\Contest;
use App\Models\Contract;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EscrowLedgerService
{
    public function systemWallet(string $accountCode): Wallet
    {
        /** @var Wallet */
        return Wallet::query()->firstOrCreate(
            ['account_code' => $accountCode, 'currency' => 'USD'],
            ['owner_type' => 'system', 'user_id' => null],
        );
    }

    public function userWallet(int $userId): Wallet
    {
        /** @var Wallet */
        return Wallet::query()->firstOrCreate(
            ['user_id' => $userId, 'currency' => 'USD'],
            ['owner_type' => 'user', 'account_code' => null],
        );
    }

    public function recordPaymentCapture(Order $order, Payment $payment): string
    {
        $existing = LedgerEntry::query()
            ->where('payment_id', $payment->id)
            ->where('entry_type', LedgerEntryType::PaymentCapture->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $clearing,
            debitBucket: LedgerBucket::Clearing,
            creditWallet: $escrow,
            creditBucket: LedgerBucket::Escrow,
            entryType: LedgerEntryType::PaymentCapture,
            amountCents: $payment->amount_cents,
            description: "Escrow funding captured for {$order->order_number}",
            orderId: $order->id,
            paymentId: $payment->id,
            meta: ['gateway' => $payment->gateway],
        );

        return $group;
    }

    public function releaseEscrowToSeller(Order $order): string
    {
        $existing = LedgerEntry::query()
            ->where('order_id', $order->id)
            ->where('entry_type', LedgerEntryType::EscrowRelease->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);
        $revenue = $this->systemWallet(Wallet::SYSTEM_REVENUE);
        $sellerWallet = $this->userWallet($order->seller_id);

        $clearanceDays = PlatformSetting::feeSchedule()['clearance_days'];
        $availableAt = $clearanceDays <= 0 ? CarbonImmutable::now() : CarbonImmutable::now()->addDays($clearanceDays);

        if ($order->seller_net_cents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $sellerWallet,
                creditBucket: LedgerBucket::PendingClearance,
                entryType: LedgerEntryType::EscrowRelease,
                amountCents: $order->seller_net_cents,
                description: "Seller net earnings released for {$order->order_number}",
                orderId: $order->id,
                availableAt: $availableAt,
            );
        }

        $platformShare = $order->buyer_fee_cents + $order->seller_commission_cents;
        if ($platformShare > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $revenue,
                creditBucket: LedgerBucket::Revenue,
                entryType: LedgerEntryType::PlatformFee,
                amountCents: $platformShare,
                description: "Marketplace fees & commission for {$order->order_number}",
                orderId: $order->id,
                meta: [
                    'buyer_fee_cents' => $order->buyer_fee_cents,
                    'seller_commission_cents' => $order->seller_commission_cents,
                ],
            );
        }

        return $group;
    }

    public function recordEscrowRefund(Order $order, Payment $payment): string
    {
        $existing = LedgerEntry::query()
            ->where('order_id', $order->id)
            ->where('entry_type', LedgerEntryType::EscrowRefund->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $escrow,
            debitBucket: LedgerBucket::Escrow,
            creditWallet: $clearing,
            creditBucket: LedgerBucket::Clearing,
            entryType: LedgerEntryType::EscrowRefund,
            amountCents: $payment->amount_cents,
            description: "Escrow refunded for cancelled order {$order->order_number}",
            orderId: $order->id,
            paymentId: $payment->id,
            meta: ['gateway' => $payment->gateway],
        );

        return $group;
    }

    public function recordContractPaymentCapture(Contract $contract, Payment $payment, string $label): string
    {
        $existing = LedgerEntry::query()
            ->where('payment_id', $payment->id)
            ->where('entry_type', LedgerEntryType::PaymentCapture->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $clearing,
            debitBucket: LedgerBucket::Clearing,
            creditWallet: $escrow,
            creditBucket: LedgerBucket::Escrow,
            entryType: LedgerEntryType::PaymentCapture,
            amountCents: $payment->amount_cents,
            description: "Contract escrow captured ({$contract->contract_number}): {$label}",
            contractId: $contract->id,
            paymentId: $payment->id,
            meta: ['gateway' => $payment->gateway, 'purpose' => $payment->purpose],
        );

        return $group;
    }

    public function releaseContractEscrowToSeller(
        Contract $contract,
        int $sellerNetCents,
        int $buyerFeeCents,
        int $sellerCommissionCents,
        string $label,
        string $refKey,
    ): string {
        $existing = LedgerEntry::query()
            ->where('contract_id', $contract->id)
            ->where('entry_type', LedgerEntryType::EscrowRelease->value)
            ->where('meta->ref_key', $refKey)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);
        $revenue = $this->systemWallet(Wallet::SYSTEM_REVENUE);
        $sellerWallet = $this->userWallet($contract->seller_id);

        $clearanceDays = PlatformSetting::feeSchedule()['clearance_days'];
        $availableAt = $clearanceDays <= 0 ? CarbonImmutable::now() : CarbonImmutable::now()->addDays($clearanceDays);

        if ($sellerNetCents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $sellerWallet,
                creditBucket: LedgerBucket::PendingClearance,
                entryType: LedgerEntryType::EscrowRelease,
                amountCents: $sellerNetCents,
                description: "Contract payout released ({$contract->contract_number}): {$label}",
                contractId: $contract->id,
                availableAt: $availableAt,
                meta: ['ref_key' => $refKey],
            );
        }

        $platformShare = $buyerFeeCents + $sellerCommissionCents;
        if ($platformShare > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $revenue,
                creditBucket: LedgerBucket::Revenue,
                entryType: LedgerEntryType::PlatformFee,
                amountCents: $platformShare,
                description: "Contract fees & commission ({$contract->contract_number}): {$label}",
                contractId: $contract->id,
                meta: [
                    'ref_key' => $refKey,
                    'buyer_fee_cents' => $buyerFeeCents,
                    'seller_commission_cents' => $sellerCommissionCents,
                ],
            );
        }

        return $group;
    }

    public function recordContractEscrowRefund(Contract $contract, Payment $payment, string $label): string
    {
        $existing = LedgerEntry::query()
            ->where('payment_id', $payment->id)
            ->where('entry_type', LedgerEntryType::EscrowRefund->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $escrow,
            debitBucket: LedgerBucket::Escrow,
            creditWallet: $clearing,
            creditBucket: LedgerBucket::Clearing,
            entryType: LedgerEntryType::EscrowRefund,
            amountCents: $payment->amount_cents,
            description: "Contract escrow refunded ({$contract->contract_number}): {$label}",
            contractId: $contract->id,
            paymentId: $payment->id,
            meta: ['gateway' => $payment->gateway],
        );

        return $group;
    }

    public function recordConnectsPurchase(User $seller, Payment $payment, string $bundleLabel): string
    {
        $existing = LedgerEntry::query()
            ->where('payment_id', $payment->id)
            ->where('entry_type', LedgerEntryType::ConnectsPurchase->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);
        $revenue = $this->systemWallet(Wallet::SYSTEM_REVENUE);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $clearing,
            debitBucket: LedgerBucket::Clearing,
            creditWallet: $revenue,
            creditBucket: LedgerBucket::Revenue,
            entryType: LedgerEntryType::ConnectsPurchase,
            amountCents: $payment->amount_cents,
            description: "Connects bundle purchase by @{$seller->username}: {$bundleLabel}",
            paymentId: $payment->id,
            meta: ['user_id' => $seller->id, 'bundle' => $bundleLabel],
        );

        return $group;
    }

    public function recordBidcoinPurchase(User $seller, Payment $payment, string $packLabel, int $totalBidcoins): string
    {
        $existing = LedgerEntry::query()
            ->where('payment_id', $payment->id)
            ->where('entry_type', LedgerEntryType::BidcoinPurchase->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);
        $revenue = $this->systemWallet(Wallet::SYSTEM_REVENUE);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $clearing,
            debitBucket: LedgerBucket::Clearing,
            creditWallet: $revenue,
            creditBucket: LedgerBucket::Revenue,
            entryType: LedgerEntryType::BidcoinPurchase,
            amountCents: $payment->amount_cents,
            description: "Bidcoin pack purchase by @{$seller->username}: {$packLabel} ({$totalBidcoins} Bidcoins)",
            paymentId: $payment->id,
            meta: ['user_id' => $seller->id, 'pack' => $packLabel, 'bidcoins' => $totalBidcoins],
        );

        return $group;
    }

    public function recordContestPrizeAward(
        Contest $contest,
        User $winner,
        Payment $payment,
        int $commissionCents,
    ): string {
        $existing = LedgerEntry::query()
            ->where('payment_id', $payment->id)
            ->where('entry_type', LedgerEntryType::PaymentCapture->value)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);
        $revenue = $this->systemWallet(Wallet::SYSTEM_REVENUE);
        $winnerWallet = $this->userWallet($winner->id);

        $clearanceDays = PlatformSetting::feeSchedule()['clearance_days'];
        $availableAt = $clearanceDays <= 0 ? CarbonImmutable::now() : CarbonImmutable::now()->addDays($clearanceDays);

        // 1. Capture buyer prize funding into escrow
        $this->writeBalancedPair(
            group: $group,
            debitWallet: $clearing,
            debitBucket: LedgerBucket::Clearing,
            creditWallet: $escrow,
            creditBucket: LedgerBucket::Escrow,
            entryType: LedgerEntryType::PaymentCapture,
            amountCents: $payment->amount_cents,
            description: "Contest prize funded ({$contest->contest_number}): {$contest->title}",
            paymentId: $payment->id,
            meta: ['contest_id' => $contest->id, 'contest_number' => $contest->contest_number],
        );

        // 2. Release net prize payout to winning seller
        $sellerNetCents = max(0, $payment->amount_cents - $commissionCents);
        if ($sellerNetCents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $winnerWallet,
                creditBucket: LedgerBucket::PendingClearance,
                entryType: LedgerEntryType::EscrowRelease,
                amountCents: $sellerNetCents,
                description: "Contest winner prize payout ({$contest->contest_number}): {$contest->title}",
                paymentId: $payment->id,
                availableAt: $availableAt,
                meta: ['contest_id' => $contest->id, 'winner_id' => $winner->id],
            );
        }

        // 3. Record platform contest commission
        if ($commissionCents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $revenue,
                creditBucket: LedgerBucket::Revenue,
                entryType: LedgerEntryType::PlatformFee,
                amountCents: $commissionCents,
                description: "Contest commission ({$contest->contest_number})",
                paymentId: $payment->id,
                meta: ['contest_id' => $contest->id],
            );
        }

        return $group;
    }

    /**
     * Derive seller balances strictly from immutable ledger rows.
     *
     * @return array{pending_clearance_cents: int, available_cents: int, lifetime_net_cents: int}
     */
    public function sellerBalances(int $userId): array
    {
        $wallet = Wallet::query()->where('user_id', $userId)->where('currency', 'USD')->first();
        if (! $wallet) {
            return ['pending_clearance_cents' => 0, 'available_cents' => 0, 'lifetime_net_cents' => 0];
        }

        $now = now();

        $pending = (int) LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->where('bucket', LedgerBucket::PendingClearance->value)
            ->where('direction', LedgerDirection::Credit->value)
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '>', $now))
            ->sum('amount_cents');

        $clearedCredits = (int) LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->whereIn('bucket', [LedgerBucket::PendingClearance->value, LedgerBucket::Available->value])
            ->where('direction', LedgerDirection::Credit->value)
            ->where(fn ($q) => $q->where('bucket', LedgerBucket::Available->value)->orWhere('available_at', '<=', $now))
            ->sum('amount_cents');

        $debits = (int) LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->where('direction', LedgerDirection::Debit->value)
            ->sum('amount_cents');

        $lifetime = (int) LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->where('direction', LedgerDirection::Credit->value)
            ->where('entry_type', LedgerEntryType::EscrowRelease->value)
            ->sum('amount_cents');

        return [
            'pending_clearance_cents' => $pending,
            'available_cents' => max(0, $clearedCredits - $debits),
            'lifetime_net_cents' => $lifetime,
        ];
    }

    /**
     * Move matured pending clearance escrow releases into Available bucket as immutable ledger pairs.
     */
    public function settleMaturedEntriesForWallet(Wallet $wallet): int
    {
        $now = CarbonImmutable::now();

        $matured = LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->where('bucket', LedgerBucket::PendingClearance->value)
            ->where('direction', LedgerDirection::Credit->value)
            ->where('entry_type', LedgerEntryType::EscrowRelease->value)
            ->whereNotNull('available_at')
            ->where('available_at', '<=', $now)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('ledger_entries as settled')
                    ->whereColumn('settled.related_entry_id', 'ledger_entries.id')
                    ->where('settled.entry_type', LedgerEntryType::ClearanceSettled->value);
            })
            ->lockForUpdate()
            ->get();

        $settledCount = 0;

        foreach ($matured as $entry) {
            $group = (string) Str::uuid();
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $wallet,
                debitBucket: LedgerBucket::PendingClearance,
                creditWallet: $wallet,
                creditBucket: LedgerBucket::Available,
                entryType: LedgerEntryType::ClearanceSettled,
                amountCents: $entry->amount_cents,
                description: "Clearance matured: {$entry->description}",
                orderId: $entry->order_id,
                contractId: $entry->contract_id,
                relatedEntryId: $entry->id,
                meta: ['source_entry_id' => $entry->id],
            );
            $settledCount++;
        }

        return $settledCount;
    }

    /**
     * Upcoming clearance schedule items (still within clearance holding window).
     *
     * @return Collection<int, array{id: int, amount_cents: int, description: string, available_at: string|null, created_at: string|null}>
     */
    public function upcomingClearanceSchedule(int $userId): Collection
    {
        $wallet = Wallet::query()->where('user_id', $userId)->where('currency', 'USD')->first();
        if (! $wallet) {
            return collect();
        }

        $now = now();

        return LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->where('bucket', LedgerBucket::PendingClearance->value)
            ->where('direction', LedgerDirection::Credit->value)
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '>', $now))
            ->orderBy('available_at')
            ->limit(25)
            ->get()
            ->map(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'amount_cents' => $entry->amount_cents,
                'description' => $entry->description,
                'available_at' => $entry->available_at?->toIso8601String(),
                'created_at' => $entry->created_at?->toIso8601String(),
            ]);
    }

    public function recordWithdrawalHold(Withdrawal $withdrawal): string
    {
        $existing = LedgerEntry::query()
            ->where('entry_type', LedgerEntryType::WithdrawalHold->value)
            ->where('meta->withdrawal_id', $withdrawal->id)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $sellerWallet = $this->userWallet($withdrawal->user_id);
        $payoutsWallet = $this->systemWallet(Wallet::SYSTEM_PAYOUTS);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $sellerWallet,
            debitBucket: LedgerBucket::Available,
            creditWallet: $payoutsWallet,
            creditBucket: LedgerBucket::Clearing,
            entryType: LedgerEntryType::WithdrawalHold,
            amountCents: $withdrawal->amount_cents,
            description: "Withdrawal hold for {$withdrawal->withdrawal_number}",
            meta: ['withdrawal_id' => $withdrawal->id],
        );

        return $group;
    }

    public function recordWithdrawalPaid(Withdrawal $withdrawal): string
    {
        $existing = LedgerEntry::query()
            ->where('entry_type', LedgerEntryType::WithdrawalPaid->value)
            ->where('meta->withdrawal_id', $withdrawal->id)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $payoutsWallet = $this->systemWallet(Wallet::SYSTEM_PAYOUTS);
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);
        $revenue = $this->systemWallet(Wallet::SYSTEM_REVENUE);

        if ($withdrawal->net_payout_cents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $payoutsWallet,
                debitBucket: LedgerBucket::Clearing,
                creditWallet: $clearing,
                creditBucket: LedgerBucket::Clearing,
                entryType: LedgerEntryType::WithdrawalPaid,
                amountCents: $withdrawal->net_payout_cents,
                description: "Payout remitted for {$withdrawal->withdrawal_number}",
                meta: ['withdrawal_id' => $withdrawal->id, 'provider_reference' => $withdrawal->provider_reference],
            );
        }

        if ($withdrawal->fee_cents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $payoutsWallet,
                debitBucket: LedgerBucket::Clearing,
                creditWallet: $revenue,
                creditBucket: LedgerBucket::Revenue,
                entryType: LedgerEntryType::PlatformFee,
                amountCents: $withdrawal->fee_cents,
                description: "Withdrawal payout fee for {$withdrawal->withdrawal_number}",
                meta: ['withdrawal_id' => $withdrawal->id],
            );
        }

        return $group;
    }

    public function recordWithdrawalReversed(Withdrawal $withdrawal, string $reason): string
    {
        $existing = LedgerEntry::query()
            ->where('entry_type', LedgerEntryType::WithdrawalReversed->value)
            ->where('meta->withdrawal_id', $withdrawal->id)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $payoutsWallet = $this->systemWallet(Wallet::SYSTEM_PAYOUTS);
        $sellerWallet = $this->userWallet($withdrawal->user_id);

        $this->writeBalancedPair(
            group: $group,
            debitWallet: $payoutsWallet,
            debitBucket: LedgerBucket::Clearing,
            creditWallet: $sellerWallet,
            creditBucket: LedgerBucket::Available,
            entryType: LedgerEntryType::WithdrawalReversed,
            amountCents: $withdrawal->amount_cents,
            description: "Withdrawal returned for {$withdrawal->withdrawal_number}: {$reason}",
            meta: ['withdrawal_id' => $withdrawal->id, 'reason' => $reason],
        );

        return $group;
    }

    public function recordDisputePartialSettlement(
        int $sellerId,
        int $refundCents,
        int $sellerPayoutCents,
        int $platformShareCents,
        string $label,
        string $refKey,
        ?int $orderId = null,
        ?int $contractId = null,
        ?int $paymentId = null,
    ): string {
        $existing = LedgerEntry::query()
            ->where('meta->dispute_ref', $refKey)
            ->value('transaction_group');

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $group = (string) Str::uuid();
        $escrow = $this->systemWallet(Wallet::SYSTEM_ESCROW);
        $clearing = $this->systemWallet(Wallet::SYSTEM_CLEARING);
        $revenue = $this->systemWallet(Wallet::SYSTEM_REVENUE);
        $sellerWallet = $this->userWallet($sellerId);

        $clearanceDays = PlatformSetting::feeSchedule()['clearance_days'];
        $availableAt = $clearanceDays <= 0 ? CarbonImmutable::now() : CarbonImmutable::now()->addDays($clearanceDays);

        if ($refundCents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $clearing,
                creditBucket: LedgerBucket::Clearing,
                entryType: LedgerEntryType::EscrowRefund,
                amountCents: $refundCents,
                description: "Dispute partial refund to buyer ({$label})",
                orderId: $orderId,
                contractId: $contractId,
                paymentId: $paymentId,
                meta: ['dispute_ref' => $refKey, 'split' => 'buyer_refund'],
            );
        }

        if ($sellerPayoutCents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $sellerWallet,
                creditBucket: LedgerBucket::PendingClearance,
                entryType: LedgerEntryType::EscrowRelease,
                amountCents: $sellerPayoutCents,
                description: "Dispute partial payout to seller ({$label})",
                orderId: $orderId,
                contractId: $contractId,
                availableAt: $availableAt,
                meta: ['dispute_ref' => $refKey, 'split' => 'seller_payout'],
            );
        }

        if ($platformShareCents > 0) {
            $this->writeBalancedPair(
                group: $group,
                debitWallet: $escrow,
                debitBucket: LedgerBucket::Escrow,
                creditWallet: $revenue,
                creditBucket: LedgerBucket::Revenue,
                entryType: LedgerEntryType::PlatformFee,
                amountCents: $platformShareCents,
                description: "Dispute partial split fee ({$label})",
                orderId: $orderId,
                contractId: $contractId,
                meta: ['dispute_ref' => $refKey, 'split' => 'platform_fee'],
            );
        }

        return $group;
    }

    /**
     * Derive global marketplace accounting metrics from the immutable ledger.
     *
     * @return array{escrow_held_cents: int, revenue_cents: int, gross_volume_cents: int, refunded_cents: int}
     */
    public function platformSummary(): array
    {
        $escrow = Wallet::query()->where('account_code', Wallet::SYSTEM_ESCROW)->first();
        $revenue = Wallet::query()->where('account_code', Wallet::SYSTEM_REVENUE)->first();

        $escrowCredits = $escrow ? (int) $escrow->entries()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents') : 0;
        $escrowDebits = $escrow ? (int) $escrow->entries()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents') : 0;

        $revenueCredits = $revenue ? (int) $revenue->entries()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents') : 0;
        $revenueDebits = $revenue ? (int) $revenue->entries()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents') : 0;

        $grossVolume = (int) LedgerEntry::query()
            ->where('entry_type', LedgerEntryType::PaymentCapture->value)
            ->where('direction', LedgerDirection::Credit->value)
            ->sum('amount_cents');

        $refunded = (int) LedgerEntry::query()
            ->where('entry_type', LedgerEntryType::EscrowRefund->value)
            ->where('direction', LedgerDirection::Credit->value)
            ->sum('amount_cents');

        return [
            'escrow_held_cents' => max(0, $escrowCredits - $escrowDebits),
            'revenue_cents' => max(0, $revenueCredits - $revenueDebits),
            'gross_volume_cents' => $grossVolume,
            'refunded_cents' => $refunded,
        ];
    }

    /**
     * Write an immutable zero-sum debit/credit pair in integer minor units.
     *
     * @param  array<string, mixed>|null  $meta
     */
    private function writeBalancedPair(
        string $group,
        Wallet $debitWallet,
        LedgerBucket $debitBucket,
        Wallet $creditWallet,
        LedgerBucket $creditBucket,
        LedgerEntryType $entryType,
        int $amountCents,
        string $description,
        ?int $orderId = null,
        ?int $contractId = null,
        ?int $paymentId = null,
        ?int $relatedEntryId = null,
        ?CarbonImmutable $availableAt = null,
        ?array $meta = null,
    ): void {
        if ($amountCents <= 0) {
            return;
        }

        LedgerEntry::query()->create([
            'transaction_group' => $group,
            'wallet_id' => $debitWallet->id,
            'order_id' => $orderId,
            'contract_id' => $contractId,
            'payment_id' => $paymentId,
            'related_entry_id' => $relatedEntryId,
            'direction' => LedgerDirection::Debit,
            'bucket' => $debitBucket,
            'entry_type' => $entryType,
            'amount_cents' => $amountCents,
            'description' => $description,
            'meta' => $meta,
        ]);

        LedgerEntry::query()->create([
            'transaction_group' => $group,
            'wallet_id' => $creditWallet->id,
            'order_id' => $orderId,
            'contract_id' => $contractId,
            'payment_id' => $paymentId,
            'related_entry_id' => $relatedEntryId,
            'direction' => LedgerDirection::Credit,
            'bucket' => $creditBucket,
            'entry_type' => $entryType,
            'amount_cents' => $amountCents,
            'available_at' => $availableAt,
            'description' => $description,
            'meta' => $meta,
        ]);
    }
}
