<?php

use App\Enums\ContestBidStatus;
use App\Enums\ContestStatus;
use App\Enums\LedgerDirection;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\BidcoinTransaction;
use App\Models\Category;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PlatformSetting;
use App\Models\Skill;
use App\Models\User;
use App\Services\Contests\BidcoinService;
use App\Services\EscrowLedgerService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StarterAccountsSeeder;
use Database\Seeders\StarterContestsSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('seller can purchase bidcoin packs with zero-sum ledger recording and invoice', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $beforeBalance = $seller->bidcoin_balance;

    // Buyer without seller role cannot access seller bidcoins
    $this->actingAs($buyer)
        ->post(route('seller.bidcoins.purchase'), ['pack_key' => 'pro'])
        ->assertForbidden();

    // Seller purchases Pro pack (150 + 25 bonus = 175 Bidcoins)
    $this->actingAs($seller)
        ->post(route('seller.bidcoins.purchase'), ['pack_key' => 'pro'])
        ->assertRedirect();

    $seller->refresh();
    expect($seller->bidcoin_balance)->toBe($beforeBalance + 175)
        ->and(BidcoinTransaction::query()->where('user_id', $seller->id)->where('type', 'pack_purchase')->count())->toBe(1)
        ->and(Invoice::query()->where('user_id', $seller->id)->where('purpose', 'bidcoins')->count())->toBe(1);

    // Ledger zero-sum invariant holds strictly
    $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');
    expect($debits)->toBeGreaterThan(0)->and($debits)->toBe($credits);
});

test('buyer launches contest, sellers compete and boost for top bid, and buyer awards winner with escrow payout', function () {
    Storage::fake('public');
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $sellerA = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $sellerB = User::factory()->create(['username' => 'bidder_beta', 'email_verified_at' => now()]);
    $sellerB->assignRole([Role::Buyer->value, Role::Seller->value]);

    /** @var BidcoinService $bidcoins */
    $bidcoins = app(BidcoinService::class);
    $bidcoins->credit($sellerA, 100, 'welcome_grant', 'Test credit A');
    $bidcoins->credit($sellerB, 100, 'welcome_grant', 'Test credit B');

    $category = Category::query()->where('level', 1)->firstOrFail();
    $skill = Skill::query()->firstOrFail();

    // Buyer launches contest
    $this->actingAs($buyer)
        ->post(route('contests.store'), [
            'title' => 'Enterprise Mobile Banking UI Contest',
            'category_id' => $category->id,
            'description' => 'Design a clean, institutional-grade mobile banking experience with cards, transfers, and analytics screens.',
            'deliverables_summary' => 'Complete Figma file + design tokens.',
            'prize_dollars' => 500,
            'min_bidcoins' => 10,
            'duration_days' => 7,
            'is_guaranteed' => true,
            'skill_ids' => [$skill->id],
        ])
        ->assertRedirect();

    $contest = Contest::query()->latest('id')->firstOrFail();
    expect($contest->prize_cents)->toBe(50000)
        ->and($contest->min_bidcoins)->toBe(10)
        ->and($contest->status)->toBe(ContestStatus::Open);

    // Seller A bids 15 Bidcoins -> becomes #1 Top Bid
    $this->actingAs($sellerA)
        ->post(route('contests.bids.store', $contest), [
            'bidcoins' => 15,
            'delivery_days' => 5,
            'pitch' => 'I have 8 years designing clean fintech interfaces and will deliver a production Figma system with full components.',
            'deliverable_highlights' => 'Figma kit, dark mode tokens, interactive flows.',
            'portfolio_url' => 'https://mitlance.com/@mitlance_seller',
        ])
        ->assertRedirect();

    $bidA = ContestBid::query()->where('contest_id', $contest->id)->where('seller_id', $sellerA->id)->firstOrFail();
    expect($contest->fresh()?->highest_bidcoins)->toBe(15);

    // Seller B outbids with 30 Bidcoins -> takes #1 Top Bid
    $this->actingAs($sellerB)
        ->post(route('contests.bids.store', $contest), [
            'bidcoins' => 30,
            'delivery_days' => 4,
            'pitch' => 'Senior product designer specializing in international banking UX, responsive prototyping, and accessibility standards.',
            'deliverable_highlights' => 'Interactive prototype + responsive assets.',
            'portfolio_url' => 'https://example.com/portfolio',
        ])
        ->assertRedirect();

    $bidB = ContestBid::query()->where('contest_id', $contest->id)->where('seller_id', $sellerB->id)->firstOrFail();
    expect($contest->fresh()?->highest_bidcoins)->toBe(30);

    // Seller A boosts by +20 Bidcoins (total 35) -> reclaims #1 Top Bid
    $this->actingAs($sellerA)
        ->post(route('contests.bids.boost', [$contest, $bidA]), ['extra_bidcoins' => 20])
        ->assertRedirect();

    $bidA->refresh();
    $contest->refresh();
    expect($bidA->bidcoins_spent)->toBe(35)
        ->and($bidA->boost_count)->toBe(1)
        ->and($contest->highest_bidcoins)->toBe(35)
        ->and($contest->total_bidcoins_staked)->toBe(65);

    // Buyer rates and shortlists Seller B, then inspects Buyer Contest Dashboard
    $this->actingAs($buyer)
        ->post(route('contests.bids.review', [$contest, $bidB]), [
            'status' => ContestBidStatus::Shortlisted->value,
            'buyer_rating' => 5,
            'buyer_note' => 'Strong portfolio and fastest delivery.',
        ])
        ->assertRedirect();

    $this->actingAs($buyer)
        ->get(route('contests.mine.show', $contest))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('contests/manage')
            ->where('topBid.id', $bidA->id)
            ->where('topBid.bidcoins_spent', 35)
            ->has('bids', 2)
            ->where('contest.total_bidcoins_staked', 65));

    // Buyer cannot bid on own contest; non-owner cannot manage contest
    $buyer->assignRole(Role::Seller->value);
    $this->actingAs($buyer)
        ->post(route('contests.bids.store', $contest), [
            'bidcoins' => 50,
            'delivery_days' => 3,
            'pitch' => 'Trying to bid on my own contest which must always be forbidden.',
        ])
        ->assertForbidden();

    $this->actingAs($sellerA)
        ->get(route('contests.mine.show', $contest))
        ->assertForbidden();

    // Buyer awards winner (Seller B) -> double-entry escrow payout + zero-sum invariant
    $this->actingAs($buyer)
        ->post(route('contests.bids.award', [$contest, $bidB]))
        ->assertRedirect();

    $contest->refresh();
    $bidB->refresh();
    $bidA->refresh();

    expect($contest->status)->toBe(ContestStatus::Awarded)
        ->and($contest->winner_bid_id)->toBe($bidB->id)
        ->and($contest->winner_user_id)->toBe($sellerB->id)
        ->and($bidB->status)->toBe(ContestBidStatus::Winner)
        ->and($bidA->status)->toBe(ContestBidStatus::Declined);

    $balances = app(EscrowLedgerService::class)->sellerBalances($sellerB->id);
    $expectedNet = 50000 - (int) round(50000 * (PlatformSetting::contestRules()['contest_commission_percent'] / 100));
    expect($balances['pending_clearance_cents'])->toBe($expectedNet);

    $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');
    expect($debits)->toBe($credits);
});

