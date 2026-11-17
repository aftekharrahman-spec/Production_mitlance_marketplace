<?php

use App\Enums\ContractStatus;
use App\Enums\JobContractType;
use App\Enums\JobDuration;
use App\Enums\JobExperienceLevel;
use App\Enums\JobStatus;
use App\Enums\JobVisibility;
use App\Enums\LedgerDirection;
use App\Enums\MilestoneStatus;
use App\Enums\ProposalStatus;
use App\Enums\TimesheetStatus;
use App\Models\Category;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\ContractTimesheet;
use App\Models\LedgerEntry;
use App\Models\ProjectJob;
use App\Models\Proposal;
use App\Models\SellerProfile;
use App\Models\Skill;
use App\Models\User;
use App\Services\EscrowLedgerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{buyer: User, seller: User, otherSeller: User, category: Category, skills: array<int, Skill>}
 */
function setupJobMarketplaceActors(): array
{
    $category = Category::query()->where('level', 1)->firstOrFail();
    $skills = Skill::query()->where('is_active', true)->limit(3)->get()->all();

    $buyer = User::factory()->buyer()->create([
        'username' => 'job_buyer_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $seller = User::factory()->seller()->create([
        'username' => 'job_seller_'.fake()->unique()->numberBetween(100, 9999),
        'connects_balance' => 60,
    ]);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'tagline' => 'Verified marketplace specialist',
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    $otherSeller = User::factory()->seller()->create([
        'username' => 'other_seller_'.fake()->unique()->numberBetween(100, 9999),
        'connects_balance' => 60,
    ]);
    SellerProfile::query()->create([
        'user_id' => $otherSeller->id,
        'display_name' => $otherSeller->name,
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    return compact('buyer', 'seller', 'otherSeller', 'category', 'skills');
}

function assertGlobalLedgerIsBalanced(): void
{
    $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
    $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');

    expect($debits)->toBe($credits)->and($debits)->toBeGreaterThan(0);
}

it('renders public jobs board and authenticated home page cleanly without hiding errors', function () {
    ['buyer' => $buyer, 'category' => $category, 'skills' => $skills] = setupJobMarketplaceActors();

    $publicJob = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Build Multi-Tenant SaaS Analytics Portal',
        'slug' => ProjectJob::generateSlug('Build Multi-Tenant SaaS Analytics Portal'),
        'description' => str_repeat('Detailed backend and React dashboard engineering brief. ', 3),
        'contract_type' => JobContractType::Fixed,
        'budget_min_cents' => 150000,
        'budget_max_cents' => 300000,
        'estimated_duration' => JobDuration::OneToThreeMonths,
        'experience_level' => JobExperienceLevel::Expert,
        'visibility' => JobVisibility::Public,
        'connects_cost' => 6,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);
    $publicJob->skills()->sync(array_map(fn (Skill $s) => $s->id, $skills));

    $inviteOnlyJob = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Confidential Stealth Security Audit',
        'slug' => ProjectJob::generateSlug('Confidential Stealth Security Audit'),
        'description' => str_repeat('Private security assessment for invited specialists only. ', 3),
        'contract_type' => JobContractType::Hourly,
        'budget_min_cents' => 6000,
        'budget_max_cents' => 9000,
        'estimated_duration' => JobDuration::OneToFourWeeks,
        'experience_level' => JobExperienceLevel::Expert,
        'visibility' => JobVisibility::InviteOnly,
        'connects_cost' => 6,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    $this->get(route('jobs.create'))->assertRedirect(route('login'));
    $this->get(route('jobs.mine'))->assertRedirect(route('login'));
    $this->get(route('jobs.show', $inviteOnlyJob->slug))->assertForbidden();

    $this->get(route('jobs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('jobs/index')
            ->has('jobs', 1)
            ->where('jobs.0.slug', $publicJob->slug)
        );

    $this->actingAs($buyer)
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('unreadCounts.messages')
            ->has('featuredJobs', 1)
            ->where('featuredJobs.0.slug', $publicJob->slug)
        );
});

it('allows buyer to post a fixed job with brief attachments, accept proposals, then close job and refund connects', function () {
    Storage::fake('local');

    ['buyer' => $buyer, 'seller' => $seller, 'category' => $category, 'skills' => $skills] = setupJobMarketplaceActors();

    $this->actingAs($buyer)
        ->get(route('jobs.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('jobs/create'));

    $briefFile = UploadedFile::fake()->create('architecture-brief.pdf', 120, 'application/pdf');

    $response = $this->actingAs($buyer)->post(route('jobs.store'), [
        'title' => 'Senior Laravel Billing & Escrow Portal',
        'category_id' => $category->id,
        'description' => str_repeat('Implement Stripe Connect payment intents, escrow ledger rows, and React dashboard. ', 3),
        'contract_type' => 'fixed',
        'budget_min_dollars' => 1000,
        'budget_max_dollars' => 2000,
        'estimated_duration' => '1_to_4_weeks',
        'experience_level' => 'expert',
        'visibility' => 'public',
        'skill_ids' => array_map(fn (Skill $s) => $s->id, $skills),
        'attachments' => [$briefFile],
    ]);

    $job = ProjectJob::query()->where('buyer_id', $buyer->id)->firstOrFail();
    $response->assertRedirect(route('jobs.mine.show', $job));

    expect($job->connects_cost)->toBe(6);
    expect($job->attachments)->toHaveCount(1);

    // Public attachment download works when job is public
    $this->actingAs($seller)
        ->get(route('jobs.attachments.download', ['projectJob' => $job->slug, 'index' => 0]))
        ->assertOk();

    // Seller submits valid proposal -> 6 Connects debited cleanly
    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'I have delivered four multi-currency marketplace ledgers using Laravel 12 and strict Pest test coverage.',
            'bid_dollars' => 1800,
            'estimated_days' => 14,
            'milestones' => [
                ['title' => 'Schema & Ledger Service', 'amount_dollars' => 900, 'due_days' => 7],
                ['title' => 'UI & Pest Test Suite', 'amount_dollars' => 900, 'due_days' => 14],
            ],
        ])
        ->assertRedirect(route('seller.proposals.index'));

    $seller->refresh();
    $job->refresh();
    expect($seller->connects_balance)->toBe(54);
    expect($job->proposals_count)->toBe(1);

    // Buyer closes job before hiring -> seller gets all 6 Connects automatically refunded
    $this->actingAs($buyer)
        ->post(route('jobs.close', $job->id))
        ->assertRedirect();

    $job->refresh();
    $seller->refresh();
    expect($job->status)->toBe(JobStatus::Closed);
    expect($seller->connects_balance)->toBe(60);
});

it('enforces invite-only privacy until buyer invites freelancer by username', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'otherSeller' => $otherSeller, 'category' => $category] = setupJobMarketplaceActors();

    $job = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Private Invite-Only Smart Contract Audit',
        'slug' => ProjectJob::generateSlug('Private Invite-Only Smart Contract Audit'),
        'description' => str_repeat('Confidential security review for core protocol modules. ', 3),
        'contract_type' => JobContractType::Fixed,
        'budget_min_cents' => 200000,
        'budget_max_cents' => 400000,
        'estimated_duration' => JobDuration::OneToFourWeeks,
        'experience_level' => JobExperienceLevel::Expert,
        'visibility' => JobVisibility::InviteOnly,
        'connects_cost' => 6,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    // Uninvited seller is blocked from viewing or proposing
    $this->actingAs($otherSeller)->get(route('jobs.show', $job->slug))->assertForbidden();
    $this->actingAs($otherSeller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => str_repeat('Security specialist ready to start immediately. ', 2),
            'bid_dollars' => 3000,
        ])
        ->assertSessionHasErrors('proposal');

    // Buyer invites target seller
    $this->actingAs($buyer)
        ->post(route('jobs.invite', $job->id), [
            'username' => $seller->username,
            'message' => 'Would love your audit quote on this private brief.',
        ])
        ->assertRedirect();

    $this->actingAs($seller)->get(route('jobs.show', $job->slug))->assertOk();
    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Reviewed invite brief and prepared a complete two-phase milestone schedule.',
            'bid_dollars' => 3200,
        ])
        ->assertRedirect(route('seller.proposals.index'));
});

