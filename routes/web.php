<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Admin\AiAgentController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BidcoinEconomyController;
use App\Http\Controllers\Admin\CommunicationsController;
use App\Http\Controllers\Admin\ContentManagementController;
use App\Http\Controllers\Admin\ContestModerationController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DeploymentController;
use App\Http\Controllers\Admin\FlaggedMessageController;
use App\Http\Controllers\Admin\GigModerationController;
use App\Http\Controllers\Admin\JobModerationController;
use App\Http\Controllers\Admin\KycModerationController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffManagementController;
use App\Http\Controllers\Admin\StripeGatewayController;
use App\Http\Controllers\Admin\TaxonomyController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\WithdrawalController as AdminWithdrawalController;
use App\Http\Controllers\Marketplace\AccountModeController;
use App\Http\Controllers\Marketplace\BidcoinController;
use App\Http\Controllers\Marketplace\BillingController;
use App\Http\Controllers\Marketplace\BuyerContestController;
use App\Http\Controllers\Marketplace\BuyerJobController;
use App\Http\Controllers\Marketplace\CheckoutController;
use App\Http\Controllers\Marketplace\ConnectsController;
use App\Http\Controllers\Marketplace\ContestBidController;
use App\Http\Controllers\Marketplace\ContractController;
use App\Http\Controllers\Marketplace\CustomOfferController;
use App\Http\Controllers\Marketplace\DashboardController;
use App\Http\Controllers\Marketplace\DisputeController;
use App\Http\Controllers\Marketplace\InboxController;
use App\Http\Controllers\Marketplace\OrderController;
use App\Http\Controllers\Marketplace\OrderPaymentController;
use App\Http\Controllers\Marketplace\OrderWorkflowController;
use App\Http\Controllers\Marketplace\ProposalController;
use App\Http\Controllers\Marketplace\ReviewController;
use App\Http\Controllers\Marketplace\SavedGigController;
use App\Http\Controllers\Marketplace\StripeCheckoutReturnController;
use App\Http\Controllers\Marketplace\SupportChatController;
use App\Http\Controllers\Marketplace\TicketController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Public\CategoryController;
use App\Http\Controllers\Public\ContentController;
use App\Http\Controllers\Public\ContestController as PublicContestController;
use App\Http\Controllers\Public\CurrencyController;
use App\Http\Controllers\Public\GigCatalogController;
use App\Http\Controllers\Public\GigDetailController;
use App\Http\Controllers\Public\HealthController;
use App\Http\Controllers\Public\HelpCenterController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\JobController;
use App\Http\Controllers\Public\LocaleController;
use App\Http\Controllers\Public\SellerProfileController;
use App\Http\Controllers\Public\SitemapController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\Seller\AiGigArchitectController;
use App\Http\Controllers\Seller\AnalyticsController;
use App\Http\Controllers\Seller\EarningsController;
use App\Http\Controllers\Seller\GigController;
use App\Http\Controllers\Seller\GigMediaController;
use App\Http\Controllers\Seller\GigWizardController;
use App\Http\Controllers\Seller\OnboardingController;
use App\Http\Controllers\Seller\VerificationController;
use App\Http\Controllers\Support\DashboardController as SupportDashboardController;
use App\Http\Controllers\Support\DisputeModerationController;
use App\Http\Controllers\Support\ImpersonationController;
use App\Http\Controllers\Support\InspectionController;
use App\Http\Controllers\Support\KbDeskController;
use App\Http\Controllers\Support\LiveChatDeskController;
use App\Http\Controllers\Support\TicketDeskController;
use App\Http\Controllers\Support\UserLookupController;
use App\Http\Controllers\Webhooks\StripeWebhookController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Public marketplace
|--------------------------------------------------------------------------
*/
Route::get('/', HomeController::class)->name('home');
Route::get('/gigs', [GigCatalogController::class, 'index'])
    ->middleware('throttle:marketplace-browse')
    ->name('gigs.index');
Route::get('/jobs', [JobController::class, 'index'])
    ->middleware('throttle:marketplace-browse')
    ->name('jobs.index');
Route::get('/contests', [PublicContestController::class, 'index'])
    ->middleware('throttle:marketplace-browse')
    ->name('contests.index');
Route::get('/categories', [CategoryController::class, 'index'])
    ->middleware('throttle:marketplace-browse')
    ->name('categories.index');
Route::get('/categories/{category:slug}/{subcategory:slug?}', [CategoryController::class, 'show'])
    ->middleware('throttle:marketplace-browse')
    ->name('categories.show');
Route::get('/help', [HelpCenterController::class, 'index'])->name('help.index');
Route::get('/help/articles/{article:slug}', [HelpCenterController::class, 'show'])->name('help.articles.show');
Route::post('/help/articles/{article}/feedback', [HelpCenterController::class, 'feedback'])
    ->middleware('throttle:public-feedback')
    ->name('help.articles.feedback');
