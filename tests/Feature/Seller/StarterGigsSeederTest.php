<?php

use App\Enums\GigStatus;
use App\Enums\JobStatus;
use App\Models\Gig;
use App\Models\GigDailyStat;
use App\Models\ProjectJob;
use App\Models\User;
use Database\Seeders\StarterGigsSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('starter gigs seeder creates 8 active marketplace gigs, telemetry, cover images, and 3 open jobs idempotently', function () {
    Storage::fake('public');

    $this->seed(StarterGigsSeeder::class);

    expect(Gig::query()->where('status', GigStatus::Active->value)->count())->toBe(8)
        ->and(ProjectJob::query()->where('status', JobStatus::Open->value)->count())->toBe(3)
        ->and(GigDailyStat::query()->count())->toBeGreaterThan(0);

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    expect($seller->gigs()->count())->toBe(2);

    // Every seeded gig has 3 pricing tiers, cover media, tags, FAQs, and ranking score
    foreach (Gig::with(['packages', 'media', 'tags', 'faqs'])->get() as $gig) {
        expect($gig->packages)->toHaveCount(3)
            ->and($gig->media)->toHaveCount(1)
            ->and($gig->tags->count())->toBeGreaterThan(0)
            ->and($gig->faqs->count())->toBeGreaterThan(0)
            ->and($gig->ranking_score)->toBeGreaterThan(0.0);

        Storage::disk('public')->assertExists($gig->media->first()->path);
    }

    // Running again is strictly idempotent (zero duplicates)
    $this->seed(StarterGigsSeeder::class);
    expect(Gig::query()->count())->toBe(8)
        ->and(ProjectJob::query()->count())->toBe(3);

    // Homepage and /gigs showcase seeded services & jobs cleanly
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('featuredGigs', 6)
            ->has('featuredJobs', 3)
            ->where('platformStats.activeGigs', 8)
        );
});
