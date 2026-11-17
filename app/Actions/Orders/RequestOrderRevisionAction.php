<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\OrderRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestOrderRevisionAction
{
    public function execute(Order $order, User $buyer, string $reason): OrderRevision
    {
        return DB::transaction(function () use ($order, $buyer, $reason) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Delivered) {
                throw ValidationException::withMessages([
                    'revision' => __('Revisions can only be requested after a delivery has been submitted.'),
                ]);
            }

            if (! $locked->hasRemainingRevisions()) {
                throw ValidationException::withMessages([
                    'revision' => __('All included package revisions have already been used.'),
                ]);
            }

            /** @var OrderDelivery|null $latestDelivery */
            $latestDelivery = $locked->deliveries()->orderByDesc('version')->first();

            /** @var OrderRevision $revision */
            $revision = $locked->revisions()->create([
                'buyer_id' => $buyer->id,
                'delivery_id' => $latestDelivery?->id,
                'reason' => trim($reason),
            ]);

            $locked->forceFill([
                'status' => OrderStatus::RevisionRequested,
                'revisions_used' => $locked->revisions_used + 1,
                'auto_complete_at' => null,
            ])->save();

            $locked->recordEvent(
                actorId: $buyer->id,
                type: 'revision_requested',
                summary: "Buyer requested revision #{$locked->revisions_used}.",
            );

            return $revision;
        });
    }
}