Route::get('/pages/{cmsPage:slug}', [ContentController::class, 'showPage'])->name('pages.show');
Route::get('/blog', [ContentController::class, 'blogIndex'])->name('blog.index');
Route::get('/blog/{cmsPost:slug}', [ContentController::class, 'showPost'])->name('blog.show');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/google{token}.html', [SitemapController::class, 'googleVerificationFile'])
    ->where('token', '[a-zA-Z0-9_-]+')
    ->name('seo.google-verification-file');
Route::get('/health', HealthController::class)->name('health');
Route::post('/currency', [CurrencyController::class, 'update'])->middleware('throttle:public-feedback')->name('currency.update');
Route::post('/locale', [LocaleController::class, 'update'])->middleware('throttle:public-feedback')->name('locale.update');

Route::get('/@{username}', [SellerProfileController::class, 'show'])
    ->where('username', '[a-z0-9_]+')
    ->name('sellers.show');
Route::get('/@{username}/{slug}', [GigDetailController::class, 'show'])
    ->where(['username' => '[a-z0-9_]+', 'slug' => '[a-z0-9-]+'])
    ->name('gigs.show');

Route::post('/webhooks/stripe', StripeWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.stripe');

Route::middleware('auth')->group(function () {
    Route::post('impersonate/stop', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
});

/*
|--------------------------------------------------------------------------
| Authenticated notifications (all verified users)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('notifications/summary', [NotificationController::class, 'summary'])->name('notifications.summary');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifications/{notificationId}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::post('push-subscriptions/test', [PushSubscriptionController::class, 'sendSelfTest'])->name('push-subscriptions.test');
    Route::delete('push-subscriptions/{subscription}', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');

    Route::get('invoices/{invoice}', [BillingController::class, 'showInvoice'])->name('invoices.show');
    Route::get('invoices/{invoice}/download', [BillingController::class, 'downloadInvoicePdf'])->name('invoices.download');

    Route::get('disputes/{dispute}', [DisputeController::class, 'show'])->name('disputes.show');
    Route::post('disputes/{dispute}/evidence', [DisputeController::class, 'postEvidence'])->name('disputes.evidence.store');
    Route::get('disputes/{dispute}/evidence/{evidence}/files/{index}', [DisputeController::class, 'downloadEvidenceFile'])->name('disputes.evidence.download');
});

/*
|--------------------------------------------------------------------------
| Marketplace members (buyer / seller dashboards)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'member'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::put('account/mode', [AccountModeController::class, 'update'])->name('account.mode.update');

    Route::get('inbox', [InboxController::class, 'index'])->name('inbox.index');
    Route::post('inbox/start', [InboxController::class, 'start'])->name('inbox.start');
    Route::get('inbox/{conversation}', [InboxController::class, 'index'])->name('inbox.show');
    Route::get('inbox/{conversation}/poll', [InboxController::class, 'poll'])->name('inbox.poll');
    Route::post('inbox/{conversation}/messages', [InboxController::class, 'sendMessage'])->name('inbox.messages.store');
    Route::post('inbox/{conversation}/read', [InboxController::class, 'markRead'])->name('inbox.read');
    Route::get('inbox/{conversation}/messages/{message}/attachments/{index}/preview', [InboxController::class, 'previewAttachment'])->name('inbox.attachments.preview');
    Route::get('inbox/{conversation}/messages/{message}/attachments/{index}', [InboxController::class, 'downloadAttachment'])->name('inbox.attachments.download');
    Route::post('inbox/{conversation}/offers', [CustomOfferController::class, 'store'])->name('offers.store');

    Route::post('custom-offers/{offer}/accept', [CustomOfferController::class, 'accept'])->name('offers.accept');
    Route::post('custom-offers/{offer}/decline', [CustomOfferController::class, 'decline'])->name('offers.decline');
    Route::post('custom-offers/{offer}/withdraw', [CustomOfferController::class, 'withdraw'])->name('offers.withdraw');

    Route::get('saved', [SavedGigController::class, 'index'])->name('saved.index');
    Route::post('gigs/{gig}/save', [SavedGigController::class, 'toggle'])->name('gigs.save');

    Route::get('gigs/@{username}/{slug}/checkout', [CheckoutController::class, 'show'])
        ->where(['username' => '[a-z0-9_]+', 'slug' => '[a-z0-9-]+'])
        ->name('checkout.show');

    Route::get('orders', [OrderController::class, 'buyerIndex'])->name('orders.index');
    Route::post('orders', [CheckoutController::class, 'store'])->name('orders.store');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('orders/{order}/pay', [OrderPaymentController::class, 'show'])->name('orders.pay');
    Route::post('orders/{order}/pay/sandbox', [OrderPaymentController::class, 'confirmSandbox'])->name('orders.pay.sandbox');
    Route::get('orders/{order}/pay/return', [OrderPaymentController::class, 'returnFromGateway'])->name('orders.pay.return');
    Route::post('orders/{order}/cancel-unpaid', [OrderController::class, 'cancelUnpaid'])->name('orders.cancel-unpaid');

    Route::get('payments/stripe/return', [StripeCheckoutReturnController::class, 'handleReturn'])->name('payments.stripe.return');
    Route::get('payments/stripe/cancel', [StripeCheckoutReturnController::class, 'handleCancel'])->name('payments.stripe.cancel');

    Route::post('orders/{order}/requirements', [OrderWorkflowController::class, 'submitRequirements'])->name('orders.requirements.store');
    Route::post('orders/{order}/deliver', [OrderWorkflowController::class, 'deliver'])->name('orders.deliver');
    Route::post('orders/{order}/accept', [OrderWorkflowController::class, 'accept'])->name('orders.accept');
    Route::post('orders/{order}/revisions', [OrderWorkflowController::class, 'requestRevision'])->name('orders.revisions.store');
    Route::post('orders/{order}/extensions', [OrderWorkflowController::class, 'requestExtension'])->name('orders.extensions.store');
    Route::post('orders/{order}/extensions/{extensionRequest}/respond', [OrderWorkflowController::class, 'respondExtension'])->name('orders.extensions.respond');
    Route::post('orders/{order}/cancellations', [OrderWorkflowController::class, 'requestCancellation'])->name('orders.cancellations.store');
    Route::post('orders/{order}/cancellations/{cancellationRequest}/respond', [OrderWorkflowController::class, 'respondCancellation'])->name('orders.cancellations.respond');
    Route::get('orders/{order}/requirements/{answer}/download', [OrderController::class, 'downloadRequirementFile'])->name('orders.requirements.download');
    Route::get('orders/{order}/deliveries/{delivery}/files/{index}', [OrderController::class, 'downloadDeliveryFile'])->name('orders.deliveries.download');

    Route::get('jobs/mine', [BuyerJobController::class, 'mine'])->name('jobs.mine');
    Route::get('jobs/create', [BuyerJobController::class, 'create'])->name('jobs.create');
    Route::post('jobs', [BuyerJobController::class, 'store'])->name('jobs.store');
    Route::get('jobs/mine/{projectJob}', [BuyerJobController::class, 'manage'])->name('jobs.mine.show');
    Route::post('jobs/mine/{projectJob}/invite', [BuyerJobController::class, 'invite'])->name('jobs.invite');
    Route::post('jobs/mine/{projectJob}/close', [BuyerJobController::class, 'close'])->name('jobs.close');

    Route::post('jobs/{projectJob}/proposals', [ProposalController::class, 'store'])
        ->middleware('role:'.Role::Seller->value)
        ->name('proposals.store');
    Route::post('proposals/{proposal}/withdraw', [ProposalController::class, 'withdraw'])->name('proposals.withdraw');
    Route::post('proposals/{proposal}/status', [ProposalController::class, 'updateStatus'])->name('proposals.status');
    Route::post('proposals/{proposal}/hire', [ProposalController::class, 'hire'])->name('proposals.hire');
    Route::get('proposals/{proposal}/attachments/{index}', [BuyerJobController::class, 'downloadProposalAttachment'])->name('proposals.attachments.download');

    Route::get('contests/mine', [BuyerContestController::class, 'mine'])->name('contests.mine');
    Route::get('contests/create', [BuyerContestController::class, 'create'])->name('contests.create');
    Route::post('contests', [BuyerContestController::class, 'store'])
        ->middleware('throttle:marketplace-write')
        ->name('contests.store');
    Route::get('contests/mine/{contest}', [BuyerContestController::class, 'manage'])->name('contests.mine.show');
    Route::post('contests/mine/{contest}/bids/{bid}/review', [BuyerContestController::class, 'reviewBid'])->name('contests.bids.review');
    Route::post('contests/mine/{contest}/bids/{bid}/award', [BuyerContestController::class, 'award'])->name('contests.bids.award');
    Route::post('contests/mine/{contest}/cancel', [BuyerContestController::class, 'cancel'])->name('contests.cancel');

    Route::post('contests/{contest}/bids', [ContestBidController::class, 'store'])
        ->middleware(['role:'.Role::Seller->value, 'throttle:marketplace-write'])
        ->name('contests.bids.store');
    Route::post('contests/{contest}/bids/{bid}/boost', [ContestBidController::class, 'boost'])
        ->middleware(['role:'.Role::Seller->value, 'throttle:marketplace-write'])
        ->name('contests.bids.boost');
    Route::post('contests/{contest}/bids/{bid}/withdraw', [ContestBidController::class, 'withdraw'])
        ->middleware('role:'.Role::Seller->value)
        ->name('contests.bids.withdraw');

    Route::get('contracts', [ContractController::class, 'index'])->name('contracts.index');
    Route::get('contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    Route::post('contracts/{contract}/end', [ContractController::class, 'endContract'])->name('contracts.end');
    Route::post('contracts/{contract}/milestones', [ContractController::class, 'addMilestone'])->name('contracts.milestones.store');
    Route::post('contracts/{contract}/milestones/{milestone}/fund', [ContractController::class, 'fundMilestone'])->name('contracts.milestones.fund');
    Route::post('contracts/{contract}/milestones/{milestone}/submit', [ContractController::class, 'submitMilestone'])->name('contracts.milestones.submit');
    Route::post('contracts/{contract}/milestones/{milestone}/request-revision', [ContractController::class, 'requestMilestoneRevision'])->name('contracts.milestones.request-revision');
    Route::post('contracts/{contract}/milestones/{milestone}/approve', [ContractController::class, 'approveMilestone'])->name('contracts.milestones.approve');
    Route::post('contracts/{contract}/milestones/{milestone}/refund', [ContractController::class, 'refundMilestone'])->name('contracts.milestones.refund');
    Route::get('contracts/{contract}/milestones/{milestone}/files/{index}', [ContractController::class, 'downloadMilestoneFile'])->name('contracts.milestones.download');
    Route::post('contracts/{contract}/timesheets', [ContractController::class, 'submitTimesheet'])->name('contracts.timesheets.store');
    Route::post('contracts/{contract}/timesheets/{timesheet}/approve', [ContractController::class, 'approveTimesheet'])->name('contracts.timesheets.approve');

    Route::get('become-a-seller', fn () => Inertia::render('seller/activate'))->name('seller.activate.show');
    Route::post('become-a-seller', [AccountModeController::class, 'activateSeller'])->name('seller.activate');

    /*
    |----------------------------------------------------------------------
    | Seller Onboarding, Verifications & 6-Step Gig Wizard
    |----------------------------------------------------------------------
    */
    Route::middleware('role:'.Role::Seller->value)
        ->prefix('seller')
        ->name('seller.')
        ->group(function () {
            Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
            Route::post('onboarding/profile', [OnboardingController::class, 'saveProfile'])->name('onboarding.profile');
            Route::post('onboarding/skills', [OnboardingController::class, 'saveSkills'])->name('onboarding.skills');
            Route::post('onboarding/payout', [OnboardingController::class, 'savePayout'])->name('onboarding.payout');

            Route::post('verifications/phone/send', [VerificationController::class, 'sendPhoneOtp'])
                ->middleware('throttle:6,1')
                ->name('verifications.phone.send');
            Route::post('verifications/phone/verify', [VerificationController::class, 'verifyPhoneOtp'])
                ->middleware('throttle:10,1')
                ->name('verifications.phone.verify');
            Route::post('verifications/kyc', [VerificationController::class, 'submitKyc'])->name('verifications.kyc');
            Route::post('verifications/tax', [VerificationController::class, 'saveTax'])->name('verifications.tax');

            Route::get('gigs', [GigController::class, 'index'])->name('gigs.index');
            Route::get('gigs/ai-studio', [AiGigArchitectController::class, 'index'])->name('ai-gigs.index');
            Route::get('ai-gigs/market-intel', [AiGigArchitectController::class, 'marketIntel'])->name('ai-gigs.market-intel');
            Route::get('ai-gigs/compare', [AiGigArchitectController::class, 'compare'])->name('ai-gigs.compare');
            Route::post('ai-gigs/generate', [AiGigArchitectController::class, 'generate'])
                ->middleware('throttle:marketplace-write')
                ->name('ai-gigs.generate');
            Route::put('ai-gigs/{generation}', [AiGigArchitectController::class, 'updateBlueprint'])->name('ai-gigs.update');
            Route::post('ai-gigs/{generation}/refine', [AiGigArchitectController::class, 'refine'])
                ->middleware('throttle:marketplace-write')
                ->name('ai-gigs.refine');
            Route::post('ai-gigs/{generation}/cover', [AiGigArchitectController::class, 'regenerateCover'])
                ->middleware('throttle:marketplace-write')
                ->name('ai-gigs.cover');
            Route::post('ai-gigs/{generation}/voice-thumbnail', [AiGigArchitectController::class, 'voiceThumbnail'])
                ->middleware('throttle:marketplace-write')
                ->name('ai-gigs.voice-thumbnail');
            Route::post('ai-gigs/{generation}/cover/select', [AiGigArchitectController::class, 'selectCover'])
                ->name('ai-gigs.cover.select');
            Route::post('ai-gigs/{generation}/convert', [AiGigArchitectController::class, 'convertToDraft'])
                ->middleware('throttle:marketplace-write')
                ->name('ai-gigs.convert');
            Route::delete('ai-gigs/{generation}', [AiGigArchitectController::class, 'destroy'])->name('ai-gigs.destroy');

            Route::get('gigs/create', [GigWizardController::class, 'create'])->name('gigs.create');
            Route::post('gigs/step-1', [GigWizardController::class, 'storeStep1'])->name('gigs.store.step1');

            Route::get('gigs/{gig}/edit', [GigWizardController::class, 'edit'])->name('gigs.edit');
            Route::put('gigs/{gig}/step-1', [GigWizardController::class, 'updateStep1'])->name('gigs.update.step1');
            Route::put('gigs/{gig}/step-2', [GigWizardController::class, 'updateStep2'])->name('gigs.update.step2');
            Route::put('gigs/{gig}/step-3', [GigWizardController::class, 'updateStep3'])->name('gigs.update.step3');
            Route::put('gigs/{gig}/step-4', [GigWizardController::class, 'updateStep4'])->name('gigs.update.step4');
            Route::put('gigs/{gig}/step-5', [GigWizardController::class, 'updateStep5'])->name('gigs.update.step5');
            Route::post('gigs/{gig}/publish', [GigWizardController::class, 'publish'])->name('gigs.publish');

            Route::post('gigs/{gig}/media', [GigMediaController::class, 'store'])->name('gigs.media.store');
            Route::delete('gigs/{gig}/media/{media}', [GigMediaController::class, 'destroy'])->name('gigs.media.destroy');

            Route::get('gigs/{gig}/stats', [GigController::class, 'stats'])->name('gigs.stats');
            Route::get('gigs/{gig}/preview', [GigController::class, 'preview'])->name('gigs.preview');
            Route::patch('gigs/{gig}/toggle-pause', [GigController::class, 'togglePause'])->name('gigs.toggle-pause');
            Route::delete('gigs/{gig}', [GigController::class, 'destroy'])->name('gigs.destroy');

            Route::get('orders', [OrderController::class, 'sellerIndex'])->name('orders.index');
            Route::get('proposals', [ProposalController::class, 'sellerIndex'])->name('proposals.index');
            Route::get('connects', [ConnectsController::class, 'index'])->name('connects.index');
            Route::post('connects/purchase', [ConnectsController::class, 'purchase'])->name('connects.purchase');

            Route::get('contests', [ContestBidController::class, 'sellerIndex'])->name('contests.index');
            Route::get('bidcoins', [BidcoinController::class, 'index'])->name('bidcoins.index');
            Route::post('bidcoins/purchase', [BidcoinController::class, 'purchase'])
                ->middleware('throttle:marketplace-write')
                ->name('bidcoins.purchase');

            Route::get('earnings', [EarningsController::class, 'index'])->name('earnings.index');
            Route::post('withdrawals', [EarningsController::class, 'requestWithdrawal'])->name('withdrawals.store');
            Route::post('withdrawals/{withdrawal}/cancel', [EarningsController::class, 'cancelWithdrawal'])->name('withdrawals.cancel');
            Route::post('payout-methods', [EarningsController::class, 'storePayoutMethod'])->name('payout-methods.store');
            Route::post('payout-methods/stripe/connect', [EarningsController::class, 'connectStripeExpress'])->name('payout-methods.stripe.connect');
            Route::get('payout-methods/stripe/refresh', [EarningsController::class, 'connectStripeExpress'])->name('payout-methods.stripe.refresh');
            Route::get('payout-methods/stripe/return', [EarningsController::class, 'stripeConnectReturn'])->name('payout-methods.stripe.return');
            Route::post('payout-methods/{payoutMethod}/default', [EarningsController::class, 'setDefaultPayoutMethod'])->name('payout-methods.default');
            Route::delete('payout-methods/{payoutMethod}', [EarningsController::class, 'destroyPayoutMethod'])->name('payout-methods.destroy');

            Route::get('reviews', [ReviewController::class, 'sellerIndex'])->name('reviews.index');
            Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
            Route::post('analytics/refresh', [AnalyticsController::class, 'refresh'])->name('analytics.refresh');
        });

    Route::post('orders/{order}/reviews', [ReviewController::class, 'storeForOrder'])->name('orders.reviews.store');
    Route::post('contracts/{contract}/reviews', [ReviewController::class, 'storeForContract'])->name('contracts.reviews.store');
    Route::post('reviews/{review}/reply', [ReviewController::class, 'reply'])->name('reviews.reply');

    Route::get('disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::post('orders/{order}/disputes', [DisputeController::class, 'openForOrder'])->name('orders.disputes.store');
    Route::post('contracts/{contract}/milestones/{milestone}/disputes', [DisputeController::class, 'openForMilestone'])->name('contracts.milestones.disputes.store');
    Route::post('disputes/{dispute}/withdraw', [DisputeController::class, 'withdraw'])->name('disputes.withdraw');

    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('tickets/{ticket}/replies', [TicketController::class, 'reply'])->name('tickets.replies.store');
    Route::get('tickets/{ticket}/replies/{reply}/attachments/{index}', [TicketController::class, 'downloadAttachment'])->name('tickets.attachments.download');

    Route::get('support-chat/widget', [SupportChatController::class, 'widget'])->name('member.chat.widget');
    Route::post('support-chat/start', [SupportChatController::class, 'start'])->name('member.chat.start');
    Route::get('support-chat/{chat}/poll', [SupportChatController::class, 'poll'])->name('member.chat.poll');
    Route::post('support-chat/{chat}/messages', [SupportChatController::class, 'sendMessage'])->name('member.chat.messages.store');
    Route::post('support-chat/{chat}/close', [SupportChatController::class, 'close'])->name('member.chat.close');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::put('billing/profile', [BillingController::class, 'updateProfile'])->name('billing.profile.update');
});

/*
|--------------------------------------------------------------------------
| Support panel
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'permission:'.Permission::AccessSupport->value])
    ->prefix('support')
    ->name('support.')
    ->group(function () {
        Route::get('/', SupportDashboardController::class)->name('dashboard');
        Route::get('disputes', [DisputeModerationController::class, 'index'])->name('disputes.index');
        Route::post('disputes/{dispute}/claim', [DisputeModerationController::class, 'claim'])->name('disputes.claim');
        Route::post('disputes/{dispute}/escalate', [DisputeModerationController::class, 'escalate'])->name('disputes.escalate');
        Route::post('disputes/{dispute}/resolve', [DisputeModerationController::class, 'resolve'])->name('disputes.resolve');

        Route::middleware('permission:'.Permission::TicketsManage->value)->group(function () {
            Route::get('tickets', [TicketDeskController::class, 'index'])->name('tickets.index');
            Route::get('tickets/{ticket}', [TicketDeskController::class, 'show'])->name('tickets.show');
            Route::post('tickets/{ticket}/assign', [TicketDeskController::class, 'assign'])->name('tickets.assign');
            Route::patch('tickets/{ticket}', [TicketDeskController::class, 'update'])->name('tickets.update');
            Route::post('tickets/{ticket}/replies', [TicketDeskController::class, 'reply'])->name('tickets.replies.store');
            Route::get('tickets/{ticket}/replies/{reply}/attachments/{index}', [TicketDeskController::class, 'downloadAttachment'])->name('tickets.attachments.download');

            Route::post('canned-replies', [TicketDeskController::class, 'storeCannedReply'])->name('canned-replies.store');
            Route::patch('canned-replies/{cannedReply}', [TicketDeskController::class, 'updateCannedReply'])->name('canned-replies.update');
            Route::delete('canned-replies/{cannedReply}', [TicketDeskController::class, 'destroyCannedReply'])->name('canned-replies.destroy');

            Route::get('chat', [LiveChatDeskController::class, 'index'])->name('chat.index');
            Route::get('chat/{chat}', [LiveChatDeskController::class, 'index'])->name('chat.show');
            Route::post('chat/{chat}/claim', [LiveChatDeskController::class, 'claim'])->name('chat.claim');
            Route::get('chat/{chat}/poll', [LiveChatDeskController::class, 'poll'])->name('chat.poll');
            Route::post('chat/{chat}/messages', [LiveChatDeskController::class, 'sendMessage'])->name('chat.messages.store');
            Route::post('chat/{chat}/close', [LiveChatDeskController::class, 'close'])->name('chat.close');
            Route::post('chat/{chat}/convert-ticket', [LiveChatDeskController::class, 'convertToTicket'])->name('chat.convert-ticket');
        });

        Route::get('kb', [KbDeskController::class, 'index'])->name('kb.index');
        Route::post('kb/categories', [KbDeskController::class, 'storeCategory'])->name('kb.categories.store');
        Route::post('kb/articles', [KbDeskController::class, 'storeArticle'])->name('kb.articles.store');
        Route::patch('kb/articles/{article}', [KbDeskController::class, 'updateArticle'])->name('kb.articles.update');
        Route::delete('kb/articles/{article}', [KbDeskController::class, 'destroyArticle'])->name('kb.articles.destroy');

        Route::middleware('permission:'.Permission::UsersView->value)->group(function () {
            Route::get('users', [UserLookupController::class, 'index'])->name('users.index');
            Route::get('users/{user}', [UserLookupController::class, 'show'])->name('users.show');
        });

        Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])
            ->middleware('permission:'.Permission::UsersImpersonate->value)
            ->name('users.impersonate');

        Route::get('orders/{order}', [InspectionController::class, 'showOrder'])->name('orders.show');
        Route::get('orders/{order}/requirements/{answer}/download', [InspectionController::class, 'downloadOrderRequirement'])->name('orders.requirements.download');
        Route::get('orders/{order}/deliveries/{delivery}/files/{index}', [InspectionController::class, 'downloadOrderDelivery'])->name('orders.deliveries.download');

        Route::get('contracts/{contract}', [InspectionController::class, 'showContract'])->name('contracts.show');
        Route::get('contracts/{contract}/milestones/{milestone}/files/{index}', [InspectionController::class, 'downloadContractMilestoneFile'])->name('contracts.milestones.download');

        Route::get('conversations/{conversation}', [InspectionController::class, 'showConversation'])->name('conversations.show');

        Route::middleware('permission:'.Permission::ContestsView->value)->group(function () {
            Route::get('contests', [ContestModerationController::class, 'index'])->name('contests.index');
            Route::get('contests/{contest}', [ContestModerationController::class, 'show'])->name('contests.show');
        });
    });

/*
|--------------------------------------------------------------------------
| Admin panel
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'permission:'.Permission::AccessAdmin->value])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');

        Route::middleware('permission:'.Permission::KycReview->value)->group(function () {
            Route::get('kyc', [KycModerationController::class, 'index'])->name('kyc.index');
            Route::get('kyc/{kyc}/document/{side}', [KycModerationController::class, 'document'])->name('kyc.document');
            Route::post('kyc/{kyc}/review', [KycModerationController::class, 'review'])->name('kyc.review');
        });

        Route::middleware('permission:'.Permission::GigsModerate->value)->group(function () {
            Route::get('gigs', [GigModerationController::class, 'index'])->name('gigs.index');
            Route::post('gigs/{gig}/moderate', [GigModerationController::class, 'moderate'])->name('gigs.moderate');
            Route::post('gigs/{gig}/ranking', [GigModerationController::class, 'updateRanking'])->name('gigs.ranking');
            Route::put('gigs/ranking-rules', [GigModerationController::class, 'updateRankingRules'])->name('gigs.ranking-rules');
            Route::post('gigs/recompute-rankings', [GigModerationController::class, 'recomputeAll'])->name('gigs.recompute-rankings');
            Route::get('gigs/{gig}/preview', [GigController::class, 'preview'])->name('gigs.preview');
            Route::get('messages/flagged', [FlaggedMessageController::class, 'index'])->name('messages.flagged');
            Route::post('messages/{message}/resolve', [FlaggedMessageController::class, 'resolve'])->name('messages.resolve');
        });

        Route::middleware('permission:'.Permission::FinanceView->value)->group(function () {
            Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
        });

        Route::middleware('permission:'.Permission::WithdrawalsApprove->value)->group(function () {
            Route::get('withdrawals', [AdminWithdrawalController::class, 'index'])->name('withdrawals.index');
            Route::post('withdrawals/{withdrawal}/approve', [AdminWithdrawalController::class, 'approveAndPay'])->name('withdrawals.approve');
            Route::post('withdrawals/{withdrawal}/reject', [AdminWithdrawalController::class, 'reject'])->name('withdrawals.reject');
        });

        Route::middleware('permission:'.Permission::UsersView->value)->group(function () {
            Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
            Route::get('users/{user}', [UserManagementController::class, 'show'])->name('users.show');
        });

        Route::middleware('permission:'.Permission::UsersManage->value)->group(function () {
            Route::patch('users/{user}/status', [UserManagementController::class, 'updateStatus'])->name('users.status');
            Route::patch('users/{user}/seller-level', [UserManagementController::class, 'updateSellerLevel'])->name('users.seller-level');
        });

        Route::middleware('permission:'.Permission::JobsModerate->value)->group(function () {
            Route::get('jobs', [JobModerationController::class, 'index'])->name('jobs.index');
            Route::post('jobs/{projectJob}/moderate', [JobModerationController::class, 'moderate'])->name('jobs.moderate');
        });

        Route::middleware('permission:'.Permission::ContestsView->value)->group(function () {
            Route::get('contests', [ContestModerationController::class, 'index'])->name('contests.index');
            Route::get('contests/{contest}', [ContestModerationController::class, 'show'])->name('contests.show');
            Route::get('bidcoins', [BidcoinEconomyController::class, 'index'])->name('bidcoins.index');
        });

        Route::middleware('permission:'.Permission::ContestsModerate->value)->group(function () {
            Route::post('contests/{contest}/moderate', [ContestModerationController::class, 'moderate'])->name('contests.moderate');
            Route::post('contests/{contest}/bids/{bid}/disqualify', [ContestModerationController::class, 'disqualifyBid'])->name('contests.bids.disqualify');
        });

        Route::middleware('permission:'.Permission::BidcoinsManage->value)->group(function () {
            Route::post('bidcoins/adjust', [BidcoinEconomyController::class, 'adjust'])->name('bidcoins.adjust');
            Route::put('bidcoins/rules', [BidcoinEconomyController::class, 'updateRules'])->name('bidcoins.rules.update');
            Route::put('bidcoins/packs', [BidcoinEconomyController::class, 'updatePacks'])->name('bidcoins.packs.update');
        });

        Route::middleware('permission:'.Permission::CategoriesManage->value)->group(function () {
            Route::get('categories', [TaxonomyController::class, 'index'])->name('categories.index');
            Route::post('categories', [TaxonomyController::class, 'storeCategory'])->name('categories.store');
            Route::patch('categories/{category}', [TaxonomyController::class, 'updateCategory'])->name('categories.update');
            Route::delete('categories/{category}', [TaxonomyController::class, 'destroyCategory'])->name('categories.destroy');
            Route::post('skills', [TaxonomyController::class, 'storeSkill'])->name('skills.store');
            Route::patch('skills/{skill}', [TaxonomyController::class, 'updateSkill'])->name('skills.update');
            Route::delete('tags/{slug}', [TaxonomyController::class, 'pruneTag'])->name('tags.destroy');
        });

        Route::middleware('permission:'.Permission::ContentManage->value)->group(function () {
            Route::get('content', [ContentManagementController::class, 'index'])->name('content.index');
            Route::post('content/pages', [ContentManagementController::class, 'storePage'])->name('content.pages.store');
            Route::patch('content/pages/{cmsPage}', [ContentManagementController::class, 'updatePage'])->name('content.pages.update');
            Route::post('content/posts', [ContentManagementController::class, 'storePost'])->name('content.posts.store');
            Route::patch('content/posts/{cmsPost}', [ContentManagementController::class, 'updatePost'])->name('content.posts.update');
            Route::delete('content/posts/{cmsPost}', [ContentManagementController::class, 'destroyPost'])->name('content.posts.destroy');
            Route::post('content/banners', [ContentManagementController::class, 'storeBanner'])->name('content.banners.store');
            Route::patch('content/banners/{cmsBanner}/toggle', [ContentManagementController::class, 'toggleBanner'])->name('content.banners.toggle');
            Route::post('content/faqs', [ContentManagementController::class, 'storeFaq'])->name('content.faqs.store');
            Route::delete('content/faqs/{cmsFaq}', [ContentManagementController::class, 'destroyFaq'])->name('content.faqs.destroy');
        });

        Route::middleware('permission:'.Permission::SettingsManage->value)->group(function () {
            Route::get('payments', [StripeGatewayController::class, 'index'])->name('payments.index');
            Route::put('payments/stripe', [StripeGatewayController::class, 'update'])->name('payments.stripe.update');
            Route::post('payments/stripe/test', [StripeGatewayController::class, 'testConnection'])->name('payments.stripe.test');

            Route::get('ai-agent', [AiAgentController::class, 'index'])->name('ai-agent.index');
            Route::put('ai-agent', [AiAgentController::class, 'update'])->name('ai-agent.update');
            Route::post('ai-agent/test', [AiAgentController::class, 'testConnection'])->name('ai-agent.test');
            Route::post('ai-agent/test-image', [AiAgentController::class, 'testImageModel'])->name('ai-agent.test-image');

            Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::put('settings/{group}', [SettingsController::class, 'updateGroup'])->name('settings.update');
            Route::post('currencies', [SettingsController::class, 'storeCurrency'])->name('currencies.store');
            Route::patch('currencies/{code}', [SettingsController::class, 'updateCurrency'])->name('currencies.update');

            Route::get('deployments', [DeploymentController::class, 'index'])->name('deployments.index');
            Route::put('deployments/settings', [DeploymentController::class, 'updateSettings'])->name('deployments.settings.update');
            Route::post('deployments/run', [DeploymentController::class, 'runPipeline'])->name('deployments.run');
            Route::post('deployments/ssh-key', [DeploymentController::class, 'generateSshKey'])->name('deployments.ssh-key');
            Route::post('deployments/webhook-secret', [DeploymentController::class, 'rotateWebhookSecret'])->name('deployments.webhook-secret');
            Route::delete('deployments/logs', [DeploymentController::class, 'clearLogs'])->name('deployments.logs.clear');
        });

        Route::middleware('permission:'.Permission::CommunicationsManage->value)->group(function () {
            Route::get('communications', [CommunicationsController::class, 'index'])->name('communications.index');
            Route::put('communications/smtp', [CommunicationsController::class, 'updateSmtp'])->name('communications.smtp.update');
            Route::post('communications/smtp/test', [CommunicationsController::class, 'testSmtp'])->name('communications.smtp.test');
            Route::delete('communications/mail-logs', [CommunicationsController::class, 'clearMailLogs'])->name('communications.mail-logs.clear');
            Route::put('communications/push', [CommunicationsController::class, 'updatePushSettings'])->name('communications.push.update');
            Route::post('communications/push/vapid', [CommunicationsController::class, 'generateVapidKeys'])->name('communications.push.vapid');
            Route::post('communications/push/devices/{subscription}/test', [CommunicationsController::class, 'testDevice'])->name('communications.push.devices.test');
            Route::delete('communications/push/devices/{subscription}', [CommunicationsController::class, 'revokeDevice'])->name('communications.push.devices.revoke');
            Route::post('communications/campaigns', [CommunicationsController::class, 'storeCampaign'])->name('communications.campaigns.store');
            Route::post('communications/campaigns/{campaign}/dispatch', [CommunicationsController::class, 'dispatchCampaign'])->name('communications.campaigns.dispatch');
            Route::post('communications/campaigns/{campaign}/cancel', [CommunicationsController::class, 'cancelCampaign'])->name('communications.campaigns.cancel');
            Route::post('communications/campaigns/run-due', [CommunicationsController::class, 'runDueCampaigns'])->name('communications.campaigns.run-due');
        });

        Route::middleware('permission:'.Permission::StaffManage->value)->group(function () {
            Route::get('staff', [StaffManagementController::class, 'index'])->name('staff.index');
            Route::post('staff', [StaffManagementController::class, 'store'])->name('staff.store');
            Route::patch('staff/{user}', [StaffManagementController::class, 'update'])->name('staff.update');
        });

        Route::middleware('permission:'.Permission::AuditView->value)->group(function () {
            Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
        });
    });

Route::post('/deploy/webhook', [DeploymentController::class, 'handleWebhook'])
    ->middleware('throttle:30,1')
    ->name('deploy.webhook');

Route::get('/jobs/{projectJob:slug}', [JobController::class, 'show'])
    ->where('projectJob', '^(?!mine$|create$)[a-z0-9-]+$')
    ->name('jobs.show');
Route::get('/jobs/{projectJob:slug}/attachments/{index}', [JobController::class, 'downloadAttachment'])
    ->where(['projectJob' => '^(?!mine$|create$)[a-z0-9-]+$', 'index' => '[0-9]+'])
    ->name('jobs.attachments.download');

Route::get('/contests/{contest:slug}', [PublicContestController::class, 'show'])
    ->where('contest', '^(?!mine$|create$)[a-z0-9-]+$')
    ->name('contests.show');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
