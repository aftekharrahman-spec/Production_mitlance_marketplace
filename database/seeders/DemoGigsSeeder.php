<?php

namespace Database\Seeders;

use App\Enums\AccountMode;
use App\Enums\GigExtraType;
use App\Enums\GigMediaType;
use App\Enums\GigPackageTier;
use App\Enums\GigRequirementType;
use App\Enums\GigStatus;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Models\Category;
use App\Models\Gig;
use App\Models\SellerProfile;
use App\Models\Skill;
use App\Models\User;
use App\Services\Ranking\GigRankingService;
use App\Services\Ranking\GigTelemetryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Seeds realistic international sellers and 12 active gigs with GD-generated 1280x769 cover art.
 * Local/staging only — never run in production.
 */
class DemoGigsSeeder extends Seeder
{
    public function run(): void
    {
        $sellers = $this->seedSellers();
        $this->seedGigs($sellers);
    }

    /**
     * @return array<string, User>
     */
    private function seedSellers(): array
    {
        $map = [];

        $sofia = User::query()->where('username', 'sofia')->first();
        if ($sofia) {
            $sofia->forceFill(['last_seen_at' => now()])->save();
            $sofia->sellerProfile?->forceFill([
                'level' => SellerLevel::TopRated->value,
                'rating_avg' => 4.98,
                'reviews_count' => 184,
                'completed_orders_count' => 230,
                'response_time_minutes' => 25,
                'is_pro_verified' => true,
            ])->save();
            $map['sofia'] = $sofia;
        }

        $specs = [
            [
                'name' => 'Lucas Meyer',
                'username' => 'lucas_design',
                'email' => 'lucas@hirely.test',
                'country' => 'DE',
                'headline' => 'Brand Identity & SaaS Product Designer',
                'bio' => 'Berlin-based brand and UI/UX designer crafting crisp design systems, vector logos, and interactive Figma prototypes for B2B startups worldwide.',
                'level' => SellerLevel::Level2,
                'rating' => 4.95,
                'reviews' => 129,
                'orders' => 164,
                'online' => true,
                'skills' => ['brand-identity', 'logo-design', 'figma', 'social-media-design'],
                'languages' => [['language' => 'English', 'level' => 'Fluent'], ['language' => 'German', 'level' => 'Native']],
            ],
            [
                'name' => 'Aisha Khan',
                'username' => 'aisha_ai',
                'email' => 'aisha@hirely.test',
                'country' => 'SG',
                'headline' => 'AI Agents, RAG Pipelines & Automation Engineer',
                'bio' => 'AI systems architect in Singapore building production Gemini/OpenAI assistants, CRM integrations, and n8n workflow automation pipelines.',
                'level' => SellerLevel::TopRated,
                'rating' => 5.00,
                'reviews' => 92,
                'orders' => 118,
                'online' => true,
                'skills' => ['ai-agents', 'openai-gemini-api', 'python', 'n8n-zapier'],
                'languages' => [['language' => 'English', 'level' => 'Native']],
            ],
            [
                'name' => 'Marcus Vance',
                'username' => 'marcus_growth',
                'email' => 'marcus@hirely.test',
                'country' => 'US',
                'headline' => 'Technical SEO & SaaS Growth Strategist',
                'bio' => 'US growth engineer helping marketplaces and SaaS products scale organic traffic through technical SEO audits, Schema.org markup, and conversion copy.',
                'level' => SellerLevel::Level1,
                'rating' => 4.88,
                'reviews' => 47,
                'orders' => 58,
                'online' => false,
                'skills' => ['technical-seo', 'ga4-analytics', 'conversion-copywriting'],
                'languages' => [['language' => 'English', 'level' => 'Native']],
            ],
            [
                'name' => 'Tariq Ahmed',
                'username' => 'tariq_motion',
                'email' => 'tariq@hirely.test',
                'country' => 'BD',
                'headline' => 'SaaS Product Demo & Motion Designer',
                'bio' => 'Motion designer specializing in 60fps UI product explainers, Lottie animations, and launch videos for tech founders across Europe and North America.',
                'level' => SellerLevel::Level1,
                'rating' => 4.92,
                'reviews' => 38,
                'orders' => 44,
                'online' => true,
                'skills' => ['after-effects', 'motion-graphics', 'lottie-animation'],
                'languages' => [['language' => 'English', 'level' => 'Fluent'], ['language' => 'Bengali', 'level' => 'Native']],
            ],
        ];

        foreach ($specs as $spec) {
            $user = User::query()->firstOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['name'],
                    'username' => $spec['username'],
                    'password' => 'password',
                    'email_verified_at' => now(),
                    'headline' => $spec['headline'],
                    'country_code' => $spec['country'],
                    'timezone' => 'UTC',
                ],
            );

