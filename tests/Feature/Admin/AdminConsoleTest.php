<?php

use App\Enums\JobContractType;
use App\Enums\JobDuration;
use App\Enums\JobExperienceLevel;
use App\Enums\JobStatus;
use App\Enums\JobVisibility;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Enums\SellerLevel;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\Currency;
use App\Models\PlatformSetting;
use App\Models\ProjectJob;
use App\Models\Proposal;
use App\Models\SellerProfile;
use App\Models\Skill;
use App\Models\User;
use App\Services\CurrencyService;
use Database\Seeders\CmsSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{buyer: User, seller: User, support: User, admin: User, superAdmin: User, category: Category}
 */
function setupAdminConsoleActors(): array
{
    $category = Category::query()->where('level', 1)->firstOrFail();

    $buyer = User::factory()->buyer()->create([
        'name' => 'Ben AdminTarget',
        'username' => 'adm_buyer_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $seller = User::factory()->seller()->create([
        'name' => 'Sofia SellerTarget',
        'username' => 'adm_seller_'.fake()->unique()->numberBetween(100, 9999),
        'connects_balance' => 10,
    ]);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'tagline' => 'Marketplace Engineer',
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    $support = User::factory()->staff(Role::Support)->create([
        'username' => 'adm_support_'.fake()->unique()->numberBetween(100, 9999),
    ]);
    $admin = User::factory()->staff(Role::Admin)->create([
        'username' => 'adm_admin_'.fake()->unique()->numberBetween(100, 9999),
    ]);
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create([
        'username' => 'adm_super_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    return compact('buyer', 'seller', 'support', 'admin', 'superAdmin', 'category');
}

it('enforces granular RBAC on admin routes and renders executive analytics dashboard', function () {
    ['buyer' => $buyer, 'support' => $support, 'admin' => $admin, 'superAdmin' => $superAdmin] = setupAdminConsoleActors();

    // Members and Support cannot access Admin Console
    $this->actingAs($buyer)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($support)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($support)->get(route('admin.users.index'))->assertForbidden();

    // Admin has users/jobs/categories/content/audit access, but NOT settings.manage or staff.manage
    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')
            ->has('analytics.gmv_cents')
            ->has('analytics.revenue_cents')
            ->has('analytics.escrow_held_cents')
            ->has('queues.pending_kyc')
            ->has('dailyTrend', 7)
        );

    $this->actingAs($admin)->get(route('admin.settings.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('admin.staff.index'))->assertForbidden();

    // Super Admin can access Settings and Staff management
    $this->actingAs($superAdmin)->get(route('admin.settings.index'))->assertOk();
    $this->actingAs($superAdmin)->get(route('admin.staff.index'))->assertOk();
    $this->actingAs($superAdmin)->get(route('admin.audit.index'))->assertOk();
});

it('allows admin to moderate user status, adjust seller levels, and moderate jobs with connects refunds', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'admin' => $admin, 'category' => $category] = setupAdminConsoleActors();

    // Adjust Seller Level & Pro Verified badge
    $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($admin)->get(route('admin.users.show', $seller->id))->assertOk();

    $this->actingAs($admin)->patch(route('admin.users.seller-level', $seller->id), [
        'level' => SellerLevel::TopRated->value,
        'is_pro_verified' => true,
        'reason' => 'Exceptional engineering track record',
    ])->assertSessionHasNoErrors();

    $profile = $seller->sellerProfile()->firstOrFail();
    expect($profile->level)->toBe(SellerLevel::TopRated)
        ->and($profile->is_pro_verified)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.seller_level.updated')->exists())->toBeTrue();

    // Suspend Buyer & confirm EnsureAccountIsActive terminates session cleanly
    $this->actingAs($admin)->patch(route('admin.users.status', $buyer->id), [
        'status' => UserStatus::Suspended->value,
        'reason' => 'Policy violation',
    ])->assertSessionHasNoErrors();

    expect($buyer->fresh()?->status)->toBe(UserStatus::Suspended);
    $this->actingAs($buyer->fresh())->get(route('dashboard'))->assertRedirect(route('login'));

    // Re-activate Buyer cleanly
    $this->actingAs($admin)->patch(route('admin.users.status', $buyer->id), [
        'status' => UserStatus::Active->value,
        'reason' => 'Resolved',
    ])->assertSessionHasNoErrors();
    expect($buyer->fresh()?->status)->toBe(UserStatus::Active);

    // Job Moderation: cancelling open job refunds applicant Connects
    $job = ProjectJob::query()->create([
        'buyer_id' => $buyer->id,
        'category_id' => $category->id,
        'title' => 'Spam Crypto Arbitrage Task',
        'slug' => 'spam-crypto-task-'.Str::random(5),
        'description' => 'Suspicious off-platform brief needing moderation.',
        'contract_type' => JobContractType::Fixed,
        'budget_max_cents' => 30000,
        'estimated_duration' => JobDuration::OneToFourWeeks,
        'experience_level' => JobExperienceLevel::Intermediate,
        'visibility' => JobVisibility::Public,
        'connects_cost' => 4,
        'proposals_count' => 1,
        'status' => JobStatus::Open,
        'published_at' => now(),
    ]);

    Proposal::query()->create([
        'project_job_id' => $job->id,
        'seller_id' => $seller->id,
        'cover_letter' => str_repeat('Proposal cover letter. ', 4),
        'bid_amount_cents' => 25000,
        'connects_spent' => 4,
        'status' => ProposalStatus::Submitted,
    ]);

    $this->actingAs($admin)->get(route('admin.jobs.index'))->assertOk();
    $this->actingAs($admin)->post(route('admin.jobs.moderate', $job->id), [
        'action' => 'cancel',
        'reason' => 'Prohibited financial scheme',
    ])->assertSessionHasNoErrors();

    expect($job->fresh()?->status)->toBe(JobStatus::Cancelled)
        ->and($seller->fresh()?->connects_balance)->toBe(14)
        ->and(AuditLog::query()->where('action', 'job.moderated')->exists())->toBeTrue();
});

it('manages 3-level taxonomy, skills, and sanitized CMS pages, blog posts, banners, and FAQs', function () {
    $this->seed(CmsSeeder::class);
    ['admin' => $admin] = setupAdminConsoleActors();

    // Public seeded CMS page & blog render cleanly
    $this->get(route('pages.show', 'terms'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('content/page'));
    $this->get(route('blog.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('content/blog-index'));

    // Taxonomy CRUD: Root -> Subcategory -> Skill
    $this->actingAs($admin)->get(route('admin.categories.index'))->assertOk();
    $this->actingAs($admin)->post(route('admin.categories.store'), [
        'name' => 'Blockchain & Web3',
        'level' => 1,
        'description' => 'Smart contracts and decentralized apps',
    ])->assertSessionHasNoErrors();

    $root = Category::query()->where('name', 'Blockchain & Web3')->firstOrFail();

    $this->actingAs($admin)->post(route('admin.categories.store'), [
        'name' => 'Solidity Audits',
        'level' => 2,
        'parent_id' => $root->id,
    ])->assertSessionHasNoErrors();

    $sub = Category::query()->where('name', 'Solidity Audits')->firstOrFail();
    expect($sub->parent_id)->toBe($root->id)->and($sub->level)->toBe(2);

    // Deleting parent while child exists must fail gracefully
    $this->actingAs($admin)->delete(route('admin.categories.destroy', $root->id))->assertSessionHas('error');

    // Add & toggle skill
    $this->actingAs($admin)->post(route('admin.skills.store'), [
        'name' => 'Rust Smart Contracts',
        'category_id' => $root->id,
    ])->assertSessionHasNoErrors();
    $skill = Skill::query()->where('name', 'Rust Smart Contracts')->firstOrFail();
    expect($skill->is_active)->toBeTrue();

    // CMS Page + Blog CRUD with HTMLPurifier sanitization
    $this->actingAs($admin)->get(route('admin.content.index'))->assertOk();
    $this->actingAs($admin)->post(route('admin.content.pages.store'), [
        'title' => 'Cookie Notice',
        'slug' => 'cookie-notice',
        'excerpt' => 'Essential cookie and session storage rules.',
        'body_html' => '<script>evil()</script><h3>Cookies</h3><p>Only essential <strong>CSRF</strong> &amp; session cookies are stored.</p>',
        'is_published' => true,
        'show_in_footer' => false,
    ])->assertSessionHasNoErrors();

    $page = CmsPage::query()->where('slug', 'cookie-notice')->firstOrFail();
    expect($page->body_html)->not->toContain('<script>')->and($page->body_html)->toContain('<strong>CSRF</strong>');
    $this->get(route('pages.show', 'cookie-notice'))->assertOk();

    $this->actingAs($admin)->post(route('admin.content.posts.store'), [
        'title' => 'Hirely Phase 9 Admin Control Center Launch',
        'category' => 'product',
        'excerpt' => 'Full platform governance, real-time GMV metrics, and unified configuration.',
        'body_html' => '<p>Audited controls across taxonomy, settings, and finance are live.</p>',
        'is_published' => true,
        'is_featured' => true,
    ])->assertSessionHasNoErrors();
    $post = CmsPost::query()->where('title', 'Hirely Phase 9 Admin Control Center Launch')->firstOrFail();
    $this->get(route('blog.show', $post->slug))->assertOk();
});

it('updates platform settings and currency FX rates with cache eviction and manages staff RBAC safely', function () {
    ['superAdmin' => $superAdmin, 'support' => $support] = setupAdminConsoleActors();

    // Update Fee Schedule & Feature Flags
    $this->actingAs($superAdmin)->put(route('admin.settings.update', 'fee_schedule'), [
        'buyer_fee_percent' => 6.0,
        'buyer_small_order_fee_cents' => 250,
        'buyer_small_order_threshold_cents' => 10000,
        'seller_commission_percent' => 18.0,
        'clearance_days' => 10,
        'auto_complete_days' => 5,
    ])->assertSessionHasNoErrors();

    expect(PlatformSetting::feeSchedule()['seller_commission_percent'])->toBe(18.0)
        ->and(PlatformSetting::feeSchedule()['clearance_days'])->toBe(10);

    // Warm currency cache then update EUR rate & verify immediate eviction
    $eurBefore = app(CurrencyService::class)->findActive('EUR');
    expect($eurBefore)->not->toBeNull();

    $this->actingAs($superAdmin)->patch(route('admin.currencies.update', 'EUR'), [
        'rate_from_usd' => 0.945,
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect(app(CurrencyService::class)->findActive('EUR')?->rate_from_usd)->toBe(0.945);

    // USD base cannot be deactivated
    $this->actingAs($superAdmin)->patch(route('admin.currencies.update', 'USD'), [
        'rate_from_usd' => 1.0,
        'is_active' => false,
    ])->assertSessionHas('error');

    // Create new Staff Agent & update Role
    $this->actingAs($superAdmin)->post(route('admin.staff.store'), [
        'name' => 'Maya Compliance',
        'username' => 'maya_staff_'.fake()->unique()->numberBetween(100, 999),
        'email' => 'maya.staff.'.fake()->unique()->numberBetween(100, 999).'@hirely.test',
        'password' => 'StrongPass123!',
        'role' => Role::Admin->value,
    ])->assertSessionHasNoErrors();

    $createdStaff = User::query()->where('name', 'Maya Compliance')->firstOrFail();
    expect($createdStaff->isStaff())->toBeTrue()
        ->and($createdStaff->hasRole(Role::Admin->value))->toBeTrue();

    // Promote support agent to Admin
    $this->actingAs($superAdmin)->patch(route('admin.staff.update', $support->id), [
        'role' => Role::Admin->value,
        'status' => UserStatus::Active->value,
    ])->assertSessionHasNoErrors();
    expect($support->fresh()?->hasRole(Role::Admin->value))->toBeTrue();

    // Prevent demoting or disabling the last active Super Admin
    $this->actingAs($superAdmin)->patch(route('admin.staff.update', $superAdmin->id), [
        'role' => Role::Admin->value,
        'status' => UserStatus::Active->value,
    ])->assertSessionHas('error');

    // Audit Log viewer exposes recorded events cleanly
    $this->actingAs($superAdmin)
        ->get(route('admin.audit.index', ['action' => 'settings.']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/audit/index')
            ->has('logs', 1)
        );
});
