<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\EscrowLedgerService;
use App\Services\Reputation\SellerLevelEngine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CompleteOrderAction
{
    public function __construct(
        private readonly EscrowLedgerService $ledger,
        private readonly SellerLevelEngine $levelEngine,
    ) {}

    public function execute(Order $order, ?int $actorId = null, bool $autoCompleted = false): Order
    {
        $newlyCompleted = false;

        /** @var Order $completedOrder */
        $completedOrder = DB::transaction(function () use ($order, $actorId, $autoCompleted, &$newlyCompleted) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Delivered) {
                return $locked;
            }

            $newlyCompleted = true;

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

        if ($newlyCompleted) {
            $seller = User::query()->find($completedOrder->seller_id);
            if ($seller !== null) {
                $this->levelEngine->evaluateSeller($seller);
                $seller->notify(new MarketplaceAlert(
                    category: 'orders',
                    title: "Order {$completedOrder->order_number} Completed",
                    body: 'Escrow funds have been released to your pending clearance wallet.',
                    actionUrl: route('orders.show', $completedOrder, absolute: false),
                    actionLabel: 'View Earnings',
                    meta: ['order_id' => $completedOrder->id],
                ));
            }
        }

        return $completedOrder;
    }
}
