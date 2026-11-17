<?php

namespace Database\Seeders;

use App\Enums\JobContractType;
use App\Enums\JobDuration;
use App\Enums\JobExperienceLevel;
use App\Enums\JobStatus;
use App\Enums\JobVisibility;
use App\Models\Category;
use App\Models\ProjectJob;
use App\Models\Skill;
use App\Models\User;
use App\Services\Jobs\ConnectsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Seeds sample international Upwork-style jobs for local/staging previews.
 */
class DemoJobsSeeder extends Seeder
{
    public function run(): void
    {
        $buyer = User::query()->where('username', 'ben')->first();
        if (! $buyer) {
            return;
        }

        /** @var ConnectsService $connects */
        $connects = app(ConnectsService::class);
        $now = CarbonImmutable::now();

        $specs = [
            [
                'cat' => 'programming-tech',
                'title' => 'Senior Full-Stack Engineer for International Fintech Marketplace',
                'description' => "We are scaling our multi-currency freelancer marketplace on Laravel 12, React 19, and Stripe Connect.\n\nLooking for a principal-level engineer to build milestone escrow APIs, webhook idempotency guards, and comprehensive Pest test suites.",
                'type' => JobContractType::Fixed,
                'min' => 350000,
                'max' => 600000,
                'duration' => JobDuration::OneToThreeMonths,
                'level' => JobExperienceLevel::Expert,
                'skills' => ['laravel', 'react', 'typescript', 'stripe'],
            ],
            [
                'cat' => 'graphics-design',
                'title' => 'Brand Identity Refresh & Motion Guidelines for AI Startup',
                'description' => "Seeking a senior brand & product designer to refresh our dark/light visual language, Figma token library, logo suite, and Framer Motion spring presets.\n\nWeekly design critiques and asynchronous Loom reviews.",
                'type' => JobContractType::Hourly,
                'min' => 4500,
                'max' => 7500,
                'duration' => JobDuration::OneToFourWeeks,
                'level' => JobExperienceLevel::Intermediate,
                'skills' => ['brand-identity', 'figma', 'logo-design'],
            ],
            [
                'cat' => 'ai-automation',
                'title' => 'Production Gemini RAG Support Assistant & n8n Triage Pipeline',
                'description' => 'Build a grounded helpdesk RAG pipeline using Gemini embeddings, PostgreSQL pgvector, and n8n ticket escalation workflows with evaluation harness metrics.',
                'type' => JobContractType::Fixed,
                'min' => 120000,
                'max' => 180000,
                'duration' => JobDuration::OneToFourWeeks,
                'level' => JobExperienceLevel::Expert,
                'skills' => ['ai-agents', 'openai-gemini-api', 'python', 'n8n-zapier'],
            ],
            [
                'cat' => 'digital-marketing',
                'title' => 'Technical SEO Audit & B2B Search Growth Execution',
                'description' => 'Full programmatic SEO architecture, Core Web Vitals cleanup, structured Schema.org rollout, and quarterly content cluster strategy for our SaaS web app.',
                'type' => JobContractType::Hourly,
                'min' => 3500,
                'max' => 5500,
                'duration' => JobDuration::ThreePlusMonths,
                'level' => JobExperienceLevel::Intermediate,
                'skills' => ['seo', 'content-marketing'],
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
}
