<?php

namespace App\Actions\Gigs;

use App\Enums\GigExtraType;
use App\Enums\GigPackageTier;
use App\Models\Gig;
use Illuminate\Support\Facades\DB;

class SaveGigStep2Pricing
{
    /**
     * @param  array{
     *     has_three_packages: bool,
     *     packages: array<string, array{
     *         name: string,
     *         description: string,
     *         delivery_days: int,
     *         revisions: int|null,
     *         price_dollars: int,
     *         features?: array<string, bool|int>
     *     }>,
     *     extras?: list<array{
     *         type: string,
     *         package_tier?: string|null,
     *         title: string,
     *         description?: string|null,
     *         price_dollars: int,
     *         extra_days: int,
     *         is_enabled?: bool
     *     }>
     * }  $data
     */
    public function handle(Gig $gig, array $data): Gig
    {
        return DB::transaction(function () use ($gig, $data) {
            $hasThree = (bool) $data['has_three_packages'];
            $minPriceCents = null;

            foreach (GigPackageTier::cases() as $tier) {
                $isActive = $tier === GigPackageTier::Basic || $hasThree;
                $input = $data['packages'][$tier->value] ?? null;

                if (! $isActive || ! $input) {
                    $gig->packages()->where('tier', $tier->value)->update(['is_active' => false]);

                    continue;
                }

                $priceCents = (int) $input['price_dollars'] * 100;
                $minPriceCents = $minPriceCents === null ? $priceCents : min($minPriceCents, $priceCents);

                $gig->packages()->updateOrCreate(
                    ['tier' => $tier->value],
                    [
                        'name' => trim($input['name']),
                        'description' => trim($input['description']),
                        'delivery_days' => (int) $input['delivery_days'],
                        'revisions' => $input['revisions'] === null ? null : (int) $input['revisions'],
                        'price_cents' => $priceCents,
                        'features' => $input['features'] ?? [],
                        'is_active' => true,
                    ],
                );
            }

            $gig->extras()->delete();
            foreach ($data['extras'] ?? [] as $index => $extra) {
                $gig->extras()->create([
                    'type' => GigExtraType::from($extra['type']),
                    'package_tier' => ! empty($extra['package_tier']) ? GigPackageTier::from($extra['package_tier']) : null,
                    'title' => trim($extra['title']),
                    'description' => isset($extra['description']) ? trim((string) $extra['description']) : null,
                    'price_cents' => (int) $extra['price_dollars'] * 100,
                    'extra_days' => (int) $extra['extra_days'],
                    'is_enabled' => $extra['is_enabled'] ?? true,
                    'sort_order' => (int) $index,
                ]);
            }

            $gig->fill([
                'has_three_packages' => $hasThree,
                'min_price_cents' => $minPriceCents,
            ]);
            $gig->markStepCompleted(2);
            $gig->save();

            return $gig->fresh(['packages', 'extras']) ?? $gig;
        });
    }
}
