<?php

namespace App\Actions\Wallet;

use App\Enums\WithdrawalStatus;
use App\Models\User;
use App\Models\Withdrawal;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RejectWithdrawalAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    public function execute(Withdrawal $withdrawal, User $reviewer, string $reason): Withdrawal
    {
        /** @var Withdrawal $rejected */
        $rejected = DB::transaction(function () use ($withdrawal, $reviewer, $reason) {
            /** @var Withdrawal $locked */
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [WithdrawalStatus::Pending, WithdrawalStatus::Approved], true)) {
                throw ValidationException::withMessages([
                    'withdrawal' => __('This withdrawal can no longer be rejected.'),
                ]);
            }

            $now = CarbonImmutable::now();

            $locked->forceFill([
                'status' => WithdrawalStatus::Rejected,
                'admin_note' => trim($reason),
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $now,
                'rejected_at' => $now,
            ])->save();

            $this->ledger->recordWithdrawalReversed($locked, trim($reason));

            return $locked;
        });

        $seller = User::query()->find($rejected->user_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Withdrawal Returned ({$rejected->withdrawal_number})",
            body: 'Funds were returned to your available wallet balance: '.$rejected->admin_note,
            actionUrl: route('seller.earnings.index', absolute: false),
            actionLabel: 'View Earnings',
            meta: ['withdrawal_id' => $rejected->id],
        ));

        return $rejected;
    }
}
