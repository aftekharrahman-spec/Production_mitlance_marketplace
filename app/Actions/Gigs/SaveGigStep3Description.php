<?php

namespace App\Actions\Gigs;

use App\Enums\GigStatus;
use App\Models\Gig;
use App\Services\HtmlSanitizer;
use Illuminate\Support\Facades\DB;

class SaveGigStep3Description
{
    public function __construct(private HtmlSanitizer $sanitizer) {}

    /**
     * @param  array{
     *     description_html: string,
     *     faqs?: list<array{question: string, answer: string}>
     * }  $data
     */
    public function handle(Gig $gig, array $data): Gig
    {
        $cleanHtml = $this->sanitizer->sanitize($data['description_html']);
        $plainText = $this->sanitizer->toPlainText($cleanHtml);

        return DB::transaction(function () use ($gig, $cleanHtml, $plainText, $data) {
            $changed = $gig->description_text !== $plainText;

            $gig->fill([
                'description_html' => $cleanHtml,
                'description_text' => $plainText,
            ]);

            if ($changed && $gig->status === GigStatus::Active) {
                $gig->forceFill(['status' => GigStatus::PendingReview]);
            }

            $gig->markStepCompleted(3);
            $gig->save();

            $gig->faqs()->delete();
            foreach ($data['faqs'] ?? [] as $index => $faq) {
                $gig->faqs()->create([
                    'question' => trim($faq['question']),
                    'answer' => trim($faq['answer']),
                    'sort_order' => (int) $index,
                ]);
            }

            return $gig->fresh(['faqs']) ?? $gig;
        });
    }
}