test('cancelling an open contest refunds bidcoins idempotently to all active bidders', function () {
    $this->seed([RolesAndPermissionsSeeder::class, TaxonomySeeder::class, StarterAccountsSeeder::class]);

    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();

    /** @var BidcoinService $bidcoins */
    $bidcoins = app(BidcoinService::class);
    $bidcoins->credit($seller, 80, 'welcome_grant', 'Initial test credit');

    $category = Category::query()->where('level', 1)->firstOrFail();
    $contest = Contest::query()->create([
        'contest_number' => Contest::generateContestNumber(),
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Cancel Refund Verification Contest',
        'slug' => Contest::generateSlug('Cancel Refund Verification Contest'),
        'description' => 'Detailed brief verifying automatic Bidcoin refund on contest cancellation.',
        'prize_cents' => 30000,
        'min_bidcoins' => 10,
        'starts_at' => CarbonImmutable::now(),
        'ends_at' => CarbonImmutable::now()->addDays(5),
    ]);

    $this->actingAs($seller)
        ->post(route('contests.bids.store', $contest), [
            'bidcoins' => 25,
            'delivery_days' => 4,
            'pitch' => 'Detailed application staking 25 Bidcoins to test automatic cancellation refund.',
        ])
        ->assertRedirect();

    expect($seller->fresh()?->bidcoin_balance)->toBe(55);

    $this->actingAs($buyer)
        ->post(route('contests.cancel', $contest))
        ->assertRedirect();

    expect($contest->fresh()?->status)->toBe(ContestStatus::Cancelled)
        ->and($seller->fresh()?->bidcoin_balance)->toBe(80);

    // Calling refundContestBids again is strictly idempotent
    expect($bidcoins->refundContestBids($contest->fresh()))->toBe(0)
        ->and($seller->fresh()?->bidcoin_balance)->toBe(80);
});

