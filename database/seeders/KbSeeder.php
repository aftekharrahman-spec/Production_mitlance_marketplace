<?php

namespace Database\Seeders;

use App\Enums\KbArticleStatus;
use App\Models\CannedReply;
use App\Models\KbArticle;
use App\Models\KbCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class KbSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Escrow, Billing & Payments',
                'slug' => 'escrow-billing-payments',
                'description' => 'How Mitlance protects buyer payments, handles fees, and settles milestones.',
                'icon' => 'shield-check',
                'audience' => 'all',
                'sort_order' => 1,
            ],
            [
                'name' => 'Orders & Gig Buying Guide',
                'slug' => 'orders-gig-buying',
                'description' => 'Submitting requirements, requesting revisions, and accepting final deliveries.',
                'icon' => 'shopping-bag',
                'audience' => 'buyer',
                'sort_order' => 2,
            ],
            [
                'name' => 'Seller Verification & Levels',
                'slug' => 'seller-verification-levels',
                'description' => 'KYC approval, payout methods, Connects, and automatic level promotions.',
                'icon' => 'award',
                'audience' => 'seller',
                'sort_order' => 3,
            ],
            [
                'name' => 'Disputes & Safety Center',
                'slug' => 'disputes-safety',
                'description' => 'Evidence submission, Support mediation, partial splits, and policy rules.',
                'icon' => 'gavel',
                'audience' => 'all',
                'sort_order' => 4,
            ],
        ];

        $categoryMap = [];
        foreach ($categories as $cat) {
            $categoryMap[$cat['slug']] = KbCategory::query()->updateOrCreate(
                ['slug' => $cat['slug']],
                [...$cat, 'is_active' => true],
            );
        }

        $now = CarbonImmutable::now();

        $articles = [
            [
                'category' => 'escrow-billing-payments',
                'title' => 'How Mitlance Double-Entry Escrow Protects Your Funds',
                'slug' => 'how-hirely-escrow-protects-funds',
                'excerpt' => 'Learn how buyer payments stay secured in escrow until deliveries or milestones are approved.',
                'body_html' => '<h3>Escrow Holding Lifecycle</h3><p>Whenever you purchase a Gig package or fund a contract milestone on Mitlance, your payment is recorded in our immutable double-entry escrow ledger rather than sent immediately.</p><ul><li><strong>Orders:</strong> Funds release to the seller pending wallet only when you approve delivery or after the 3-day auto-completion window.</li><li><strong>Milestones:</strong> Each milestone is funded independently and releases only upon explicit buyer approval.</li><li><strong>Dispute Freeze:</strong> Opening a dispute pauses auto-completion and direct withdrawals until mediated.</li></ul>',
                'is_featured' => true,
            ],
            [
                'category' => 'escrow-billing-payments',
                'title' => 'Seller Clearance Periods and Payout Methods',
                'slug' => 'seller-clearance-and-payout-methods',
                'excerpt' => 'Understand the 14-day clearance cycle, minimum withdrawal thresholds, and payout queues.',
                'body_html' => '<h3>From Pending to Available</h3><p>After an order completes or a milestone is approved, net earnings enter a standard <strong>14-day security clearance window</strong>.</p><p>Once cleared, funds move to your Available Balance and can be requested to a verified Stripe Connect, PayPal, or bank transfer payout method from <strong>Seller Studio → Earnings</strong>.</p>',
                'is_featured' => false,
            ],
            [
                'category' => 'orders-gig-buying',
                'title' => 'Submitting Requirements & Reviewing Deliveries',
                'slug' => 'submitting-requirements-and-revisions',
                'excerpt' => 'Make sure your delivery clock starts accurately and learn how included revisions work.',
                'body_html' => '<h3>Starting the Delivery Clock</h3><p>After checkout, orders enter <strong>Requirements Pending</strong> until you answer the seller questionnaire. Your countdown clock starts immediately once requirements are submitted.</p><h4>Requesting Revisions</h4><p>If a delivery needs adjustments within your agreed package scope, click <strong>Request Revision</strong> before accepting delivery.</p>',
                'is_featured' => true,
            ],
            [
                'category' => 'seller-verification-levels',
                'title' => 'How Seller Levels (Level 1, Level 2 & Top Rated) Are Earned',
                'slug' => 'how-seller-levels-are-earned',
                'excerpt' => 'Breakdown of completed orders, net earnings, ratings, on-time rate, and nightly evaluations.',
                'body_html' => '<h3>Automatic Level Progression</h3><p>Mitlance evaluates completed orders, lifetime net earnings, average rating, on-time delivery rate, and completion rate nightly and upon each completed order.</p><ul><li><strong>Level 1:</strong> 3+ completed orders, $250+ net earnings, 4.2+ rating.</li><li><strong>Level 2:</strong> 10+ completed orders, $2,000+ net earnings, 4.5+ rating.</li><li><strong>Top Rated:</strong> 20+ completed orders, $10,000+ net earnings, 4.7+ rating.</li></ul>',
                'is_featured' => true,
            ],
            [
                'category' => 'disputes-safety',
                'title' => 'Opening a Dispute & Submitting Strong Evidence',
                'slug' => 'opening-a-dispute-and-evidence-guide',
                'excerpt' => 'What happens when a dispute is opened on an order or milestone, and how Support mediates.',
                'body_html' => '<h3>Resolution Center Process</h3><p>If mutual communication stalls on an active order or funded milestone, either party can open a dispute from the workspace.</p><p>Upload clear deliverables, chat screenshots, or specification files. Support Agents mediate the thread and Admin resolves with a full release, full refund, or balanced partial split.</p>',
                'is_featured' => false,
            ],
        ];

        foreach ($articles as $art) {
            KbArticle::query()->updateOrCreate(
                ['slug' => $art['slug']],
                [
                    'kb_category_id' => $categoryMap[$art['category']]->id,
                    'title' => $art['title'],
                    'excerpt' => $art['excerpt'],
                    'body_html' => $art['body_html'],
                    'status' => KbArticleStatus::Published,
                    'is_featured' => $art['is_featured'],
                    'published_at' => $now,
                ],
            );
        }

        $cannedReplies = [
            [
                'title' => 'Escrow Security & Clearance Window',
                'shortcut' => '/escrow',
                'category' => 'billing_escrow',
                'body' => 'Hi! Your funds are safely protected inside Mitlance escrow. Once an order is approved, seller earnings undergo a standard clearance window before becoming eligible for payout.',
            ],
            [
                'title' => 'Dispute Evidence Checklist',
                'shortcut' => '/evidence',
                'category' => 'contract_dispute',
                'body' => 'To help our mediation team review your case quickly, please attach your original requirements, milestone expectations, and delivery files directly in the Dispute Resolution thread.',
            ],
            [
                'title' => 'KYC Verification Review Status',
                'shortcut' => '/kyc-status',
                'category' => 'account_kyc',
                'body' => 'Thank you for submitting your KYC documents. Our compliance team reviews verification submissions in order of arrival and notifies you via email and in-app alerts once complete.',
            ],
            [
                'title' => 'Ticket Resolution Follow-Up',
                'shortcut' => '/closing',
                'category' => 'general',
                'body' => 'We believe your request has now been fully addressed. Please let us know by replying to this ticket if you need any additional assistance!',
            ],
        ];

        foreach ($cannedReplies as $cr) {
            CannedReply::query()->updateOrCreate(
                ['shortcut' => $cr['shortcut']],
                [...$cr, 'is_active' => true],
            );
        }
    }
}
