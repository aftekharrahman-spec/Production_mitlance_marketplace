<?php

namespace App\Actions\Wallet;

use App\Enums\LedgerBucket;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Models\Wallet;
use App\Services\EscrowLedgerService;
use Illuminate\Support\Facades\DB;

class SettleClearedEarningsAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    public function handleWallet(Wallet $wallet): int
    {
        return DB::transaction(function () use ($wallet) {
            /** @var Wallet $locked */
            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            return $this->ledger->settleMaturedEntriesForWallet($locked);
        });
    }

    public function settleAllMatured(): int
    {
        $walletIds = Wallet::query()
            ->where('owner_type', 'user')
            ->whereHas('entries', function ($q) {
                $q->where('bucket', LedgerBucket::PendingClearance->value)
                    ->where('direction', LedgerDirection::Credit->value)
                    ->where('entry_type', LedgerEntryType::EscrowRelease->value)
                    ->whereNotNull('available_at')
                    ->where('available_at', '<=', now())
                    ->whereNotExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('ledger_entries as settled')
                            ->whereColumn('settled.related_entry_id', 'ledger_entries.id')
                            ->where('settled.entry_type', LedgerEntryType::ClearanceSettled->value);
                    });
            })
            ->pluck('id');

        $total = 0;

        foreach ($walletIds as $walletId) {
            $wallet = Wallet::query()->find($walletId);
            if ($wallet !== null) {
                $total += $this->handleWallet($wallet);
            }
        }

        return $total;
    }
}
