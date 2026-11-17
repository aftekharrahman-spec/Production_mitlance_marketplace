<?php

namespace App\Actions\Disputes;

use App\Enums\ContractStatus;
use App\Enums\DisputeStatus;
use App\Enums\MilestoneStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenDisputeAction
{
    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function forOrder(
        Order $order,
        User $opener,
        string $reasonCategory,
        string $summary,
        string $description,
        array $files = [],
    ): Dispute {
        if ($order->buyer_id !== $opener->id && $order->seller_id !== $opener->id) {
            throw ValidationException::withMessages(['dispute' => __('You are not authorized to dispute this order.')]);
        }

        if (! $order->status->isActive()) {
            throw ValidationException::withMessages(['dispute' => __('Only active funded orders can be disputed.')]);
        }

        if ($order->dispute()->whereNotIn('status', [DisputeStatus::Resolved->value, DisputeStatus::Closed->value])->exists()) {
            throw ValidationException::withMessages(['dispute' => __('An open dispute already exists for this order.')]);
        }

        /** @var Payment|null $payment */
        $payment = $order->payments()->where('status', PaymentStatus::Succeeded->value)->first();
        if ($payment === null) {
            throw ValidationException::withMessages(['dispute' => __('No captured escrow payment found on this order.')]);
        }

        $role = $order->buyer_id === $opener->id ? 'buyer' : 'seller';

        /** @var Dispute $dispute */
        $dispute = DB::transaction(function () use ($order, $opener, $role, $reasonCategory, $summary, $description, $payment) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isActive()) {
                throw ValidationException::withMessages(['dispute' => __('This order can no longer be disputed.')]);
            }

            $previousStatus = $locked->status->value;

            $locked->forceFill([
                'status' => OrderStatus::Disputed,
                'auto_complete_at' => null,
            ])->save();

            $locked->recordEvent(
                actorId: $opener->id,
                type: 'dispute_opened',
                summary: "Dispute opened by {$role}: ".trim($summary),
            );

            /** @var Dispute $created */
            $created = Dispute::query()->create([
                'dispute_number' => Dispute::generateDisputeNumber(),
                'order_id' => $locked->id,
                'opened_by' => $opener->id,
                'buyer_id' => $locked->buyer_id,
                'seller_id' => $locked->seller_id,
                'reason_category' => $reasonCategory,
                'summary' => trim($summary),
                'description' => trim($description),
                'previous_target_status' => $previousStatus,
                'escrow_amount_cents' => $payment->amount_cents,
                'status' => DisputeStatus::Open,
            ]);

            return $created;
        });

        $this->attachInitialEvidence($dispute, $opener, $role, $description, $files);
        $this->notifyParties($dispute, $opener);

        return $dispute;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function forMilestone(
        Contract $contract,
        ContractMilestone $milestone,
        User $opener,
        string $reasonCategory,
        string $summary,
        string $description,
        array $files = [],
    ): Dispute {
        if ($contract->buyer_id !== $opener->id && $contract->seller_id !== $opener->id) {
            throw ValidationException::withMessages(['dispute' => __('You are not authorized to dispute this contract.')]);
        }

        if ($milestone->contract_id !== $contract->id || $contract->status !== ContractStatus::Active) {
            throw ValidationException::withMessages(['dispute' => __('Only active contracts can enter dispute mediation.')]);
        }

        if (! in_array($milestone->status, [MilestoneStatus::Funded, MilestoneStatus::Submitted, MilestoneStatus::RevisionRequested], true)) {
            throw ValidationException::withMessages(['dispute' => __('Selected milestone has no active escrow funds held.')]);
        }

        if ($contract->dispute()->whereNotIn('status', [DisputeStatus::Resolved->value, DisputeStatus::Closed->value])->exists()) {
            throw ValidationException::withMessages(['dispute' => __('An active dispute already exists on this contract.')]);
        }

        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('contract_milestone_id', $milestone->id)
            ->where('status', PaymentStatus::Succeeded->value)
            ->first();

        if ($payment === null) {
            throw ValidationException::withMessages(['dispute' => __('No captured escrow payment found for this milestone.')]);
        }

        $role = $contract->buyer_id === $opener->id ? 'buyer' : 'seller';

        /** @var Dispute $dispute */
        $dispute = DB::transaction(function () use ($contract, $milestone, $opener, $reasonCategory, $summary, $description, $payment) {
            /** @var Contract $lockedContract */
            $lockedContract = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

            if ($lockedContract->status !== ContractStatus::Active) {
                throw ValidationException::withMessages(['dispute' => __('Contract is not in an active state.')]);
            }

            $previousStatus = $lockedContract->status->value;
            $lockedContract->forceFill(['status' => ContractStatus::Disputed])->save();

            /** @var Dispute $created */
            $created = Dispute::query()->create([
                'dispute_number' => Dispute::generateDisputeNumber(),
                'contract_id' => $lockedContract->id,
                'contract_milestone_id' => $milestone->id,
                'opened_by' => $opener->id,
                'buyer_id' => $lockedContract->buyer_id,
                'seller_id' => $lockedContract->seller_id,
                'reason_category' => $reasonCategory,
                'summary' => trim($summary),
                'description' => trim($description),
                'previous_target_status' => $previousStatus,
                'escrow_amount_cents' => $payment->amount_cents,
                'status' => DisputeStatus::Open,
            ]);

            return $created;
        });

        $this->attachInitialEvidence($dispute, $opener, $role, $description, $files);
        $this->notifyParties($dispute, $opener);

        return $dispute;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function attachInitialEvidence(
        Dispute $dispute,
        User $opener,
        string $role,
        string $body,
        array $files,
    ): void {
        $stored = [];
        foreach ($files as $file) {
            $path = $file->store("disputes/{$dispute->id}", 'local');
            $stored[] = [
                'disk' => 'local',
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                'mime_type' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                'size_bytes' => (int) $file->getSize(),
            ];
        }

        $dispute->evidence()->create([
            'user_id' => $opener->id,
            'author_role' => $role,
            'is_internal_note' => false,
            'body' => trim($body),
            'attachments' => $stored !== [] ? $stored : null,
        ]);
    }

    private function notifyParties(Dispute $dispute, User $opener): void
    {
        $counterpartyId = $opener->id === $dispute->buyer_id ? $dispute->seller_id : $dispute->buyer_id;
        $counterparty = User::query()->find($counterpartyId);
        $counterparty?->notify(new MarketplaceAlert(
            category: 'orders',
            title: "Dispute Opened ({$dispute->dispute_number})",
            body: "{$opener->name} opened a dispute: \"{$dispute->summary}\". Please submit your response & evidence.",
            actionUrl: route('disputes.show', $dispute->id, absolute: false),
            actionLabel: 'Open Resolution Center',
            meta: ['dispute_id' => $dispute->id],
        ));
    }
}
