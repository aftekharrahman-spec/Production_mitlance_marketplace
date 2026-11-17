<?php

namespace App\Actions\Wallet;

use App\Enums\WithdrawalStatus;
use App\Models\User;
use App\Models\Withdrawal;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApproveAndPayWithdrawalAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    public function execute(
        Withdrawal $withdrawal,
        User $reviewer,
        ?string $providerReference = null,
        ?string $adminNote = null,
    ): Withdrawal {
        /** @var Withdrawal $paid */
        $paid = DB::transaction(function () use ($withdrawal, $reviewer, $providerReference, $adminNote) {
            /** @var Withdrawal $locked */
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [WithdrawalStatus::Pending, WithdrawalStatus::Approved], true)) {
                throw ValidationException::withMessages([
                    'withdrawal' => __('This withdrawal has already reached a final status.'),
                ]);
            }

            $now = CarbonImmutable::now();
            $ref = $providerReference !== null && trim($providerReference) !== ''
                ? trim($providerReference)
                : 'po_'.Str::random(18);

            $locked->forceFill([
                'status' => WithdrawalStatus::Paid,
                'provider_reference' => $ref,
                'admin_note' => $adminNote !== null && trim($adminNote) !== '' ? trim($adminNote) : $locked->admin_note,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $now,
                'paid_at' => $now,
            ])->save();

            $this->ledger->recordWithdrawalPaid($locked);

            return $locked;
        });

        $seller = User::query()->find($paid->user_id);
        $seller?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Payout Sent ({$paid->withdrawal_number})",
            body: '$'.number_format($paid->net_payout_cents / 100, 2)." was remitted to {$paid->payout_method_snapshot['label']}.",
            actionUrl: route('seller.earnings.index', absolute: false),
            actionLabel: 'View Receipt',
            meta: ['withdrawal_id' => $paid->id],
        ));

        return $paid;
    }
}