it('guards proposals against low connects, anti-circumvention contact info, duplicate bids, and supports bundle purchases', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'category' => $category] = setupJobMarketplaceActors();

    $seller->forceFill(['connects_balance' => 2])->save();

    $job = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Design High-Converting Fintech Onboarding Flow',
        'slug' => ProjectJob::generateSlug('Design High-Converting Fintech Onboarding Flow'),
        'description' => str_repeat('Design responsive Figma specs and interactive Motion transitions. ', 3),
        'contract_type' => JobContractType::Fixed,
        'budget_min_cents' => 60000,
        'budget_max_cents' => 120000,
        'estimated_duration' => JobDuration::OneToFourWeeks,
        'experience_level' => JobExperienceLevel::Intermediate,
        'visibility' => JobVisibility::Public,
        'connects_cost' => 6,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    // 1. NoContactInfo blocks off-platform emails
    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Please reach out directly to me at founder@example.com for faster turnaround.',
            'bid_dollars' => 900,
        ])
        ->assertSessionHasErrors('cover_letter');

    // 2. Buyer cannot submit proposal on buyer route or own job
    $this->actingAs($buyer)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Trying to apply to my own job brief which should fail validation.',
            'bid_dollars' => 900,
        ])
        ->assertForbidden();

    // 3. Insufficient Connects fails atomically without creating Proposal
    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Qualified senior product designer with five relevant SaaS case studies.',
            'bid_dollars' => 900,
        ])
        ->assertSessionHasErrors('connects');

    expect(Proposal::query()->where('project_job_id', $job->id)->count())->toBe(0);

    // 4. Seller buys starter 40 Connects pack -> ledger stays balanced
    $this->actingAs($seller)
        ->post(route('seller.connects.purchase'), ['bundle_key' => 'starter'])
        ->assertRedirect();

    $seller->refresh();
    expect($seller->connects_balance)->toBe(42);
    assertGlobalLedgerIsBalanced();

    // 5. Seller submits valid proposal -> duplicate bid fails, withdraw succeeds
    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Qualified senior product designer with five relevant SaaS case studies.',
            'bid_dollars' => 900,
        ])
        ->assertRedirect(route('seller.proposals.index'));

    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Duplicate bid submission attempt should always be blocked cleanly.',
            'bid_dollars' => 950,
        ])
        ->assertSessionHasErrors('proposal');

    $proposal = Proposal::query()->where('project_job_id', $job->id)->where('seller_id', $seller->id)->firstOrFail();

    $this->actingAs($seller)
        ->post(route('proposals.withdraw', $proposal->id))
        ->assertRedirect();

    $proposal->refresh();
    expect($proposal->status)->toBe(ProposalStatus::Withdrawn);
});

