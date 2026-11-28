<?php

namespace Database\Seeders;

use App\Enums\ContestBidStatus;
use App\Enums\ContestStatus;
use App\Models\BidcoinTransaction;
use App\Models\Category;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\Skill;
use App\Models\User;
use App\Services\Contests\BidcoinService;
use App\Services\Contests\ContestScoringService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Production-safe, idempotent seeder for starter Bidcoin balances, 3 active Project Contests,
 * and competitive seller bids demonstrating Top Bid and Top Application leaderboards.
 */
class StarterContestsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            TaxonomySeeder::class,
            StarterAccountsSeeder::class,
            StarterGigsSeeder::class,
        ]);

        $bidcoins = app(BidcoinService::class);
        $scoring = app(ContestScoringService::class);

        $buyer = User::query()->where('email', 'buyer@mitlance.com')->first();
        if (! $buyer) {
            return;
        }

        $sellerEmails = [
            'seller@mitlance.com',
            'farhan@mitlance.com',
            'nadia@mitlance.com',
            'daniel@mitlance.com',
            'sadia@mitlance.com',
        ];

        /** @var array<string, User> $sellers */
        $sellers = [];
        foreach ($sellerEmails as $email) {
            $u = User::query()->where('email', $email)->first();
            if (! $u) {
                continue;
            }
            $sellers[$email] = $u;

            $alreadyGranted = BidcoinTransaction::query()
                ->where('user_id', $u->id)
                ->where('type', 'welcome_grant')
                ->exists();

            if (! $alreadyGranted && $u->bidcoin_balance < 120) {
                $bidcoins->credit(
                    user: $u,
                    amount: 120,
                    type: 'welcome_grant',
                    description: 'Mitlance Verified Specialist Starter Bidcoins Grant',
                );
            }
        }

        $now = CarbonImmutable::now();

        $contestSpecs = [
            [
                'number' => 'CNT-2026-SAAS01',
                'title' => 'Multi-Tenant SaaS Analytics Dashboard UI & React Component Architecture',
                'cat' => 'programming-tech',
                'sub' => 'web-application-development',
                'prize_cents' => 85000,
                'min_bidcoins' => 10,
                'guaranteed' => true,
                'featured' => true,
                'days_left' => 6,
                'description' => 'We are launching a B2B SaaS analytics workspace and running an open project contest for the best architecture proposal + interactive dashboard prototype. Winning specialist receives the $850 guaranteed prize and priority for ongoing engineering retainers.',
                'deliverables' => 'Interactive React + TypeScript dashboard prototype, modular Tailwind component tokens, responsive dark/light layout, and clean state architecture docs.',
                'skills' => ['laravel', 'react', 'typescript', 'tailwind-css'],
                'bids' => [
                    [
                        'email' => 'seller@mitlance.com',
                        'bidcoins' => 35,
                        'boost_count' => 1,
                        'delivery_days' => 5,
                        'rating' => 5,
                        'status' => ContestBidStatus::Shortlisted,
                        'pitch' => 'I specialize in scalable Laravel 12 + React 19 SaaS dashboards with zero-lag real-time widgets, accessible Radix primitives, and strict TypeScript contracts. I will deliver a production-ready clickable workspace with full token hierarchy and clean code.',
                        'highlights' => '3-tier KPI cockpit, filterable revenue charts, CSV export module, keyboard-accessible command bar, and Storybook-ready components.',
                        'portfolio' => 'https://mitlance.com/@mitlance_seller',
                    ],
                    [
                        'email' => 'nadia@mitlance.com',
                        'bidcoins' => 28,
                        'boost_count' => 0,
                        'delivery_days' => 6,
                        'rating' => 4,
                        'status' => ContestBidStatus::Submitted,
                        'pitch' => 'In addition to clean React architecture, I can embed AI anomaly explanations directly inside your KPI tiles so customers instantly understand revenue spikes or churn dips without exporting spreadsheets.',
                        'highlights' => 'React dashboard shell, AI insight drawer, automated metric alerts schema, and streaming data hooks.',
                        'portfolio' => 'https://mitlance.com/@nadia_ai',
                    ],
                    [
                        'email' => 'farhan@mitlance.com',
                        'bidcoins' => 18,
                        'boost_count' => 0,
                        'delivery_days' => 4,
                        'rating' => 5,
                        'status' => ContestBidStatus::Shortlisted,
                        'pitch' => 'I will craft an ultra-crisp Linear/Stripe-inspired dashboard system in Figma + Tailwind tokens focused on effortless visual hierarchy, scannable tables, and mobile responsiveness.',
                        'highlights' => 'Complete Figma component library, dark/light color tokens, and developer handoff spec.',
                        'portfolio' => 'https://mitlance.com/@farhan_design',
                    ],
                ],
            ],
            [
                'number' => 'CNT-2026-BRND02',
                'title' => 'Global Fintech Brand Identity, Minimalist Logo & Motion Reveal Contest',
                'cat' => 'graphics-design',
                'sub' => 'logo-brand-identity',
                'prize_cents' => 45000,
                'min_bidcoins' => 8,
                'guaranteed' => true,
                'featured' => true,
                'days_left' => 4,
                'description' => 'Seeking a distinctive, timeless visual identity for our cross-border settlement brand. Submit your creative direction, minimalist logo rationale, typography pairing, and brand guideline plan.',
                'deliverables' => 'Primary & monochrome SVG logo pack, 18-page brand book PDF, social avatar kit, and optional 5-second logo stinger.',
                'skills' => ['brand-identity', 'logo-design', 'figma'],
                'bids' => [
                    [
                        'email' => 'farhan@mitlance.com',
                        'bidcoins' => 30,
                        'boost_count' => 1,
                        'delivery_days' => 3,
                        'rating' => 5,
                        'status' => ContestBidStatus::Shortlisted,
                        'pitch' => 'I design precision geometric marks for fintech startups that scale cleanly from 16px favicons to billboard campaigns. You will receive 3 distinct strategic directions, custom wordmark kerning, and a full Figma brand kit.',
                        'highlights' => '3 logo concepts, full vector AI/EPS/SVG exports, color accessibility guide, and app icon pack.',
                        'portfolio' => 'https://mitlance.com/@farhan_design',
                    ],
                    [
                        'email' => 'sadia@mitlance.com',
                        'bidcoins' => 24,
                        'boost_count' => 0,
                        'delivery_days' => 4,
                        'rating' => 4,
                        'status' => ContestBidStatus::Submitted,
                        'pitch' => 'Beyond a crisp logo mark, I will pair your brand reveal with a smooth 60fps Lottie and MP4 motion logo sting ready for your onboarding splash screen and investor pitch deck.',
                        'highlights' => 'Minimalist logo + 4K motion reveal + lightweight JSON Lottie animation.',
                        'portfolio' => 'https://mitlance.com/@sadia_motion',
                    ],
                ],
            ],
            [
                'number' => 'CNT-2026-AIAG03',
                'title' => 'Autonomous Customer Support RAG Agent & n8n Ticket Triage Contest',
                'cat' => 'ai-automation',
                'sub' => 'ai-agents-chatbots',
                'prize_cents' => 95000,
                'min_bidcoins' => 12,
                'guaranteed' => false,
                'featured' => false,
                'days_left' => 9,
                'description' => 'We want an AI automation architect to design and ship a zero-hallucination RAG support agent synced with our Help Center and n8n escalation routing. Compete with your architecture blueprint and live demo strategy.',
                'deliverables' => 'Production RAG pipeline with citation grounding, n8n Slack/CRM escalation webhook workflow, evaluation test suite, and handover guide.',
                'skills' => ['ai-agents', 'openai-gemini-api', 'n8n-zapier'],
                'bids' => [
                    [
                        'email' => 'nadia@mitlance.com',
                        'bidcoins' => 42,
                        'boost_count' => 2,
                        'delivery_days' => 5,
                        'rating' => 5,
                        'status' => ContestBidStatus::Shortlisted,
                        'pitch' => 'I build deterministic citation-grounded Gemini & OpenAI RAG pipelines with strict confidence thresholds, automatic human handoff when intent is ambiguous, and real-time Slack/Helpdesk escalation in n8n.',
                        'highlights' => 'Hybrid semantic + BM25 retrieval, hallucination guardrail evals, n8n workflow JSON, and latency telemetry dashboard.',
                        'portfolio' => 'https://mitlance.com/@nadia_ai',
                    ],
                    [
                        'email' => 'seller@mitlance.com',
                        'bidcoins' => 26,
                        'boost_count' => 0,
                        'delivery_days' => 7,
                        'rating' => 4,
                        'status' => ContestBidStatus::Submitted,
                        'pitch' => 'Full Laravel + vector index integration with native webhook signatures, role-aware KB scoping, and audited ticket auto-creation directly inside your existing support desk.',
                        'highlights' => 'Laravel service integration, queued ingestion jobs, strict PII redaction middleware, and Pest test coverage.',
                        'portfolio' => 'https://mitlance.com/@mitlance_seller',
                    ],
                    [
                        'email' => 'daniel@mitlance.com',
                        'bidcoins' => 15,
                        'boost_count' => 0,
                        'delivery_days' => 6,
                        'rating' => null,
                        'status' => ContestBidStatus::Submitted,
                        'pitch' => 'I will structure your knowledge base taxonomy and FAQ schema first so both Google Search and your RAG chunker retrieve high-precision answers with zero stale duplicates.',
                        'highlights' => 'KB content chunking audit, Schema.org FAQ markup, and n8n auto-sync triggers.',
                        'portfolio' => 'https://mitlance.com/@daniel_growth',
                    ],
                ],
            ],
        ];

        foreach ($contestSpecs as $spec) {
            $contest = Contest::query()->where('contest_number', $spec['number'])->first();
            $category = Category::query()->where('slug', $spec['cat'])->first();
            $subcategory = Category::query()->where('slug', $spec['sub'])->first();

            if (! $category) {
                continue;
            }

            if (! $contest) {
                /** @var Contest $contest */
                $contest = Contest::query()->create([
                    'contest_number' => $spec['number'],
                    'buyer_id' => $buyer->id,
                    'category_id' => $category->id,
                    'subcategory_id' => $subcategory?->id,
                    'title' => $spec['title'],
                    'slug' => Contest::generateSlug($spec['title']),
                    'description' => $spec['description'],
                    'deliverables_summary' => $spec['deliverables'],
                    'prize_cents' => $spec['prize_cents'],
                    'currency' => 'USD',
                    'min_bidcoins' => $spec['min_bidcoins'],
                    'is_guaranteed' => $spec['guaranteed'],
                    'starts_at' => $now->subDay(),
                    'ends_at' => $now->addDays($spec['days_left']),
                ]);

                $contest->forceFill([
                    'is_featured' => $spec['featured'],
                    'status' => ContestStatus::Open,
                ])->save();

                $skillIds = Skill::query()->whereIn('slug', $spec['skills'])->pluck('id')->all();
                if ($skillIds !== []) {
                    $contest->skills()->sync($skillIds);
                }
            }

            foreach ($spec['bids'] as $bidSpec) {
                $seller = $sellers[$bidSpec['email']] ?? null;
                if (! $seller) {
                    continue;
                }

                if (ContestBid::query()->where('contest_id', $contest->id)->where('seller_id', $seller->id)->exists()) {
                    continue;
                }

                // Ensure seller has enough balance before debiting seeded bid
                if ($seller->bidcoin_balance < $bidSpec['bidcoins']) {
                    $bidcoins->credit(
                        user: $seller,
                        amount: $bidSpec['bidcoins'] + 40,
                        type: 'welcome_grant',
                        description: 'Starter Bidcoin top-up for showcase contest bidding',
                    );
                }

                /** @var ContestBid $bid */
                $bid = ContestBid::query()->create([
                    'contest_id' => $contest->id,
                    'seller_id' => $seller->id,
                    'bidcoins_spent' => $bidSpec['bidcoins'],
                    'boost_count' => $bidSpec['boost_count'],
                    'delivery_days' => $bidSpec['delivery_days'],
                    'pitch' => $bidSpec['pitch'],
                    'deliverable_highlights' => $bidSpec['highlights'],
                    'portfolio_url' => $bidSpec['portfolio'],
                    'buyer_rating' => $bidSpec['rating'],
                    'status' => $bidSpec['status'],
                ]);

                $bidcoins->debit(
                    user: $seller,
                    amount: $bidSpec['bidcoins'],
                    type: 'contest_bid',
                    description: "Bid {$bidSpec['bidcoins']} Bidcoins on {$contest->contest_number}: {$contest->title}",
                    refType: ContestBid::class,
                    refId: $bid->id,
                    meta: ['contest_id' => $contest->id],
                );
            }

            $scoring->recomputeContest($contest);
        }
    }
}
