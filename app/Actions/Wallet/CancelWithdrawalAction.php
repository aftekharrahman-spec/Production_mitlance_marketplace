<?php

namespace App\Actions\Wallet;

use App\Enums\WithdrawalStatus;
use App\Models\Withdrawal;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelWithdrawalAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    public function execute(Withdrawal $withdrawal): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal) {
            /** @var Withdrawal $locked */
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WithdrawalStatus::Pending) {
                throw ValidationException::withMessages([
                    'withdrawal' => __('Only pending withdrawal requests can be cancelled.'),
                ]);
            }

            $locked->forceFill([
                'status' => WithdrawalStatus::Cancelled,
                'cancelled_at' => CarbonImmutable::now(),
            ])->save();

            $this->ledger->recordWithdrawalReversed($locked, 'Cancelled by seller');

            return $locked;
        });
    }
}
