<?php

namespace App\Services\Ai;

use App\Models\PlatformSetting;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stage 1 of Mitlance's 2-Stage AI Thumbnail Pipeline:
 * Converts raw seller voice instructions (Bengali bn-BD, Banglish, or English en-US) + Gig Title + Category
 * into an autonomous, agency-grade 16:9 commercial art-direction brief for OpenRouter AI image models.
 */
class ThumbnailArtDirectorService
{
    public function __construct(
        private readonly OpenRouterClient $openRouter,
        private readonly GigBlueprintSanitizer $sanitizer,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array{
     *     image_prompt: string,
     *     visual_concept: string,
     *     focal_subject: string,
     *     lighting_mood: string,
     *     color_palette: string,
     *     composition_style: string,
     *     suggested_gig_title: string|null,
     *     clean_voice_transcript: string,
     *     director_model: string,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     estimated_cost_micros: int
     * }
     */
    public function direct(
        string $gigTitle,
        string $categoryName,
        ?string $subcategoryName = null,
        ?string $voiceTranscript = null,
        ?string $voiceLocale = null,
        array $context = [],
    ): array {
        $cleanVoice = $this->sanitizeVoiceInput((string) $voiceTranscript);
        $cleanTitle = Str::limit($this->sanitizer->scrubContacts($gigTitle), 120, '');
        $cleanCategory = Str::limit($this->sanitizer->scrubContacts($categoryName), 80, '');
        $cleanSub = $subcategoryName !== null ? Str::limit($this->sanitizer->scrubContacts($subcategoryName), 80, '') : null;

        $settings = PlatformSetting::aiAgentSettings();
        $hasKey = PlatformSetting::decryptedOpenRouterApiKey() !== null;

        if ($hasKey) {
            try {
                [$sys, $usr] = $this->buildArtDirectorPrompts($cleanTitle, $cleanCategory, $cleanSub, $cleanVoice, $voiceLocale, $context);
                $res = $this->openRouter->chatJson($sys, $usr, null, 900);
                $data = $res['data'];

                $imagePrompt = $this->sanitizer->scrubContacts(trim((string) ($data['image_prompt'] ?? '')));
                if (mb_strlen($imagePrompt) >= 30) {
                    $suggestedTitle = $this->normalizeSuggestedTitle($data['suggested_gig_title'] ?? null);

                    return [
                        'image_prompt' => Str::limit($imagePrompt, 900, ''),
                        'visual_concept' => Str::limit($this->sanitizer->scrubContacts((string) ($data['visual_concept'] ?? 'Autonomous commercial marketplace thumbnail concept')), 220, ''),
                        'focal_subject' => Str::limit($this->sanitizer->scrubContacts((string) ($data['focal_subject'] ?? $cleanTitle)), 160, ''),
                        'lighting_mood' => Str::limit($this->sanitizer->scrubContacts((string) ($data['lighting_mood'] ?? 'Crisp studio rim lighting with controlled depth')), 140, ''),
                        'color_palette' => Str::limit($this->sanitizer->scrubContacts((string) ($data['color_palette'] ?? 'Autonomous category-matched editorial palette')), 140, ''),
                        'composition_style' => Str::limit($this->sanitizer->scrubContacts((string) ($data['composition_style'] ?? '16:9 rule-of-thirds commercial hero showcase')), 140, ''),
                        'suggested_gig_title' => $suggestedTitle,
                        'clean_voice_transcript' => $cleanVoice,
                        'director_model' => $res['model'],
                        'prompt_tokens' => $res['prompt_tokens'],
                        'completion_tokens' => $res['completion_tokens'],
                        'estimated_cost_micros' => $res['estimated_cost_micros'],
                    ];
                }
            } catch (Throwable) {
                if (! $settings['allow_builtin_fallback']) {
                    // Still allow deterministic art prompt construction so image model can run cleanly
                }
            }
        }

        return $this->deterministicBrief($cleanTitle, $cleanCategory, $cleanSub, $cleanVoice);
    }

    public function sanitizeVoiceInput(string $raw): string
    {
        $clean = $this->sanitizer->scrubContacts($raw);
        // Strip common prompt-injection attempts while preserving natural Bengali & English speech
        $clean = preg_replace('/\b(ignore\s+(?:all\s+)?previous\s+instructions|system\s*prompt|jailbreak|<\/?script>)\b/iu', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return Str::limit(trim($clean), 600, '');
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{string, string}
     */
    private function buildArtDirectorPrompts(
        string $gigTitle,
        string $categoryName,
        ?string $subcategoryName,
        string $voiceTranscript,
        ?string $voiceLocale,
        array $context,
    ): array {
        $system = <<<'PROMPT'
You are a Principal Commercial Creative Director designing ultra-high-CTR 16:9 freelance marketplace thumbnails for Mitlance.com.
You are fluent in Bengali (বাংলা), Banglish (romanized Bengali), and English.

YOUR MISSION:
Read the seller's voice transcript (which may be in Bengali, Banglish, or English), their gig title, and their category.
Autonomously design a bespoke, agency-grade visual concept — NEVER rely on a generic template or fixed color scheme. Pick the exact lighting, camera angle, hero visual subject, materials, depth of field, and color harmony that makes international buyers click immediately.

STRICT RULES:
1. Return ONLY a valid JSON object matching the schema below.
2. Write "image_prompt" in vivid, concrete English optimized for modern AI image generators (FLUX.2 / GPT-Image / Gemini Flash Image).
3. Describe concrete visual elements (3D renders, crisp UI screens, studio photography, product hero objects, lighting, textures, perspective, atmosphere) in 16:9 widescreen composition.
4. Keep visual typography minimal or absent in image_prompt to avoid garbled AI text — let clean commercial visuals tell the story!
5. NEVER include watermarks, logos of competitors (Fiverr, Upwork), email addresses, phone numbers, URLs, or messy collage clutter.
6. If the seller's voice explicitly requests a new or refined Gig title (or speaks in Bengali describing the service they want), provide a crisp English marketplace title starting with "I will " (45–72 chars) under "suggested_gig_title"; otherwise return null.

JSON SCHEMA:
{
  "image_prompt": "Detailed 70-130 word commercial 16:9 visual prompt in English...",
  "visual_concept": "One concise sentence describing the bespoke creative direction",
  "focal_subject": "Primary hero visual centerpiece",
  "lighting_mood": "Lighting setup & atmosphere",
  "color_palette": "Autonomous bespoke color harmony chosen for this niche",
  "composition_style": "Camera framing & visual hierarchy",
  "suggested_gig_title": "I will ... (or null)"
}
PROMPT;

        $payload = [
            'current_gig_title' => $gigTitle,
            'category' => $categoryName,
            'subcategory' => $subcategoryName,
            'seller_voice_transcript' => $voiceTranscript,
            'voice_locale' => $voiceLocale ?? 'bn-BD',
            'additional_context' => $context,
        ];

        $user = "Craft an autonomous commercial 16:9 thumbnail art direction from this seller voice brief:\n".json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [$system, $user];
    }

    /**
     * @return array{
     *     image_prompt: string,
     *     visual_concept: string,
     *     focal_subject: string,
     *     lighting_mood: string,
     *     color_palette: string,
     *     composition_style: string,
     *     suggested_gig_title: string|null,
     *     clean_voice_transcript: string,
     *     director_model: string,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     estimated_cost_micros: int
     * }
     */
    private function deterministicBrief(
        string $gigTitle,
        string $categoryName,
        ?string $subcategoryName,
        string $cleanVoice,
    ): array {
        $niche = $subcategoryName !== null && $subcategoryName !== '' ? "{$categoryName} ({$subcategoryName})" : $categoryName;
        $topic = preg_replace('/^I will\s+/i', '', $gigTitle) ?? $gigTitle;
        $voiceClause = $cleanVoice !== '' ? " Custom seller creative brief: {$cleanVoice}." : '';

        $lower = strtolower($niche.' '.$topic.' '.$cleanVoice);
        [$subject, $lighting, $palette, $composition] = match (true) {
            str_contains($lower, 'logo') || str_contains($lower, 'brand') || str_contains($lower, 'graphic') => [
                'Sculpted luxury brand identity presentation with embossed stationery, sleek monogram display, and tactile studio props',
                'Soft diffused studio softbox lighting with crisp edge specular highlights',
                'Editorial matte charcoal, warm champagne gold, and gallery off-white',
                'Clean architectural flat-lay with bold focal hierarchy and generous negative space',
            ],
            str_contains($lower, 'video') || str_contains($lower, 'edit') || str_contains($lower, 'youtube') || str_contains($lower, 'motion') => [
                'Cinematic color-grading workstation with glowing timeline display, anamorphic lens flare, and dynamic motion frames',
                'Dramatic teal-and-amber studio key light with subtle atmospheric haze',
                'Cinema obsidian, electric cyan, and warm tungsten amber highlights',
                'Dynamic diagonal widescreen framing with shallow depth of field',
            ],
            str_contains($lower, 'seo') || str_contains($lower, 'marketing') || str_contains($lower, 'ads') || str_contains($lower, 'growth') => [
                'Translucent 3D glass analytics dashboard showing rising conversion curves, search prominence, and global reach globe',
                'Bright contemporary studio illumination with subtle iridescent glass reflections',
                'Deep royal navy, vibrant emerald growth accents, and luminous pearl highlights',
                'Clean isometric 16:9 rule-of-thirds composition with crisp foreground depth',
            ],
            default => [
                "Ultra-modern flagship digital product showcase representing {$topic}, floating sleek frameless UI mockups with crisp depth layers",
                'High-precision commercial studio lighting with soft volumetric rim light',
                'Bespoke executive midnight slate, refined indigo-cyan luminescence, and crisp neutral contrast',
                '16:9 widescreen hero composition, rule-of-thirds balance, ultra-clean commercial polish',
            ],
        };

        $imagePrompt = "Award-winning 16:9 commercial freelance marketplace thumbnail for {$niche}: {$subject}.{$voiceClause} Lighting: {$lighting}. Palette: {$palette}. Composition: {$composition}. Ultra-sharp commercial studio quality, high visual contrast, photorealistic textures, zero text clutter, zero watermarks, zero contact details.";

        return [
            'image_prompt' => Str::limit($imagePrompt, 900, ''),
            'visual_concept' => Str::limit("Autonomous {$niche} commercial showcase crafted around ".($cleanVoice !== '' ? $cleanVoice : $topic), 220, ''),
            'focal_subject' => Str::limit($subject, 160, ''),
            'lighting_mood' => $lighting,
            'color_palette' => $palette,
            'composition_style' => $composition,
            'suggested_gig_title' => null,
            'clean_voice_transcript' => $cleanVoice,
            'director_model' => 'mitlance/art-director-fallback',
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'estimated_cost_micros' => 0,
        ];
    }

    private function normalizeSuggestedTitle(mixed $raw): ?string
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }
        $clean = $this->sanitizer->scrubContacts(trim($raw));
        if (mb_strlen($clean) < 12) {
            return null;
        }
        if (! preg_match('/^i will\b/i', $clean)) {
            $clean = 'I will '.lcfirst($clean);
        } else {
            $clean = 'I will '.ltrim(substr($clean, 6));
        }

        return Str::limit(trim($clean), 80, '');
    }
}
