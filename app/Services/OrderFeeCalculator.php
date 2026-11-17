<?php

namespace App\Services;

use App\Models\PlatformSetting;

class OrderFeeCalculator
{
    /**
     * Calculate immutable integer-cents breakdown for a gig checkout.
     *
     * @return array{
     *     unit_price_cents: int,
     *     extras_cents: int,
     *     subtotal_cents: int,
     *     buyer_fee_cents: int,
     *     seller_commission_cents: int,
     *     seller_net_cents: int,
     *     total_cents: int,
     *     delivery_days: int
     * }
     */
    public function calculate(int $unitPriceCents, int $extrasCents, int $baseDeliveryDays, int $extraDeliveryDays = 0): array
    {
        $schedule = PlatformSetting::feeSchedule();

        $subtotal = max(0, $unitPriceCents) + max(0, $extrasCents);

        $buyerFee = (int) round($subtotal * ($schedule['buyer_fee_percent'] / 100));
        if ($subtotal < $schedule['buyer_small_order_threshold_cents']) {
            $buyerFee += $schedule['buyer_small_order_fee_cents'];
        }

        $sellerCommission = (int) round($subtotal * ($schedule['seller_commission_percent'] / 100));
        $sellerNet = max(0, $subtotal - $sellerCommission);
        $total = $subtotal + $buyerFee;

        return [
            'unit_price_cents' => $unitPriceCents,
            'extras_cents' => $extrasCents,
            'subtotal_cents' => $subtotal,
            'buyer_fee_cents' => $buyerFee,
            'seller_commission_cents' => $sellerCommission,
            'seller_net_cents' => $sellerNet,
            'total_cents' => $total,
            'delivery_days' => max(1, $baseDeliveryDays + $extraDeliveryDays),
        ];
    }
}