test('rbac enforces strict separation across super admin, admin, support, seller, and buyer', function () {
    Storage::fake('public');
    $this->seed(StarterContestsSeeder::class);

    $superAdmin = User::query()->where('email', 'superadmin@mitlance.com')->firstOrFail();
    $admin = User::query()->where('email', 'admin@mitlance.com')->firstOrFail();
    $support = User::query()->where('email', 'support@mitlance.com')->firstOrFail();
    $seller = User::query()->where('email', 'seller@mitlance.com')->firstOrFail();
    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $contest = Contest::query()->firstOrFail();
    $bid = $contest->bids()->firstOrFail();

    // 1. Super Admin has complete access including Bidcoin economy governance
    $this->actingAs($superAdmin)->get(route('admin.contests.index'))->assertOk();
    $this->actingAs($superAdmin)->get(route('admin.contests.show', $contest))->assertOk();
    $this->actingAs($superAdmin)->get(route('admin.bidcoins.index'))->assertOk();

    $beforeSellerBc = $seller->bidcoin_balance;
    $this->actingAs($superAdmin)
        ->post(route('admin.bidcoins.adjust'), [
            'user_id' => $seller->id,
            'direction' => 'grant',
            'amount' => 50,
            'reason' => 'Verified top performer promotional grant',
        ])
        ->assertRedirect();
    expect($seller->fresh()?->bidcoin_balance)->toBe($beforeSellerBc + 50)
        ->and(AuditLog::query()->where('action', 'bidcoin.admin_grant')->exists())->toBeTrue();

    $this->actingAs($superAdmin)
        ->put(route('admin.bidcoins.rules.update'), [
            'contests_enabled' => true,
            'default_min_bidcoins' => 8,
            'min_prize_dollars' => 30,
            'max_prize_dollars' => 25000,
            'default_duration_days' => 7,
            'max_duration_days' => 30,
            'contest_commission_percent' => 12.5,
            'refund_bidcoins_on_cancel' => true,
            'refund_percent_on_withdraw' => 50,
            'welcome_bidcoins_grant' => 30,
        ])
        ->assertRedirect();
    expect(PlatformSetting::contestRules()['contest_commission_percent'])->toBe(12.5);

    // 2. Admin can inspect & moderate contests, view Bidcoin ledger, but CANNOT alter Bidcoins/rules (Super Admin exclusive)
    $this->actingAs($admin)->get(route('admin.contests.index'))->assertOk();
    $this->actingAs($admin)->get(route('admin.bidcoins.index'))->assertOk();
    $this->actingAs($admin)
        ->post(route('admin.contests.moderate', $contest), ['action' => 'feature', 'reason' => 'Editorial spotlight'])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.bidcoins.adjust'), [
            'user_id' => $seller->id,
            'direction' => 'grant',
            'amount' => 10,
            'reason' => 'Unauthorized admin attempt',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->put(route('admin.bidcoins.rules.update'), ['contests_enabled' => false])
        ->assertForbidden();

    // 3. Support has read-only access under /support/contests and is blocked from moderation & admin panels
    $this->actingAs($support)
        ->get(route('support.contests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canModerate', false));
    $this->actingAs($support)->get(route('support.contests.show', $contest))->assertOk();
    $this->actingAs($support)->get(route('admin.contests.index'))->assertForbidden();
    $this->actingAs($support)
        ->post(route('admin.contests.bids.disqualify', [$contest, $bid]), ['reason' => 'Blocked for support'])
        ->assertForbidden();

    // 4. Marketplace members cannot access staff contest/bidcoin consoles; Staff are redirected to staff home
    $this->actingAs($buyer)->get(route('admin.contests.index'))->assertForbidden();
    $this->actingAs($seller)->get(route('admin.bidcoins.index'))->assertForbidden();
    $this->actingAs($superAdmin)->get(route('contests.create'))->assertRedirect(route('admin.dashboard'));
});

test('starter contests seeder is idempotent and expired contests transition cleanly via scheduled command', function () {
    Storage::fake('public');
    $this->seed(StarterContestsSeeder::class);

    expect(Contest::query()->count())->toBe(3)
        ->and(ContestBid::query()->count())->toBe(8);

    // Re-running seeder produces zero duplicates
    $this->seed(StarterContestsSeeder::class);
    expect(Contest::query()->count())->toBe(3)
        ->and(ContestBid::query()->count())->toBe(8);

    // Public catalog and sitemap expose contests
    $this->get(route('contests.index'))->assertOk();
    $this->get('/sitemap.xml')->assertOk()->assertSee('/contests');

    // Expire one contest with bids -> moves to judging; create empty expired contest -> moves to closed
    $contestWithBids = Contest::query()->where('bids_count', '>', 0)->firstOrFail();
    $contestWithBids->forceFill(['ends_at' => now()->subHour()])->save();

    $buyer = User::query()->where('email', 'buyer@mitlance.com')->firstOrFail();
    $category = Category::query()->where('level', 1)->firstOrFail();
    $emptyContest = Contest::query()->create([
        'contest_number' => Contest::generateContestNumber(),
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Expired Empty Contest Test',
        'slug' => Contest::generateSlug('Expired Empty Contest Test'),
        'description' => 'Contest with zero bids that expires and closes automatically.',
        'prize_cents' => 10000,
        'min_bidcoins' => 5,
        'starts_at' => CarbonImmutable::now()->subDays(5),
        'ends_at' => CarbonImmutable::now()->subMinute(),
    ]);

    $this->artisan('contests:close-expired')->assertSuccessful();

    expect($contestWithBids->fresh()?->status)->toBe(ContestStatus::Judging)
        ->and($emptyContest->fresh()?->status)->toBe(ContestStatus::Closed);

    // Verify scheduled command registration with overlap protection
    $schedule = app(Schedule::class);
    $event = collect($schedule->events())->first(fn ($e) => str_contains((string) $e->command, 'contests:close-expired'));
    expect($event)->not->toBeNull()
        ->and($event?->withoutOverlapping)->toBeTrue();
});
