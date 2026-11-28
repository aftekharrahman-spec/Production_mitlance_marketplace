<?php

namespace App\Services\Ai;

use App\Enums\GigExtraType;
use App\Enums\GigRequirementType;
use App\Models\Category;
use App\Services\HtmlSanitizer;
use Illuminate\Support\Str;

/**
 * Enforces strict schema bounds, XSS purification, off-platform contact removal,
 * real Mitlance taxonomy mapping, and monotonic pricing on every AI or user-edited Gig blueprint.
 */
class GigBlueprintSanitizer
{
    private const BANNED_TAGS = ['fiverr', 'upwork', 'freelancer', 'whatsapp', 'telegram', 'paypal', 'crypto'];

    public function __construct(
        private readonly HtmlSanitizer $htmlSanitizer,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $preferences
     * @return array{
     *     title: string,
     *     category_id: int,
     *     subcategory_id: int,
     *     service_type_id: int|null,
     *     category_name: string,
     *     subcategory_name: string,
     *     metadata: array<int, list<int>>,
     *     tags: list<string>,
     *     has_three_packages: bool,
     *     packages: array<string, array{name: string, description: string, delivery_days: int, revisions: int|null, price_dollars: int, features: array<string, bool|int>}>,
     *     extras: list<array{type: string, package_tier: string|null, title: string, description: string, price_dollars: int, extra_days: int, is_enabled: bool}>,
     *     description_html: string,
     *     faqs: list<array{question: string, answer: string}>,
     *     requirements: list<array{question: string, type: string, options: list<string>, allow_multiple: bool, is_required: bool}>,
     *     cover_prompt: string,
     *     cover_headline: string,
     *     cover_subheadline: string,
     *     visual_theme: string
     * }
     */
    public function sanitize(array $raw, array $preferences = []): array
    {
        [$category, $subcategory, $serviceTypeId, $metadata] = $this->resolveTaxonomy($raw, $preferences);

        $title = $this->sanitizeTitle((string) ($raw['title'] ?? ''), (string) ($preferences['service_summary'] ?? $subcategory->name));
        $tags = $this->sanitizeTags($raw['tags'] ?? [], $category->name, $subcategory->name);
        $packages = $this->sanitizePackages($raw['packages'] ?? [], $subcategory);
        $extras = $this->sanitizeExtras($raw['extras'] ?? [], $packages['basic']['price_dollars']);
        $descriptionHtml = $this->sanitizeDescription((string) ($raw['description_html'] ?? ($raw['description'] ?? '')), $title);
        $faqs = $this->sanitizeFaqs($raw['faqs'] ?? []);
        $requirements = $this->sanitizeRequirements($raw['requirements'] ?? []);

        $rawTheme = strtolower(trim((string) ($raw['visual_theme'] ?? ($preferences['visual_theme'] ?? 'indigo'))));
        $visualTheme = in_array($rawTheme, ['indigo', 'emerald', 'violet', 'amber', 'slate'], true) ? $rawTheme : 'indigo';

        $coverHeadline = $this->scrubContacts(trim((string) ($raw['cover_headline'] ?? '')));
        if ($coverHeadline === '') {
            $coverHeadline = Str::limit(preg_replace('/^I will\s+/i', '', $title) ?? $title, 54, '');
        } else {
            $coverHeadline = Str::limit($coverHeadline, 54, '');
        }

        $coverSubheadline = $this->scrubContacts(trim((string) ($raw['cover_subheadline'] ?? '')));
        if ($coverSubheadline === '') {
            $coverSubheadline = "{$subcategory->name} · Starting at \${$packages['basic']['price_dollars']}";
        } else {
            $coverSubheadline = Str::limit($coverSubheadline, 72, '');
        }

        $coverPrompt = $this->scrubContacts(trim((string) ($raw['cover_prompt'] ?? '')));
        if ($coverPrompt === '') {
            $coverPrompt = "Clean, minimal high-resolution commercial editorial banner (16:9) representing {$coverHeadline} in {$subcategory->name}, modern SaaS aesthetic, crisp lighting, no watermarks, no phone numbers or URLs.";
        }

        return [
            'title' => $title,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'service_type_id' => $serviceTypeId,
            'category_name' => $category->name,
            'subcategory_name' => $subcategory->name,
            'metadata' => $metadata,
            'tags' => $tags,
            'has_three_packages' => true,
            'packages' => $packages,
            'extras' => $extras,
            'description_html' => $descriptionHtml,
            'faqs' => $faqs,
            'requirements' => $requirements,
            'cover_prompt' => Str::limit($coverPrompt, 420, ''),
            'cover_headline' => $coverHeadline,
            'cover_subheadline' => $coverSubheadline,
            'visual_theme' => $visualTheme,
        ];
    }

    public function scrubContacts(string $text): string
    {
        $clean = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Remove email addresses
        $clean = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '', $clean) ?? $clean;
        // Remove external URLs and bare domains
        $clean = preg_replace('/(?:https?:\/\/\S+|www\.\S+|\b[a-z0-9-]+\.(?:com|net|org|io|co|me|dev|app|gg|ly|info|biz)\b)/i', '', $clean) ?? $clean;
        // Remove phone numbers (8+ digits with separators)
        $clean = preg_replace('/(?:\+?\d[\s().-]*){8,}/', '', $clean) ?? $clean;
        // Remove off-platform messaging apps
        $clean = preg_replace('/\b(whatsapp|telegram|signal|skype|wechat|viber)\b/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    private function sanitizeTitle(string $raw, string $fallbackTopic): string
    {
        $clean = $this->scrubContacts($raw);
        $clean = preg_replace('/[!?.]+$/', '', $clean) ?? $clean;
        $clean = trim($clean);

        if ($clean === '') {
            $clean = 'I will deliver professional '.Str::limit($this->scrubContacts($fallbackTopic) ?: 'digital services', 52, '');
        }

        if (preg_match('/^i will\b/i', $clean)) {
            $clean = 'I will '.ltrim(substr($clean, 6));
        } else {
            $clean = 'I will '.lcfirst($clean);
        }

        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);

        if (mb_strlen($clean) > 80) {
            $clean = rtrim(mb_substr($clean, 0, 80));
            $lastSpace = mb_strrpos($clean, ' ');
            if ($lastSpace !== false && $lastSpace >= 40) {
                $clean = mb_substr($clean, 0, $lastSpace);
            }
        }

        if (mb_strlen($clean) < 15) {
            $clean = Str::limit($clean.' with production quality', 80, '');
        }

        return $clean;
    }

    /**
     * @return list<string>
     */
    private function sanitizeTags(mixed $rawTags, string $categoryName, string $subcategoryName): array
    {
        $candidates = is_array($rawTags) ? $rawTags : [];
        $fallbackSeeds = array_merge(
            preg_split('/[\s&\/,-]+/', $subcategoryName, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            preg_split('/[\s&\/,-]+/', $categoryName, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            ['freelance expert', 'custom service', 'fast delivery'],
        );

        $tags = [];
        $seen = [];

        foreach (array_merge($candidates, $fallbackSeeds) as $item) {
            if (! is_string($item)) {
                continue;
            }
            $clean = strtolower($this->scrubContacts($item));
            $clean = preg_replace('/[^a-z0-9 ]+/', ' ', $clean) ?? '';
            $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
            $clean = Str::limit($clean, 20, '');
            $clean = trim($clean);

            if (strlen($clean) < 2 || isset($seen[$clean]) || in_array($clean, self::BANNED_TAGS, true)) {
                continue;
            }

            $seen[$clean] = true;
            $tags[] = $clean;
            if (count($tags) >= 5) {
                break;
            }
        }

        return $tags !== [] ? $tags : ['custom service', 'professional', 'fast delivery'];
    }

    /**
     * @return array<string, array{name: string, description: string, delivery_days: int, revisions: int|null, price_dollars: int, features: array<string, bool|int>}>
     */
    private function sanitizePackages(mixed $rawPackages, Category $subcategory): array
    {
        $src = is_array($rawPackages) ? $rawPackages : [];
        $defaults = [
            'basic' => [
                'name' => 'Starter Essentials',
                'description' => 'Focused core deliverable built cleanly for quick launch and validation.',
                'delivery_days' => 3,
                'revisions' => 2,
                'price_dollars' => 45,
            ],
            'standard' => [
                'name' => 'Growth Professional',
                'description' => 'Complete production solution with extended scope, source assets, and QA.',
                'delivery_days' => 5,
                'revisions' => 4,
                'price_dollars' => 115,
            ],
            'premium' => [
                'name' => 'Enterprise Flagship',
                'description' => 'End-to-end premium architecture, priority support, and full handoff.',
                'delivery_days' => 10,
                'revisions' => null,
                'price_dollars' => 245,
            ],
        ];

        $featureTemplates = $subcategory->packageFeatures()->get();
        $out = [];
        $prevPrice = 5;

        foreach (['basic', 'standard', 'premium'] as $idx => $tier) {
            $input = is_array($src[$tier] ?? null) ? $src[$tier] : [];
            $def = $defaults[$tier];

            $name = Str::limit($this->scrubContacts((string) ($input['name'] ?? '')) ?: $def['name'], 35, '');
            if (mb_strlen($name) < 2) {
                $name = $def['name'];
            }

            $desc = Str::limit($this->scrubContacts((string) ($input['description'] ?? '')) ?: $def['description'], 100, '');
            if (mb_strlen($desc) < 5) {
                $desc = $def['description'];
            }

            $delivery = max(1, min(90, (int) ($input['delivery_days'] ?? $def['delivery_days'])));
            $rawRev = $input['revisions'] ?? $def['revisions'];
            $revisions = ($rawRev === null || $rawRev === '' || strtolower((string) $rawRev) === 'unlimited')
                ? null
                : max(0, min(10, (int) $rawRev));

            $price = isset($input['price_dollars']) && is_numeric($input['price_dollars'])
                ? (int) round((float) $input['price_dollars'])
                : (isset($input['price_cents']) && is_numeric($input['price_cents'])
                    ? (int) round(((int) $input['price_cents']) / 100)
                    : $def['price_dollars']);
            $price = max(5, min(10000, $price));

            // Strictly enforce monotonic pricing Basic < Standard < Premium
            if ($idx > 0 && $price <= $prevPrice) {
                $price = min(10000, max($prevPrice + 15, (int) round($prevPrice * 1.8)));
            }
            $prevPrice = $price;

            $rawFeatures = is_array($input['features'] ?? null) ? $input['features'] : [];
            $cleanFeatures = [];
            foreach ($featureTemplates as $feat) {
                $val = $rawFeatures[$feat->key] ?? null;
                if ($feat->value_type === 'boolean') {
                    $cleanFeatures[$feat->key] = $val !== null ? (bool) $val : ($idx >= 1);
                } else {
                    $maxV = max(1, (int) ($feat->max_value ?? 10));
                    $defaultNum = min($maxV, ($idx + 1) * 2);
                    $cleanFeatures[$feat->key] = is_numeric($val) ? max(1, min($maxV, (int) $val)) : $defaultNum;
                }
            }

            $out[$tier] = [
                'name' => $name,
                'description' => $desc,
                'delivery_days' => $delivery,
                'revisions' => $revisions,
                'price_dollars' => $price,
                'features' => $cleanFeatures,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{type: string, package_tier: string|null, title: string, description: string, price_dollars: int, extra_days: int, is_enabled: bool}>
     */
    private function sanitizeExtras(mixed $rawExtras, int $basicPriceDollars): array
    {
        $items = is_array($rawExtras) ? $rawExtras : [];
        $validTypes = array_map(fn (GigExtraType $e) => $e->value, GigExtraType::cases());
        $clean = [];

        foreach (array_slice($items, 0, 5) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $type = is_string($item['type'] ?? null) && in_array($item['type'], $validTypes, true)
                ? $item['type']
                : GigExtraType::Custom->value;
            $title = Str::limit($this->scrubContacts((string) ($item['title'] ?? '')), 40, '');
            if (mb_strlen($title) < 2) {
                continue;
            }
            $desc = Str::limit($this->scrubContacts((string) ($item['description'] ?? '')), 120, '');
            $price = max(5, min(2000, (int) ($item['price_dollars'] ?? max(15, (int) round($basicPriceDollars * 0.35)))));
            $days = max(-30, min(30, (int) ($item['extra_days'] ?? ($type === GigExtraType::ExtraFastDelivery->value ? -1 : 1))));

            $clean[] = [
                'type' => $type,
                'package_tier' => null,
                'title' => $title,
                'description' => $desc,
                'price_dollars' => $price,
                'extra_days' => $days,
                'is_enabled' => true,
            ];
        }

        if ($clean === []) {
            $clean = [
                [
                    'type' => GigExtraType::ExtraFastDelivery->value,
                    'package_tier' => null,
                    'title' => 'Priority 24-48h Express Delivery',
                    'description' => 'Move your project to the front of my active queue for accelerated turnaround.',
                    'price_dollars' => max(15, min(500, (int) round($basicPriceDollars * 0.45))),
                    'extra_days' => -1,
                    'is_enabled' => true,
                ],
                [
                    'type' => GigExtraType::SourceFiles->value,
                    'package_tier' => null,
                    'title' => 'Editable Source & Commercial Files',
                    'description' => 'Full editable master files with clean documentation for your internal team.',
                    'price_dollars' => max(20, min(500, (int) round($basicPriceDollars * 0.55))),
                    'extra_days' => 1,
                    'is_enabled' => true,
                ],
            ];
        }

        return $clean;
    }

    private function sanitizeDescription(string $rawHtml, string $title): string
    {
        // First strip scripts/iframes + contact leaks while preserving allowed structural tags
        $withoutScripts = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $rawHtml) ?? $rawHtml;
        $withoutEmails = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '', $withoutScripts) ?? $withoutScripts;
        $withoutUrls = preg_replace('/(?:https?:\/\/[^\s<]+|www\.[^\s<]+)/i', '', $withoutEmails) ?? $withoutEmails;
        $withoutPhones = preg_replace('/(?:\+?\d[\s().-]*){8,}/', '', $withoutUrls) ?? $withoutUrls;
        $withoutApps = preg_replace('/\b(whatsapp|telegram|signal|skype|wechat|viber)\b/i', '', $withoutPhones) ?? $withoutPhones;

        $purified = $this->htmlSanitizer->sanitize($withoutApps);
        $plain = $this->htmlSanitizer->toPlainText($purified);

        if (mb_strlen($plain) < 120) {
            $purified = '<h3>What You Will Receive</h3>'
                .'<p>'.e($title).' engineered for clarity, reliability, and measurable business outcomes on Mitlance.</p>'
                .'<ul>'
                .'<li><strong>Structured Discovery:</strong> Clear milestone alignment before production begins.</li>'
                .'<li><strong>Production-Ready Deliverables:</strong> Clean, documented output ready for immediate launch.</li>'
                .'<li><strong>Dedicated Communication:</strong> Transparent updates and responsive revisions inside Mitlance Escrow.</li>'
                .'</ul>'
                .'<h4>Why Choose This Service?</h4>'
                .'<p>Every package is scoped with transparent turnaround times, high quality standards, and commercial-grade execution so you ship with complete confidence.</p>';
        }

        return $purified;
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    private function sanitizeFaqs(mixed $rawFaqs): array
    {
        $items = is_array($rawFaqs) ? $rawFaqs : [];
        $clean = [];

        foreach (array_slice($items, 0, 6) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $q = Str::limit($this->scrubContacts((string) ($item['question'] ?? '')), 180, '');
            $a = Str::limit($this->scrubContacts((string) ($item['answer'] ?? '')), 500, '');
            if (mb_strlen($q) >= 8 && mb_strlen($a) >= 15) {
                $clean[] = ['question' => $q, 'answer' => $a];
            }
        }

        if (count($clean) < 2) {
            $clean = array_merge($clean, [
                [
                    'question' => 'What do you need from me to get started right away?',
                    'answer' => 'Simply share your project goals, preferred references, and brand guidelines in the onboarding requirements right after checkout.',
                ],
                [
                    'question' => 'Do I receive full commercial usage rights after completion?',
                    'answer' => 'Yes. Upon order acceptance inside Mitlance Escrow, you receive full rights to all finalized deliverables included in your selected tier.',
                ],
                [
                    'question' => 'How do revisions and scope adjustments work?',
                    'answer' => 'Each package includes structured revision rounds covering refinements within the agreed brief, with optional extras available anytime.',
                ],
                [
                    'question' => 'Can you accommodate tight launch deadlines?',
                    'answer' => 'Yes — select the Priority Express Delivery extra at checkout or message me directly on Mitlance for a tailored timeline.',
                ],
            ]);
            $clean = array_slice($clean, 0, 4);
        }

        return $clean;
    }

    /**
     * @return list<array{question: string, type: string, options: list<string>, allow_multiple: bool, is_required: bool}>
     */
    private function sanitizeRequirements(mixed $rawReqs): array
    {
        $items = is_array($rawReqs) ? $rawReqs : [];
        $validTypes = array_map(fn (GigRequirementType $t) => $t->value, GigRequirementType::cases());
        $clean = [];

        foreach (array_slice($items, 0, 5) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $q = Str::limit($this->scrubContacts((string) ($item['question'] ?? '')), 220, '');
            if (mb_strlen($q) < 8) {
                continue;
            }
            $type = is_string($item['type'] ?? null) && in_array($item['type'], $validTypes, true)
                ? $item['type']
                : GigRequirementType::FreeText->value;

            $options = [];
            if ($type === GigRequirementType::MultipleChoice->value && is_array($item['options'] ?? null)) {
                foreach (array_slice($item['options'], 0, 6) as $opt) {
                    if (is_string($opt)) {
                        $c = Str::limit($this->scrubContacts($opt), 60, '');
                        if ($c !== '') {
                            $options[] = $c;
                        }
                    }
                }
                if (count($options) < 2) {
                    $type = GigRequirementType::FreeText->value;
                    $options = [];
                }
            }

            $clean[] = [
                'question' => $q,
                'type' => $type,
                'options' => $options,
                'allow_multiple' => $type === GigRequirementType::MultipleChoice->value && (bool) ($item['allow_multiple'] ?? false),
                'is_required' => (bool) ($item['is_required'] ?? true),
            ];
        }

        if ($clean === []) {
            $clean = [
                [
                    'question' => 'Please share a brief overview of your business, target audience, and key goals for this project.',
                    'type' => GigRequirementType::FreeText->value,
                    'options' => [],
                    'allow_multiple' => false,
                    'is_required' => true,
                ],
                [
                    'question' => 'Upload any brand guidelines, specifications, or inspiration files you would like me to follow.',
                    'type' => GigRequirementType::File->value,
                    'options' => [],
                    'allow_multiple' => false,
                    'is_required' => false,
                ],
            ];
        }

        return $clean;
    }

    /**
     * Resolve valid active Category (level 1), Subcategory (level 2), optional Service Type (level 3),
     * and required subcategory metadata defaults so converting to a Draft Gig ALWAYS passes Step 1 rules.
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $preferences
     * @return array{Category, Category, int|null, array<int, list<int>>}
     */
    private function resolveTaxonomy(array $raw, array $preferences): array
    {
        $catId = is_numeric($raw['category_id'] ?? null)
            ? (int) $raw['category_id']
            : (is_numeric($preferences['category_id'] ?? null) ? (int) $preferences['category_id'] : null);
        $subId = is_numeric($raw['subcategory_id'] ?? null)
            ? (int) $raw['subcategory_id']
            : (is_numeric($preferences['subcategory_id'] ?? null) ? (int) $preferences['subcategory_id'] : null);

        $category = $catId !== null
            ? Category::query()->where('id', $catId)->where('level', 1)->where('is_active', true)->first()
            : null;

        if (! $category) {
            /** @var Category $category */
            $category = Category::query()->where('level', 1)->where('is_active', true)->orderBy('sort_order')->firstOrFail();
        }

        $subcategory = $subId !== null
            ? Category::query()
                ->with(['children', 'metadataAttributes.options'])
                ->where('id', $subId)
                ->where('parent_id', $category->id)
                ->where('level', 2)
                ->where('is_active', true)
                ->first()
            : null;

        if (! $subcategory) {
            /** @var Category $subcategory */
            $subcategory = Category::query()
                ->with(['children', 'metadataAttributes.options'])
                ->where('parent_id', $category->id)
                ->where('level', 2)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->firstOrFail();
        }

        $serviceTypeId = null;
        $rawSvcId = is_numeric($raw['service_type_id'] ?? null) ? (int) $raw['service_type_id'] : null;
        if ($rawSvcId !== null && $subcategory->children->contains('id', $rawSvcId)) {
            $serviceTypeId = $rawSvcId;
        } elseif ($subcategory->service_type_required && $subcategory->children->isNotEmpty()) {
            $firstChild = $subcategory->children->first();
            $serviceTypeId = $firstChild->id;
        }

        $metadata = [];
        $rawMeta = is_array($raw['metadata'] ?? null) ? $raw['metadata'] : [];
        foreach ($subcategory->metadataAttributes as $attr) {
            $validIds = $attr->options->pluck('id')->all();
            $chosen = array_values(array_intersect(
                array_map('intval', (array) ($rawMeta[$attr->id] ?? [])),
                $validIds,
            ));

            if ($chosen === [] && $attr->is_required && $validIds !== []) {
                $minNeeded = max(1, min(count($validIds), (int) $attr->min_selections));
                $chosen = array_slice($validIds, 0, $minNeeded);
            }

            if ($attr->selection_type === 'single' && count($chosen) > 1) {
                $chosen = [$chosen[0]];
            } elseif (count($chosen) > $attr->max_selections) {
                $chosen = array_slice($chosen, 0, max(1, (int) $attr->max_selections));
            }

            if ($chosen !== []) {
                $metadata[$attr->id] = $chosen;
            }
        }

        return [$category, $subcategory, $serviceTypeId, $metadata];
    }
}
