<?php

namespace App\Services;

use App\Enums\LedgerBucket;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Models\Contract;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wallet;
use Carbon\CarbonImmutable;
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
