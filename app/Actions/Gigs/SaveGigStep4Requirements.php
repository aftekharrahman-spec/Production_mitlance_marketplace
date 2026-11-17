<?php

namespace App\Actions\Gigs;

use App\Enums\GigRequirementType;
use App\Models\Gig;
use Illuminate\Support\Facades\DB;

class SaveGigStep4Requirements
{
    /**
     * @param  array{
     *     requirements?: list<array{
     *         question: string,
     *         type: string,
     *         options?: list<string>|null,
     *         allow_multiple?: bool,
     *         is_required?: bool
     *     }>
     * }  $data
     */
    public function handle(Gig $gig, array $data): Gig
    {
        return DB::transaction(function () use ($gig, $data) {
            $gig->requirements()->delete();

            foreach ($data['requirements'] ?? [] as $index => $req) {
                $type = GigRequirementType::from($req['type']);
                $options = $type === GigRequirementType::MultipleChoice
                    ? array_values(array_filter(array_map('trim', $req['options'] ?? []), fn ($o) => $o !== ''))
                    : null;

                $gig->requirements()->create([
                    'question' => trim($req['question']),
                    'type' => $type,
                    'options' => $options,
                    'allow_multiple' => $type === GigRequirementType::MultipleChoice && (bool) ($req['allow_multiple'] ?? false),
                    'is_required' => (bool) ($req['is_required'] ?? true),
                    'sort_order' => (int) $index,
                ]);
            }

            $gig->markStepCompleted(4);
            $gig->save();

            return $gig->fresh(['requirements']) ?? $gig;
        });
    }
}
