<?php

namespace App\Console\Commands;

use App\Actions\Orders\CompleteOrderAction;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Console\Command;

class AutoCompleteDeliveredOrders extends Command
{
    protected $signature = 'orders:auto-complete';

    protected $description = 'Automatically complete delivered gig orders whose review window has expired and release escrow.';

    public function handle(CompleteOrderAction $completeOrder): int
    {
        $dueOrders = Order::query()
            ->where('status', OrderStatus::Delivered->value)
            ->whereNotNull('auto_complete_at')
            ->where('auto_complete_at', '<=', now())
            ->get();

        $completedCount = 0;

        foreach ($dueOrders as $order) {
            $result = $completeOrder->execute($order, actorId: null, autoCompleted: true);
            if ($result->status === OrderStatus::Completed) {
                $completedCount++;
            }
        }

        $this->info("Auto-completed {$completedCount} delivered order(s).");

        return self::SUCCESS;
    }
}
