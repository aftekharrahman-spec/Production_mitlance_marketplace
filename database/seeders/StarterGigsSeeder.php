<?php

namespace Database\Seeders;

use App\Enums\AccountMode;
use App\Enums\GigExtraType;
use App\Enums\GigMediaType;
use App\Enums\GigPackageTier;
use App\Enums\GigRequirementType;
use App\Enums\GigStatus;
use App\Enums\JobContractType;
use App\Enums\JobDuration;
use App\Enums\JobExperienceLevel;
use App\Enums\JobStatus;
use App\Enums\JobVisibility;
use App\Enums\KycDocumentType;
use App\Enums\KycStatus;
use App\Enums\PayoutMethodType;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Gig;
use App\Models\KycVerification;
use App\Models\PayoutMethod;
use App\Models\PhoneVerification;
use App\Models\ProjectJob;
use App\Models\SellerProfile;
use App\Models\Skill;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\Jobs\ConnectsService;
use App\Services\Ranking\GigRankingService;
use App\Services\Ranking\GigTelemetryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Production-safe, idempotent seeder for realistic specialist sellers, 8 active Gigs across all 5 categories,
 * and 3 open client project briefs. Uses zero Faker/dev dependencies.
 */
class StarterGigsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TaxonomySeeder::class,
            StarterAccountsSeeder::class,
        ]);

        $sellers = $this->ensureSpecialistSellers();
        $this->ensureStarterGigs($sellers);
        $this->ensureStarterJobs();
    }

    /**
     * @return array<string, User>
     */
    private function ensureSpecialistSellers(): array
    {
        $defaultPassword = (string) config('app.starter_password', 'Mitlance@2026!');
        $map = [];

        // Upgrade primary starter seller account (seller@mitlance.com) with showcase metrics
        $primarySeller = User::query()->where('email', 'seller@mitlance.com')->first();
        if ($primarySeller) {
            $primarySeller->forceFill(['last_seen_at' => now()])->save();
            $primarySeller->sellerProfile?->forceFill([
                'level' => SellerLevel::TopRated->value,
                'rating_avg' => 4.97,
                'reviews_count' => 64,
                'completed_orders_count' => 82,
                'response_time_minutes' => 22,
                'is_pro_verified' => true,
            ])->save();
            $map['mitlance_seller'] = $primarySeller;
        }

        $specs = [
            [
                'name' => 'Farhan Rahman',
                'username' => 'farhan_design',
                'email' => 'farhan@mitlance.com',
                'country' => 'BD',
                'headline' => 'Brand Identity & SaaS Product Designer',
                'bio' => 'Crafting crisp design systems, scalable vector logos, and developer-ready Figma prototypes for startups and digital brands worldwide.',
                'level' => SellerLevel::Level2,
                'rating' => 4.95,
                'reviews' => 52,
                'orders' => 69,
                'pro' => true,
                'online' => true,
                'skills' => ['brand-identity', 'logo-design', 'figma', 'social-media-design'],
                'languages' => [['language' => 'English', 'level' => 'Fluent'], ['language' => 'Bengali', 'level' => 'Native']],
            ],
            [
                'name' => 'Nadia Karim',
                'username' => 'nadia_ai',
                'email' => 'nadia@mitlance.com',
                'country' => 'SG',
                'headline' => 'AI Agents, RAG Systems & Workflow Engineer',
                'bio' => 'Solutions architect specializing in custom OpenAI/Gemini RAG assistants, customer support automation, and n8n/Make enterprise pipelines.',
                'level' => SellerLevel::TopRated,
                'rating' => 5.00,
                'reviews' => 48,
                'orders' => 61,
                'pro' => true,
                'online' => true,
                'skills' => ['ai-agents', 'openai-gemini-api', 'python', 'n8n-zapier'],
                'languages' => [['language' => 'English', 'level' => 'Native']],
            ],
            [
                'name' => 'Daniel Foster',
                'username' => 'daniel_growth',
                'email' => 'daniel@mitlance.com',
                'country' => 'GB',
                'headline' => 'Technical SEO & Core Web Vitals Specialist',
                'bio' => 'Helping marketplaces and SaaS companies capture high-intent Google organic traffic through Schema.org JSON-LD, crawl optimization, and content roadmaps.',
                'level' => SellerLevel::Level1,
                'rating' => 4.91,
                'reviews' => 31,
                'orders' => 39,
                'pro' => false,
                'online' => false,
                'skills' => ['technical-seo', 'ga4-analytics', 'conversion-copywriting'],
                'languages' => [['language' => 'English', 'level' => 'Native']],
            ],
            [
                'name' => 'Sadia Islam',
                'username' => 'sadia_motion',
                'email' => 'sadia@mitlance.com',
                'country' => 'AE',
                'headline' => 'SaaS Product Demo & Motion Designer',
                'bio' => 'Producing crisp 60fps UI explainer videos, product launch reels, and interactive Lottie micro-animations for software teams.',
                'level' => SellerLevel::Level2,
                'rating' => 4.94,
                'reviews' => 42,
                'orders' => 53,
                'pro' => false,
                'online' => true,
                'skills' => ['after-effects', 'motion-graphics', 'lottie-animation'],
                'languages' => [['language' => 'English', 'level' => 'Fluent'], ['language' => 'Bengali', 'level' => 'Native']],
            ],
        ];

        foreach ($specs as $spec) {
            $user = User::query()->where('email', $spec['email'])->first();

            if (! $user) {
                $username = User::query()->where('username', $spec['username'])->exists()
                    ? $spec['username'].'_mitlance'
                    : $spec['username'];

                $user = User::query()->create([
                    'name' => $spec['name'],
                    'username' => $username,
                    'email' => $spec['email'],
                    'password' => Hash::make($defaultPassword),
                    'headline' => $spec['headline'],
                    'country_code' => $spec['country'],
                    'timezone' => 'UTC',
                    'locale' => 'en',
                    'currency' => 'USD',
                ]);

                $user->forceFill([
                    'is_staff' => false,
                    'active_mode' => AccountMode::Seller,
                    'status' => UserStatus::Active,
                    'email_verified_at' => now(),
                    'connects_balance' => 60,
                    'referral_code' => 'MIT-'.strtoupper(Str::random(6)),
                    'last_seen_at' => $spec['online'] ? now() : now()->subHours(4),
                ])->save();
            }

            $user->syncRoles([Role::Buyer->value, Role::Seller->value]);

            $profile = SellerProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'display_name' => $spec['name'],
                    'tagline' => $spec['headline'],
                    'bio' => $spec['bio'],
                    'languages' => $spec['languages'],
                    'onboarding_step' => 4,
                ],
            );

            $profile->forceFill([
                'level' => $spec['level'],
                'rating_avg' => $spec['rating'],
                'reviews_count' => $spec['reviews'],
                'completed_orders_count' => $spec['orders'],
                'response_time_minutes' => 30,
                'is_pro_verified' => $spec['pro'],
                'onboarding_completed_at' => $profile->onboarding_completed_at ?? now(),
            ])->save();

            $skillIds = Skill::query()->whereIn('slug', $spec['skills'])->pluck('id')->all();
            if ($skillIds !== []) {
                $syncData = [];
                foreach ($skillIds as $skillId) {
                    $syncData[$skillId] = ['experience_level' => 'expert'];
                }
                $profile->skills()->syncWithoutDetaching($syncData);
            }

            if (! $user->phoneVerifications()->whereNotNull('verified_at')->exists()) {
                $phone = PhoneVerification::query()->create([
                    'user_id' => $user->id,
                    'country_dial_code' => '+1',
                    'phone_number' => '555010'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
                    'code_hash' => Hash::make('123456'),
                    'expires_at' => now()->addMinutes(10),
                ]);
                $phone->forceFill(['verified_at' => now()])->save();
            }

            if (! $user->kycVerifications()->where('status', KycStatus::Approved->value)->exists()) {
                $kyc = KycVerification::query()->create([
                    'user_id' => $user->id,
                    'document_type' => KycDocumentType::Passport,
                    'document_number_last4' => '2026',
                    'document_number_encrypted' => 'VERIFIED-'.$user->id,
                    'country_code' => $spec['country'],
                    'front_path' => 'kyc/starter-verified-front.txt',
                    'back_path' => null,
                    'selfie_path' => 'kyc/starter-verified-selfie.txt',
                ]);
                $kyc->forceFill(['status' => KycStatus::Approved, 'reviewed_at' => now()])->save();
            }

            TaxProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'tax_classification' => 'individual',
                    'legal_name' => $spec['name'],
                    'country_code' => $spec['country'],
                    'tax_id_last4' => '4400',
                    'tax_id_encrypted' => 'TAX-'.$user->id,
                    'address_line1' => 'Verified Marketplace Studio',
                    'city' => 'Remote',
                    'postal_code' => '10001',
                    'is_us_person' => false,
                    'w8_certified_at' => now(),
                ],
            );

            PayoutMethod::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'type' => PayoutMethodType::StripeConnect,
                    'label' => 'Primary Payout Account',
                    'currency' => 'USD',
                    'masked_account' => 'acct_****'.$user->id.'0',
                    'details_encrypted' => ['account' => 'starter_payout_'.$user->id],
                    'is_default' => true,
                ],
            );

            $map[$spec['username']] = $user;
        }

        return $map;
    }

    /**
     * @param  array<string, User>  $sellers
     */
    private function ensureStarterGigs(array $sellers): void
    {
        $catalog = [
            [
                'seller' => 'mitlance_seller',
                'cat' => 'programming-tech',
                'sub' => 'web-application-development',
                'title' => 'I will build a scalable Laravel 12 and React SaaS web application',
                'prices' => [290, 590, 1250],
                'days' => [5, 10, 18],
                'orders' => 54,
                'featured' => true,
                'tags' => ['laravel', 'react', 'saas', 'typescript', 'tailwind'],
                'palette' => [[15, 23, 42], [30, 58, 138]],
            ],
            [
                'seller' => 'mitlance_seller',
                'cat' => 'programming-tech',
                'sub' => 'web-application-development',
                'title' => 'I will integrate Stripe, SSLCommerz, or custom REST API payment escrow',
                'prices' => [150, 320, 680],
                'days' => [3, 6, 12],
                'orders' => 28,
                'featured' => false,
                'tags' => ['stripe', 'rest api', 'laravel', 'payments', 'webhook'],
                'palette' => [[17, 24, 39], [6, 95, 70]],
            ],
            [
                'seller' => 'farhan_design',
                'cat' => 'graphics-design',
                'sub' => 'logo-brand-identity',
                'title' => 'I will design a clean minimalist brand logo and visual identity kit',
                'prices' => [65, 145, 290],
                'days' => [2, 4, 7],
                'orders' => 49,
                'featured' => true,
                'tags' => ['logo design', 'brand identity', 'minimalist', 'vector', 'startup'],
                'palette' => [[24, 24, 27], [63, 63, 70]],
            ],
            [
                'seller' => 'farhan_design',
                'cat' => 'graphics-design',
                'sub' => 'ui-ux-product-design',
                'title' => 'I will craft a modern SaaS UI UX design system in Figma',
                'prices' => [135, 280, 550],
                'days' => [3, 6, 10],
                'orders' => 20,
                'featured' => false,
                'tags' => ['figma', 'ui ux', 'design system', 'saas', 'prototype'],
                'palette' => [[30, 27, 75], [55, 48, 163]],
            ],
            [
                'seller' => 'nadia_ai',
                'cat' => 'ai-automation',
                'sub' => 'ai-agents-chatbots',
                'title' => 'I will build a custom OpenAI or Gemini RAG chatbot and workflow agent',
                'prices' => [210, 450, 890],
                'days' => [3, 6, 12],
                'orders' => 38,
                'featured' => true,
                'tags' => ['ai agent', 'gemini', 'openai', 'rag', 'chatbot'],
                'palette' => [[6, 78, 59], [15, 118, 110]],
            ],
            [
                'seller' => 'nadia_ai',
                'cat' => 'ai-automation',
                'sub' => 'workflow-automation',
                'title' => 'I will automate CRM, Slack, and billing workflows with n8n and Make',
                'prices' => [90, 195, 390],
                'days' => [2, 4, 7],
                'orders' => 23,
                'featured' => false,
                'tags' => ['n8n', 'make', 'automation', 'crm', 'webhooks'],
                'palette' => [[15, 23, 42], [14, 116, 144]],
            ],
            [
                'seller' => 'daniel_growth',
                'cat' => 'digital-marketing',
                'sub' => 'seo',
                'title' => 'I will perform a complete technical SEO, schema markup, and speed audit',
                'prices' => [75, 160, 320],
                'days' => [2, 4, 7],
                'orders' => 39,
                'featured' => true,
                'tags' => ['technical seo', 'schema', 'google ranking', 'core web vitals', 'audit'],
                'palette' => [[28, 25, 23], [120, 53, 15]],
            ],
            [
                'seller' => 'sadia_motion',
                'cat' => 'video-animation',
                'sub' => 'saas-product-explainers',
                'title' => 'I will produce a 60 second crisp SaaS product demo explainer video',
                'prices' => [115, 240, 480],
                'days' => [3, 5, 9],
                'orders' => 33,
                'featured' => true,
                'tags' => ['product demo', 'saas video', 'motion graphics', 'explainer', 'after effects'],
                'palette' => [[17, 24, 39], [29, 78, 216]],
            ],
        ];

        $categories = Category::query()->where('level', 1)->get()->keyBy('slug');
        $subcategories = Category::query()
            ->where('level', 2)
            ->with(['children', 'metadataAttributes.options', 'packageFeatures'])
            ->get()
            ->keyBy('slug');

        $rankingService = app(GigRankingService::class);
        $telemetryService = app(GigTelemetryService::class);

        foreach ($catalog as $index => $item) {
            $seller = $sellers[$item['seller']] ?? null;
            $cat = $categories->get($item['cat']);
            $sub = $subcategories->get($item['sub']);

            if (! $seller || ! $cat || ! $sub) {
                continue;
            }

            $slug = Str::slug(Str::after($item['title'], 'I will '));
            if (Gig::query()->where('user_id', $seller->id)->where('slug', $slug)->exists()) {
                continue;
            }

            $plainDesc = "Looking for dependable, senior-level execution for your next milestone? I specialize in {$sub->name} with clean architecture, clear daily progress updates, and production-ready deliverables.\n\nIncluded in every order:\n- Structured kickoff checklist & milestone plan.\n- Clean, documented deliverables built to industry standards.\n- Prompt communication and dedicated revision cycles.\n- 100% commercial ownership upon final acceptance.";

            $gig = Gig::query()->create([
                'user_id' => $seller->id,
                'category_id' => $cat->id,
                'subcategory_id' => $sub->id,
                'service_type_id' => $sub->children->first()?->id,
                'title' => $item['title'],
                'slug' => $slug,
                'description_html' => '<p>'.nl2br(e($plainDesc)).'</p>',
                'description_text' => $plainDesc,
                'has_three_packages' => true,
                'originality_declared_at' => now(),
                'current_step' => 6,
                'completed_steps' => [1, 2, 3, 4, 5],
                'min_price_cents' => $item['prices'][0] * 100,
            ]);

            $gig->forceFill([
                'status' => GigStatus::Active,
                'orders_count' => $item['orders'],
                'impressions_count' => $item['orders'] * 22,
                'clicks_count' => $item['orders'] * 6,
                'is_featured' => $item['featured'],
                'published_at' => now()->subDays(10 + $index),
                'reviewed_at' => now()->subDays(10 + $index),
            ])->save();

            $tierConfigs = [
                [GigPackageTier::Basic, 'Starter', 'Essential deliverables to launch cleanly and fast', $item['prices'][0], $item['days'][0], 2, false, 1],
                [GigPackageTier::Standard, 'Growth', 'Full production build with priority revision cycles', $item['prices'][1], $item['days'][1], 5, true, 3],
                [GigPackageTier::Premium, 'Enterprise', 'End-to-end flagship delivery & extended support', $item['prices'][2], $item['days'][2], null, true, 6],
            ];

            foreach ($tierConfigs as [$tier, $pkgName, $pkgDesc, $price, $days, $revs, $boolVal, $intVal]) {
                $features = [];
                foreach ($sub->packageFeatures as $feat) {
                    $features[$feat->key] = $feat->value_type === 'boolean' ? $boolVal : min($intVal, $feat->max_value ?? $intVal);
                }

                $gig->packages()->create([
                    'tier' => $tier,
                    'name' => $pkgName,
                    'description' => $pkgDesc,
                    'delivery_days' => $days,
                    'revisions' => $revs,
                    'price_cents' => $price * 100,
                    'features' => $features,
                    'is_active' => true,
                ]);
            }

            foreach ($sub->metadataAttributes as $attr) {
                $option = $attr->options->first();
                if ($option) {
                    $gig->metadataValues()->create([
                        'attribute_id' => $attr->id,
                        'option_id' => $option->id,
                    ]);
                }
            }

            foreach ($item['tags'] as $tag) {
                $gig->tags()->create(['tag' => $tag, 'slug' => Str::slug($tag)]);
            }

            $gig->extras()->create([
                'type' => GigExtraType::ExtraFastDelivery,
                'title' => 'Priority Express Delivery',
                'description' => 'Move your project to the front of my queue for faster turnaround.',
                'price_cents' => 3500,
                'extra_days' => -1,
                'is_enabled' => true,
                'sort_order' => 0,
            ]);

            $gig->faqs()->create([
                'question' => 'Can I message you before ordering to confirm custom requirements?',
                'answer' => 'Yes — send your brief via chat anytime and I can confirm timeline fit or send a custom milestone offer.',
                'sort_order' => 0,
            ]);

            $gig->requirements()->create([
                'question' => 'Please share your project brief, target audience, and any design/technical references.',
                'type' => GigRequirementType::FreeText,
                'is_required' => true,
                'sort_order' => 0,
            ]);

            $coverMeta = $this->generateEditorialCover($slug, $cat->name, $item['palette'][0], $item['palette'][1]);
            $gig->media()->create([
                'type' => GigMediaType::Image,
                'disk' => 'public',
                'path' => $coverMeta['path'],
                'thumbnail_path' => $coverMeta['path'],
                'original_name' => basename($coverMeta['path']),
                'mime_type' => $coverMeta['mime'],
                'size_bytes' => Storage::disk('public')->size($coverMeta['path']),
                'width' => 1280,
                'height' => 769,
                'sort_order' => 0,
            ]);

            $rankingService->recomputeGig($gig);
            $telemetryService->ensureHistoricalBackfill($gig);
        }
    }

    private function ensureStarterJobs(): void
    {
        $buyer = User::query()->where('email', 'buyer@mitlance.com')->first();
        if (! $buyer) {
            return;
        }

        /** @var ConnectsService $connects */
        $connects = app(ConnectsService::class);
        $now = CarbonImmutable::now();

        $specs = [
            [
                'cat' => 'programming-tech',
                'title' => 'Full-Stack Laravel & React Developer for SaaS Billing Module',
                'description' => 'Looking for an experienced Laravel 12 + TypeScript developer to extend an existing B2B subscription & invoicing dashboard with automated webhook handling and clean Pest test coverage.',
                'type' => JobContractType::Fixed,
                'min' => 120000,
                'max' => 240000,
                'duration' => JobDuration::OneToFourWeeks,
                'level' => JobExperienceLevel::Expert,
                'skills' => ['laravel', 'react', 'typescript', 'stripe'],
            ],
            [
                'cat' => 'graphics-design',
                'title' => 'Minimalist Brand Identity & Mobile UI Kit for Fintech App',
                'description' => 'Seeking a product designer to deliver a clean logo system, Figma token library, and responsive dashboard prototypes for a global payments startup.',
                'type' => JobContractType::Hourly,
                'min' => 3500,
                'max' => 6000,
                'duration' => JobDuration::OneToFourWeeks,
                'level' => JobExperienceLevel::Intermediate,
                'skills' => ['brand-identity', 'figma', 'logo-design'],
            ],
            [
                'cat' => 'ai-automation',
                'title' => 'Customer Support RAG AI Assistant & CRM Automation Workflow',
                'description' => 'Need an AI automation engineer to deploy a grounded support assistant connected to our knowledge base and n8n ticket triage pipeline.',
                'type' => JobContractType::Fixed,
                'min' => 85000,
                'max' => 150000,
                'duration' => JobDuration::OneToThreeMonths,
                'level' => JobExperienceLevel::Expert,
                'skills' => ['ai-agents', 'openai-gemini-api', 'n8n-zapier'],
            ],
        ];

        foreach ($specs as $spec) {
            if (ProjectJob::query()->where('title', $spec['title'])->exists()) {
                continue;
            }

            $category = Category::query()->where('slug', $spec['cat'])->first();
            if (! $category) {
                continue;
            }

            $job = ProjectJob::query()->create([
                'buyer_id' => $buyer->id,
                'category_id' => $category->id,
                'title' => $spec['title'],
                'slug' => ProjectJob::generateSlug($spec['title']),
                'description' => $spec['description'],
                'contract_type' => $spec['type'],
                'budget_min_cents' => $spec['min'],
                'budget_max_cents' => $spec['max'],
                'estimated_duration' => $spec['duration'],
                'experience_level' => $spec['level'],
                'visibility' => JobVisibility::Public,
                'connects_cost' => $connects->jobCostForBudget($spec['max'], $spec['type']),
                'status' => JobStatus::Open,
                'published_at' => $now,
            ]);

            $skillIds = Skill::query()->whereIn('slug', $spec['skills'])->pluck('id')->all();
            if ($skillIds !== []) {
                $job->skills()->sync($skillIds);
            }
        }
    }

    /**
     * Generate a clean 1280x769 cover graphic via GD JPEG (or crisp SVG fallback).
     *
     * @param  array{0: int, 1: int, 2: int}  $c1
     * @param  array{0: int, 1: int, 2: int}  $c2
     * @return array{path: string, mime: string}
     */
    private function generateEditorialCover(string $slug, string $categoryName, array $c1, array $c2): array
    {
        if (function_exists('imagecreatetruecolor')) {
            $path = "gigs/starter/{$slug}.jpg";
            if (! Storage::disk('public')->exists($path)) {
                $w = 1280;
                $h = 769;
                $img = imagecreatetruecolor($w, $h);
                if ($img !== false) {
                    for ($y = 0; $y < $h; $y += 4) {
                        $t = $y / $h;
                        $r = (int) round($c1[0] + ($c2[0] - $c1[0]) * $t);
                        $g = (int) round($c1[1] + ($c2[1] - $c1[1]) * $t);
                        $b = (int) round($c1[2] + ($c2[2] - $c1[2]) * $t);
                        $col = imagecolorallocate($img, max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
                        if ($col !== false) {
                            imagefilledrectangle($img, 0, $y, $w, min($h, $y + 4), $col);
                        }
                    }

                    imagealphablending($img, true);
                    $accentRing = imagecolorallocatealpha($img, 255, 255, 255, 118);
                    if ($accentRing !== false) {
                        imagefilledellipse($img, 1080, 140, 440, 440, $accentRing);
                        imagefilledellipse($img, 200, 660, 320, 320, $accentRing);
                    }

                    $borderCol = imagecolorallocatealpha($img, 255, 255, 255, 105);
                    if ($borderCol !== false) {
                        imagerectangle($img, 48, 48, $w - 49, $h - 49, $borderCol);
                    }

                    $labelColor = imagecolorallocatealpha($img, 255, 255, 255, 22);
                    if ($labelColor !== false) {
                        imagestring($img, 5, 84, 84, 'MITLANCE VERIFIED  |  '.strtoupper($categoryName), $labelColor);
                    }

                    ob_start();
                    imagejpeg($img, null, 88);
                    $bytes = ob_get_clean();
                    imagedestroy($img);

                    Storage::disk('public')->put($path, is_string($bytes) ? $bytes : '');
                }
            }

            if (Storage::disk('public')->exists($path) && Storage::disk('public')->size($path) > 0) {
                return ['path' => $path, 'mime' => 'image/jpeg'];
            }
        }

        $svgPath = "gigs/starter/{$slug}.svg";
        if (! Storage::disk('public')->exists($svgPath)) {
            $safeLabel = e(strtoupper($categoryName));
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="1280" height="769" viewBox="0 0 1280 769">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="rgb({$c1[0]},{$c1[1]},{$c1[2]})"/>
      <stop offset="100%" stop-color="rgb({$c2[0]},{$c2[1]},{$c2[2]})"/>
    </linearGradient>
  </defs>
  <rect width="1280" height="769" fill="url(#bg)"/>
  <rect x="48" y="48" width="1184" height="673" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="2" rx="16"/>
  <text x="84" y="106" fill="rgba(255,255,255,0.85)" font-family="system-ui,sans-serif" font-size="22" font-weight="700" letter-spacing="2">MITLANCE VERIFIED · {$safeLabel}</text>
</svg>
SVG;
            Storage::disk('public')->put($svgPath, $svg);
        }

        return ['path' => $svgPath, 'mime' => 'image/svg+xml'];
    }
}
