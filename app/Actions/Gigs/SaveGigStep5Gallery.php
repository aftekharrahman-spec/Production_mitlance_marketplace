<?php

namespace App\Actions\Gigs;

use App\Enums\GigMediaType;
use App\Models\Gig;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveGigStep5Gallery
{
    /**
     * @param  array{
     *     media_order?: list<int>,
     *     originality_declared: bool
     * }  $data
     *
     * @throws ValidationException
     */
    public function handle(Gig $gig, array $data): Gig
    {
        $imageCount = $gig->media()->where('type', GigMediaType::Image->value)->count();
        if ($imageCount < 1) {
            throw ValidationException::withMessages([
                'media' => __('Please upload at least 1 gig image (1280 × 769 px recommended).'),
            ]);
        }

        if (empty($data['originality_declared'])) {
            throw ValidationException::withMessages([
                'originality_declared' => __('You must confirm your gallery items are original and free of copyright infringement.'),
            ]);
        }

        return DB::transaction(function () use ($gig, $data) {
            foreach ($data['media_order'] ?? [] as $index => $mediaId) {
                $gig->media()->where('id', (int) $mediaId)->update(['sort_order' => (int) $index]);
            }

            $gig->forceFill([
                'originality_declared_at' => $gig->originality_declared_at ?? now(),
            ]);
            $gig->markStepCompleted(5);
            $gig->save();

            return $gig->fresh(['media']) ?? $gig;
        });
    }
}
