<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CompleteOrderAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
    ) {}

    public function execute(Order $order, ?int $actorId = null, bool $autoCompleted = false): Order
    {
        return DB::transaction(function () use ($order, $actorId, $autoCompleted) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Delivered) {
                return $locked;
            }

            $locked->forceFill([
                'status' => OrderStatus::Completed,
                'completed_at' => CarbonImmutable::now(),
                'auto_complete_at' => null,
            ])->save();

            $this->ledger->releaseEscrowToSeller($locked);

            SellerProfile::query()->where('user_id', $locked->seller_id)->increment('completed_orders_count');

            $locked->recordEvent(
                actorId: $actorId,
                type: $autoCompleted ? 'order_auto_completed' : 'order_completed',
                summary: $autoCompleted
                    ? 'Order automatically completed after review window elapsed; escrow released to seller.'
                    : 'Buyer accepted delivery and completed the order; escrow released to seller.',
            );

            return $locked;
        });
    }
}
