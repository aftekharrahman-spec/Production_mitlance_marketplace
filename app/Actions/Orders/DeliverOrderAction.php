<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\PlatformSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliverOrderAction
{
    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function execute(Order $order, User $seller, string $message, array $files = []): OrderDelivery
    {
        return DB::transaction(function () use ($order, $seller, $message, $files) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [OrderStatus::InProgress, OrderStatus::RevisionRequested], true)) {
                throw ValidationException::withMessages([
                    'delivery' => __('This order is not currently awaiting a delivery.'),
                ]);
            }

            $storedFiles = [];
            foreach ($files as $file) {
                $path = $file->store("orders/{$locked->id}/deliveries", 'local');
                $storedFiles[] = [
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                    'mime_type' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                    'size_bytes' => (int) $file->getSize(),
                ];
            }

            $locked->deliveries()->update(['is_final' => false]);
            $nextVersion = ((int) $locked->deliveries()->max('version')) + 1;

            /** @var OrderDelivery $delivery */
            $delivery = $locked->deliveries()->create([
                'seller_id' => $seller->id,
                'version' => $nextVersion,
                'message' => trim($message),
                'files' => $storedFiles !== [] ? $storedFiles : null,
                'is_final' => true,
            ]);

            $now = CarbonImmutable::now();
            $autoCompleteDays = PlatformSetting::feeSchedule()['auto_complete_days'];

            $locked->forceFill([
                'status' => OrderStatus::Delivered,
                'delivered_at' => $now,
                'auto_complete_at' => $now->addDays($autoCompleteDays),
            ])->save();

            $locked->recordEvent(
                actorId: $seller->id,
                type: 'order_delivered',
                summary: "Seller submitted Delivery v{$nextVersion}.",
                meta: ['delivery_id' => $delivery->id, 'version' => $nextVersion],
            );

            return $delivery;
        });
    }
}
