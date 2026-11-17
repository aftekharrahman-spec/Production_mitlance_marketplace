<?php

namespace App\Actions\Gigs;

use App\Enums\GigStatus;
use App\Models\Gig;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveGigStep1Overview
{
    /**
     * @param  array{
     *     title: string,
     *     category_id: int,
     *     subcategory_id: int,
     *     service_type_id?: int|null,
     *     metadata?: array<int, list<int>>,
     *     tags: list<string>
     * }  $data
     *
     * @throws ValidationException
     */
    public function handle(User $seller, array $data, ?Gig $gig = null): Gig
    {
        return DB::transaction(function () use ($seller, $data, $gig) {
            if (! $gig) {
                $currentCount = $seller->gigs()
                    ->whereIn('status', array_map(
                        fn (GigStatus $s) => $s->value,
                        array_filter(GigStatus::cases(), fn (GigStatus $s) => $s->countsTowardLimit()),
                    ))
                    ->count();

                $limit = $seller->sellerLevel()->maxActiveGigs();
                if ($currentCount >= $limit) {
                    throw ValidationException::withMessages([
                        'title' => __('You have reached your limit of :limit gigs for your current seller level.', ['limit' => $limit]),
                    ]);
                }

                $gig = new Gig(['user_id' => $seller->id]);
                $gig->slug = $this->uniqueSlug($seller, $data['title']);
            }

            $coreChanged = $gig->exists && (
                $gig->title !== $data['title']
                || $gig->category_id !== $data['category_id']
                || $gig->subcategory_id !== $data['subcategory_id']
            );

            $gig->fill([
                'title' => $data['title'],
                'category_id' => $data['category_id'],
                'subcategory_id' => $data['subcategory_id'],
                'service_type_id' => $data['service_type_id'] ?? null,
            ]);

            if ($coreChanged && $gig->status === GigStatus::Active) {
                $gig->forceFill(['status' => GigStatus::PendingReview]);
            }

            $gig->markStepCompleted(1);
            $gig->save();

            // Replace metadata values cleanly.
            $gig->metadataValues()->delete();
            foreach ($data['metadata'] ?? [] as $attributeId => $optionIds) {
                foreach (array_unique($optionIds) as $optionId) {
                    $gig->metadataValues()->create([
                        'attribute_id' => (int) $attributeId,
                        'option_id' => (int) $optionId,
                    ]);
                }
            }

            // Replace search tags (up to 5).
            $gig->tags()->delete();
            $seenSlugs = [];
            foreach ($data['tags'] as $rawTag) {
                $clean = trim($rawTag);
                $slug = Str::slug($clean);
                if ($slug === '' || isset($seenSlugs[$slug])) {
                    continue;
                }
                $seenSlugs[$slug] = true;
                $gig->tags()->create([
                    'tag' => $clean,
                    'slug' => $slug,
                ]);
            }

            return $gig->fresh(['metadataValues', 'tags']) ?? $gig;
        });
    }

    private function uniqueSlug(User $seller, string $title): string
    {
        $stripped = preg_replace('/^I will\s+/i', '', $title) ?? $title;
        $base = Str::limit(Str::slug($stripped) ?: 'service', 95, '');
        $slug = $base;
        $suffix = 2;

        while ($seller->gigs()->withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