            $user->forceFill([
                'active_mode' => AccountMode::Seller,
                'last_seen_at' => $spec['online'] ? now() : now()->subHours(5),
            ])->save();
            $user->syncRoles([Role::Buyer->value, Role::Seller->value]);

            $profile = SellerProfile::query()->updateOrCreate(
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
                'response_time_minutes' => 40,
                'onboarding_completed_at' => now(),
            ])->save();

            $skillIds = Skill::query()->whereIn('slug', $spec['skills'])->pluck('id')->all();
            if ($skillIds !== []) {
                $profile->skills()->syncWithPivotValues($skillIds, ['experience_level' => 'expert']);
            }

            $map[$spec['username']] = $user;
        }

        return $map;
    }

    /**
     * @param  array<string, User>  $sellers
     */
    private function seedGigs(array $sellers): void
    {
        $catalog = [
            [
                'seller' => 'sofia',
                'cat' => 'programming-tech',
                'sub' => 'web-application-development',
                'title' => 'I will architect and build a production Laravel and React SaaS platform',
                'prices' => [290, 590, 1290],
                'days' => [5, 10, 18],
                'orders' => 142,
                'tags' => ['laravel', 'react', 'saas', 'typescript', 'tailwind'],
                'palette' => [[79, 70, 229], [124, 58, 237]],
            ],
            [
                'seller' => 'sofia',
                'cat' => 'programming-tech',
                'sub' => 'web-application-development',
                'title' => 'I will build a custom REST API and Stripe Connect escrow backend',
                'prices' => [180, 380, 790],
                'days' => [3, 7, 12],
                'orders' => 64,
                'tags' => ['laravel api', 'stripe', 'payments', 'php', 'mysql'],
                'palette' => [[37, 99, 235], [79, 70, 229]],
            ],
            [
                'seller' => 'sofia',
                'cat' => 'programming-tech',
                'sub' => 'mobile-app-development',
                'title' => 'I will build a cross platform React Native marketplace mobile app',
                'prices' => [350, 750, 1500],
                'days' => [7, 14, 24],
                'orders' => 24,
                'tags' => ['react native', 'ios', 'android', 'mobile app', 'expo'],
                'palette' => [[15, 23, 42], [79, 70, 229]],
            ],
            [
                'seller' => 'lucas_design',
                'cat' => 'graphics-design',
                'sub' => 'logo-brand-identity',
                'title' => 'I will design a minimalist tech brand identity logo and guidelines',
                'prices' => [75, 165, 320],
                'days' => [2, 4, 7],
                'orders' => 118,
                'tags' => ['logo design', 'brand identity', 'minimalist', 'vector', 'startup'],
                'palette' => [[192, 38, 211], [236, 72, 153]],
            ],
            [
                'seller' => 'lucas_design',
                'cat' => 'graphics-design',
                'sub' => 'ui-ux-product-design',
                'title' => 'I will design a modern SaaS web app UI UX system in Figma',
                'prices' => [140, 290, 580],
                'days' => [3, 6, 10],
                'orders' => 76,
                'tags' => ['figma', 'ui ux', 'design system', 'saas design', 'prototype'],
                'palette' => [[124, 58, 237], [219, 39, 119]],
            ],
            [
                'seller' => 'lucas_design',
                'cat' => 'graphics-design',
                'sub' => 'social-media-design',
                'title' => 'I will create high converting Instagram and LinkedIn launch creatives',
                'prices' => [35, 85, 160],
                'days' => [1, 3, 5],
                'orders' => 54,
                'tags' => ['social media', 'instagram', 'linkedin', 'ad creative', 'canva'],
                'palette' => [[244, 63, 94], [249, 115, 22]],
            ],
            [
                'seller' => 'aisha_ai',
                'cat' => 'ai-automation',
                'sub' => 'ai-agents-chatbots',
                'title' => 'I will build a custom RAG AI knowledge assistant for your product',
                'prices' => [220, 480, 950],
                'days' => [3, 6, 12],
                'orders' => 83,
                'tags' => ['ai agent', 'rag', 'gemini', 'chatbot', 'llm'],
                'palette' => [[5, 150, 105], [13, 148, 136]],
            ],
            [
                'seller' => 'aisha_ai',
                'cat' => 'ai-automation',
                'sub' => 'workflow-automation',
                'title' => 'I will automate your CRM billing and Slack ops using n8n and Make',
                'prices' => [95, 210, 420],
                'days' => [2, 4, 7],
                'orders' => 41,
                'tags' => ['n8n', 'automation', 'make', 'webhooks', 'crm'],
                'palette' => [[16, 185, 129], [6, 182, 212]],
            ],
            [
                'seller' => 'marcus_growth',
                'cat' => 'digital-marketing',
                'sub' => 'seo',
                'title' => 'I will run a deep technical SEO audit and Schema markup overhaul',
                'prices' => [80, 175, 340],
                'days' => [2, 5, 8],
                'orders' => 49,
                'tags' => ['technical seo', 'schema', 'google ranking', 'audit', 'saas seo'],
                'palette' => [[217, 119, 6], [234, 88, 12]],
            ],
            [
                'seller' => 'marcus_growth',
                'cat' => 'digital-marketing',
                'sub' => 'seo',
                'title' => 'I will craft keyword strategy and conversion SEO content roadmap',
                'prices' => [45, 110, 220],
                'days' => [2, 4, 6],
                'orders' => 27,
                'tags' => ['keyword research', 'seo strategy', 'content', 'growth', 'organic'],
                'palette' => [[234, 179, 8], [217, 119, 6]],
            ],
            [
                'seller' => 'tariq_motion',
                'cat' => 'video-animation',
                'sub' => 'saas-product-explainers',
                'title' => 'I will produce a sleek 60 second SaaS UI motion demo launch video',
                'prices' => [120, 260, 490],
                'days' => [3, 5, 9],
                'orders' => 36,
                'tags' => ['saas video', 'motion graphics', 'product demo', 'after effects', 'explainer'],
                'palette' => [[2, 132, 199], [79, 70, 229]],
            ],
            [
                'seller' => 'tariq_motion',
                'cat' => 'video-animation',
                'sub' => 'saas-product-explainers',
                'title' => 'I will animate custom Lottie micro interactions for web and mobile',
                'prices' => [60, 140, 280],
                'days' => [2, 4, 6],
                'orders' => 19,
                'tags' => ['lottie', 'ui animation', 'micro interaction', 'json', 'motion'],
                'palette' => [[14, 165, 233], [99, 102, 241]],
            ],
        ];

        $categories = Category::query()->where('level', 1)->get()->keyBy('slug');
        $subcategories = Category::query()
            ->where('level', 2)
            ->with(['children', 'metadataAttributes.options', 'packageFeatures'])
            ->get()
            ->keyBy('slug');

        foreach ($catalog as $item) {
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

            $plainDesc = "Looking for dependable, senior-level execution for your next milestone? I specialize in {$sub->name} with clean architecture, proactive daily updates, and production-ready deliverables tailored for international teams.\n\nWhat you get with every order:\n• Clear project kickoff and milestone breakdown before work starts.\n• Clean, maintainable output following modern industry best practices.\n• Responsive communication and structured revision rounds.\n• Full commercial rights upon final delivery approval.\n\nSend a quick message with your project scope or pick the package tier that best fits your timeline and budget.";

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
                'impressions_count' => $item['orders'] * 18,
                'clicks_count' => $item['orders'] * 5,
                'published_at' => now()->subDays(random_int(2, 40)),
                'reviewed_at' => now()->subDays(random_int(1, 40)),
            ])->save();

            $tierConfigs = [
                [GigPackageTier::Basic, 'Starter', 'Essential core deliverables to get launched quickly', $item['prices'][0], $item['days'][0], 2, false, 1],
                [GigPackageTier::Standard, 'Growth', 'Complete production scope with priority revisions', $item['prices'][1], $item['days'][1], 5, true, 3],
                [GigPackageTier::Premium, 'Enterprise', 'End-to-end flagship build & dedicated polish', $item['prices'][2], $item['days'][2], null, true, 6],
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
                'title' => 'Extra Fast Delivery',
                'description' => 'Prioritize this order at the top of my queue.',
                'price_cents' => 3500,
                'extra_days' => -1,
                'is_enabled' => true,
                'sort_order' => 0,
            ]);

            $gig->faqs()->create([
                'question' => 'Can we customize scope before placing an order?',
                'answer' => 'Yes — feel free to review the packages or request a tailored custom offer anytime.',
                'sort_order' => 0,
            ]);

            $gig->requirements()->create([
                'question' => 'Share your project goals, brand references, and target launch timeline.',
                'type' => GigRequirementType::FreeText,
                'is_required' => true,
                'sort_order' => 0,
            ]);

            $coverPath = $this->generateCoverImage($slug, $cat->name, $item['palette'][0], $item['palette'][1]);
            $gig->media()->create([
                'type' => GigMediaType::Image,
                'disk' => 'public',
                'path' => $coverPath,
                'thumbnail_path' => $coverPath,
                'original_name' => "{$slug}.jpg",
                'mime_type' => 'image/jpeg',
                'size_bytes' => Storage::disk('public')->size($coverPath),
                'width' => 1280,
                'height' => 769,
                'sort_order' => 0,
            ]);

            if ($item['orders'] >= 65) {
                $gig->forceFill(['is_featured' => true])->saveQuietly();
            }

            app(GigRankingService::class)->recomputeGig($gig);
            app(GigTelemetryService::class)->ensureHistoricalBackfill($gig);
            app(\App\Services\Ranking\GigTelemetryService::class)->ensureHistoricalBackfill($gig);
        }
    }

    /**
     * Generates a clean 1280x769 gradient card image via PHP GD on the public disk.
     *
     * @param  array{0: int, 1: int, 2: int}  $c1
     * @param  array{0: int, 1: int, 2: int}  $c2
     */
    private function generateCoverImage(string $slug, string $label, array $c1, array $c2): string
    {
        $path = "gigs/demo/{$slug}.jpg";
        if (Storage::disk('public')->exists($path)) {
            return $path;
        }

        if (! function_exists('imagecreatetruecolor')) {
            Storage::disk('public')->put($path, '');

            return $path;
        }

        $w = 1280;
        $h = 769;
        $img = imagecreatetruecolor($w, $h);
        if (! $img) {
            Storage::disk('public')->put($path, '');

            return $path;
        }

        // Smooth diagonal-feel vertical gradient bands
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

        // Subtle geometric overlay circles for visual depth
        imagealphablending($img, true);
        $glow = imagecolorallocatealpha($img, 255, 255, 255, 112);
        if ($glow !== false) {
            imagefilledellipse($img, 1020, 180, 520, 520, $glow);
            imagefilledellipse($img, 220, 650, 380, 380, $glow);
        }

        $textColor = imagecolorallocatealpha($img, 255, 255, 255, 25);
        if ($textColor !== false) {
            imagestring($img, 5, 72, 66, strtoupper($label).'  |  HIRELY VERIFIED', $textColor);
        }

        ob_start();
        imagejpeg($img, null, 88);
        $bytes = ob_get_clean();
        imagedestroy($img);

        Storage::disk('public')->put($path, is_string($bytes) ? $bytes : '');

        return $path;
    }
}