it('runs full fixed-price contract milestone escrow flow including deliverable submission, revision, approval, and refund', function () {
    Storage::fake('local');

    ['buyer' => $buyer, 'seller' => $seller, 'otherSeller' => $otherSeller, 'category' => $category] = setupJobMarketplaceActors();

    $job = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Build Escrow API & Admin Audit Dashboard',
        'slug' => ProjectJob::generateSlug('Build Escrow API & Admin Audit Dashboard'),
        'description' => str_repeat('Full fixed-price milestone engagement with private deliverable verification. ', 3),
        'contract_type' => JobContractType::Fixed,
        'budget_min_cents' => 80000,
        'budget_max_cents' => 150000,
        'estimated_duration' => JobDuration::OneToFourWeeks,
        'experience_level' => JobExperienceLevel::Expert,
        'visibility' => JobVisibility::Public,
        'connects_cost' => 6,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Proposing a crisp two-milestone delivery schedule backed by Pest tests.',
            'bid_dollars' => 1000,
            'milestones' => [
                ['title' => 'Milestone 1: Core API', 'amount_dollars' => 600, 'due_days' => 5],
                ['title' => 'Milestone 2: Bonus Scope', 'amount_dollars' => 400, 'due_days' => 10],
            ],
        ])
        ->assertRedirect();

    $proposal = Proposal::query()->where('project_job_id', $job->id)->firstOrFail();

    // Buyer shortlists then hires proposal
    $this->actingAs($buyer)
        ->post(route('proposals.status', $proposal->id), ['status' => 'shortlisted', 'buyer_note' => 'Top candidate'])
        ->assertRedirect();

    $this->actingAs($buyer)
        ->post(route('proposals.hire', $proposal->id))
        ->assertRedirect();

    /** @var Contract $contract */
    $contract = Contract::query()->where('proposal_id', $proposal->id)->firstOrFail();
    expect($contract->status)->toBe(ContractStatus::Active);
    expect($contract->milestones()->count())->toBe(2);

    /** @var ContractMilestone $ms1 */
    /** @var ContractMilestone $ms2 */
    [$ms1, $ms2] = $contract->milestones()->orderBy('sort_order')->get()->all();

    // Unrelated user cannot view or mutate contract
    $this->actingAs($otherSeller)->get(route('contracts.show', $contract->id))->assertForbidden();

    // Buyer funds Milestone 1 -> status becomes Funded & escrow debit == credit
    $this->actingAs($buyer)
        ->post(route('contracts.milestones.fund', ['contract' => $contract->id, 'milestone' => $ms1->id]))
        ->assertRedirect();

    $ms1->refresh();
    expect($ms1->status)->toBe(MilestoneStatus::Funded);

    // Seller submits deliverable -> Buyer requests revision -> Seller re-submits -> Buyer approves
    $deliveryZip = UploadedFile::fake()->create('core-api-release.zip', 256, 'application/zip');

    $this->actingAs($seller)
        ->post(route('contracts.milestones.submit', ['contract' => $contract->id, 'milestone' => $ms1->id]), [
            'submission_note' => 'Completed API endpoints, database migrations, and Pest regression suite.',
            'files' => [$deliveryZip],
        ])
        ->assertRedirect();

    $ms1->refresh();
    expect($ms1->status)->toBe(MilestoneStatus::Submitted);

    $this->actingAs($otherSeller)
        ->get(route('contracts.milestones.download', ['contract' => $contract->id, 'milestone' => $ms1->id, 'index' => 0]))
        ->assertForbidden();

    $this->actingAs($buyer)
        ->get(route('contracts.milestones.download', ['contract' => $contract->id, 'milestone' => $ms1->id, 'index' => 0]))
        ->assertOk();

    $this->actingAs($buyer)
        ->post(route('contracts.milestones.request-revision', ['contract' => $contract->id, 'milestone' => $ms1->id]), [
            'revision_note' => 'Please also include OpenAPI examples for the refund endpoint.',
        ])
        ->assertRedirect();

    expect($ms1->fresh()?->status)->toBe(MilestoneStatus::RevisionRequested);

    $this->actingAs($seller)
        ->post(route('contracts.milestones.submit', ['contract' => $contract->id, 'milestone' => $ms1->id]), [
            'submission_note' => 'Added OpenAPI schema examples and verified all test assertions.',
        ])
        ->assertRedirect();

    $this->actingAs($buyer)
        ->post(route('contracts.milestones.approve', ['contract' => $contract->id, 'milestone' => $ms1->id]))
        ->assertRedirect();

    $ms1->refresh();
    expect($ms1->status)->toBe(MilestoneStatus::Approved);

    /** @var EscrowLedgerService $ledger */
    $ledger = app(EscrowLedgerService::class);
    $sellerBalances = $ledger->sellerBalances($seller->id);
    expect($sellerBalances['pending_clearance_cents'])->toBe($ms1->seller_net_cents);

    // Buyer funds Milestone 2 and decides to refund it instead -> Contract still completes cleanly when no active milestones remain
    $this->actingAs($buyer)
        ->post(route('contracts.milestones.fund', ['contract' => $contract->id, 'milestone' => $ms2->id]))
        ->assertRedirect();

    $this->actingAs($buyer)
        ->post(route('contracts.milestones.refund', ['contract' => $contract->id, 'milestone' => $ms2->id]), [
            'reason' => 'Scope deferred to Q2 roadmap release, mutually agreed.',
        ])
        ->assertRedirect();

    $ms2->refresh();
    $contract->refresh();
    expect($ms2->status)->toBe(MilestoneStatus::Refunded);
    expect($contract->status)->toBe(ContractStatus::Active);

    // Buyer adds a replacement milestone, funds/submits/approves -> auto-completes contract cleanly
    $this->actingAs($buyer)
        ->post(route('contracts.milestones.store', $contract->id), [
            'title' => 'Milestone 3: Final Polish',
            'amount_dollars' => 250,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    /** @var ContractMilestone $ms3 */
    $ms3 = ContractMilestone::query()->where('contract_id', $contract->id)->latest('id')->firstOrFail();

    $this->actingAs($buyer)->post(route('contracts.milestones.fund', ['contract' => $contract->id, 'milestone' => $ms3->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    $this->actingAs($seller)->post(route('contracts.milestones.submit', ['contract' => $contract->id, 'milestone' => $ms3->id]), [
        'submission_note' => 'Delivered final polish and documentation updates.',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    $this->actingAs($buyer)->post(route('contracts.milestones.approve', ['contract' => $contract->id, 'milestone' => $ms3->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($ms3->fresh()?->status)->toBe(MilestoneStatus::Approved);
    expect($contract->fresh()?->status)->toBe(ContractStatus::Completed);
    assertGlobalLedgerIsBalanced();
});

it('enforces hourly contract weekly caps and settles weekly timesheets cleanly through escrow ledger', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'category' => $category] = setupJobMarketplaceActors();

    $job = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Ongoing Fractional Principal Architecture Retainer',
        'slug' => ProjectJob::generateSlug('Ongoing Fractional Principal Architecture Retainer'),
        'description' => str_repeat('Weekly architecture reviews, code quality audits, and SQL query tuning. ', 3),
        'contract_type' => JobContractType::Hourly,
        'budget_min_cents' => 8000,
        'budget_max_cents' => 12000,
        'estimated_duration' => JobDuration::ThreePlusMonths,
        'experience_level' => JobExperienceLevel::Expert,
        'visibility' => JobVisibility::Public,
        'connects_cost' => 6,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Available 20 hours per week for architecture mentorship and performance engineering.',
            'bid_dollars' => 100,
        ])
        ->assertRedirect();

    $proposal = Proposal::query()->where('project_job_id', $job->id)->firstOrFail();

    $this->actingAs($buyer)
        ->post(route('proposals.hire', $proposal->id), ['weekly_hour_limit' => 10])
        ->assertRedirect();

    /** @var Contract $contract */
    $contract = Contract::query()->where('proposal_id', $proposal->id)->firstOrFail();
    expect($contract->weekly_hour_limit)->toBe(10);

    // Exceeding weekly 10-hour (600 min) cap fails cleanly
    $this->actingAs($seller)
        ->post(route('contracts.timesheets.store', $contract->id), [
            'week_start' => '2026-11-09',
            'entries' => [
                ['date' => '2026-11-10', 'minutes' => 720, 'memo' => 'Exceeding limit should fail'],
            ],
        ])
        ->assertSessionHasErrors('entries');

    // Valid 5-hour (300 min @ $100/hr = $500 subtotal = 50000 cents) weekly timesheet succeeds
    $this->actingAs($seller)
        ->post(route('contracts.timesheets.store', $contract->id), [
            'week_start' => '2026-11-09',
            'entries' => [
                ['date' => '2026-11-10', 'minutes' => 180, 'memo' => 'SQL query plan optimization'],
                ['date' => '2026-11-11', 'minutes' => 120, 'memo' => 'Queue backpressure hardening'],
            ],
        ])
        ->assertRedirect();

    /** @var ContractTimesheet $timesheet */
    $timesheet = $contract->timesheets()->firstOrFail();
    expect($timesheet->subtotal_cents)->toBe(50000);
    expect($timesheet->status)->toBe(TimesheetStatus::Submitted);

    // Cannot end contract while unapproved timesheet is pending review
    $this->actingAs($buyer)->post(route('contracts.end', $contract->id))->assertRedirect();
    expect($contract->fresh()?->status)->toBe(ContractStatus::Active);

    // Buyer approves & settles weekly timesheet
    $this->actingAs($buyer)
        ->post(route('contracts.timesheets.approve', ['contract' => $contract->id, 'timesheet' => $timesheet->id]), [
            'review_note' => 'Clean work diary and verified improvements.',
        ])
        ->assertRedirect();

    $timesheet->refresh();
    expect($timesheet->status)->toBe(TimesheetStatus::Paid);

    /** @var EscrowLedgerService $ledger */
    $ledger = app(EscrowLedgerService::class);
    $sellerBalances = $ledger->sellerBalances($seller->id);
    expect($sellerBalances['pending_clearance_cents'])->toBe($timesheet->seller_net_cents);

    assertGlobalLedgerIsBalanced();

    // Now contract can be ended cleanly
    $this->actingAs($buyer)->post(route('contracts.end', $contract->id))->assertRedirect();
    expect($contract->fresh()?->status)->toBe(ContractStatus::Ended);
});

it('renders all buyer, seller, and contract workspace inertia pages cleanly', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'category' => $category] = setupJobMarketplaceActors();

    $job = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Render Verification Workspace Project',
        'slug' => ProjectJob::generateSlug('Render Verification Workspace Project'),
        'description' => str_repeat('Full verification across buyer manage, seller proposals, connects, and contract UI. ', 2),
        'contract_type' => JobContractType::Fixed,
        'budget_min_cents' => 30000,
        'budget_max_cents' => 50000,
        'estimated_duration' => JobDuration::OneToFourWeeks,
        'experience_level' => JobExperienceLevel::Intermediate,
        'visibility' => JobVisibility::Public,
        'connects_cost' => 4,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    $this->actingAs($seller)
        ->post(route('proposals.store', $job->id), [
            'cover_letter' => 'Submitting clean proposal to verify all Phase 5 Inertia pages render accurately.',
            'bid_dollars' => 450,
        ])
        ->assertRedirect();

    $proposal = Proposal::query()->where('project_job_id', $job->id)->firstOrFail();

    $this->actingAs($seller)->get(route('seller.proposals.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('seller/proposals')->has('proposals', 1));

    $this->actingAs($seller)->get(route('seller.connects.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('seller/connects')->where('connectsBalance', 56));

    $this->actingAs($buyer)->get(route('jobs.mine'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('jobs/mine')->has('jobs', 1));

    $this->actingAs($buyer)->get(route('jobs.mine.show', $job->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('jobs/manage')->has('proposals', 1));

    $this->actingAs($buyer)->post(route('proposals.hire', $proposal->id))->assertRedirect();
    $contract = Contract::query()->where('proposal_id', $proposal->id)->firstOrFail();

    $this->actingAs($buyer)->get(route('contracts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('contracts/index')->has('contracts', 1));

    $this->actingAs($seller)->get(route('contracts.show', $contract->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('contracts/show')->where('contract.id', $contract->id));
});
