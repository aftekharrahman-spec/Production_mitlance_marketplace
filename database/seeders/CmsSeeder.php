<?php

namespace Database\Seeders;

use App\Models\CmsBanner;
use App\Models\CmsFaq;
use App\Models\CmsPage;
use App\Models\CmsPost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class CmsSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            [
                'slug' => 'terms',
                'title' => 'Terms of Service',
                'excerpt' => 'Marketplace terms governing buyers, sellers, escrow holding, and dispute settlements.',
                'meta_title' => 'Terms of Service — Mitlance',
                'meta_description' => 'Review Mitlance marketplace service agreements, fee schedules, and escrow policies.',
                'body_html' => '<h3>1. Platform Agreement</h3><p>By transacting on Mitlance Marketplace, buyers and sellers agree to keep all scoping, file deliveries, and payments strictly inside platform escrow.</p><h3>2. Double-Entry Escrow &amp; Settlements</h3><p>All funds captured at checkout or milestone funding are held in platform escrow until delivery acceptance, buyer approval, or binding Support/Admin dispute resolution.</p><h3>3. Acceptable Conduct</h3><p>Circumventing platform escrow, sharing unsolicited contact details, or uploading copyrighted third-party templates without rights may result in suspension.</p>',
                'show_in_footer' => true,
            ],
            [
                'slug' => 'privacy',
                'title' => 'Privacy Policy',
                'excerpt' => 'How Mitlance stores encrypted verification data, ledger records, and session telemetry.',
                'meta_title' => 'Privacy Policy — Mitlance',
                'meta_description' => 'Learn how personal verification files and accounting records are protected on Mitlance.',
                'body_html' => '<h3>Encrypted Verification Storage</h3><p>KYC identity documents and tax profile identifiers are stored on private non-public storage disks and encrypted at rest. Access is strictly restricted to verified compliance reviewers.</p><h3>Auditability &amp; Retention</h3><p>Financial ledger entries and staff moderation logs remain immutable for regulatory, chargeback defense, and fraud-prevention compliance.</p>',
                'show_in_footer' => true,
            ],
            [
                'slug' => 'trust-and-safety',
                'title' => 'Trust & Safety Charter',
                'excerpt' => 'Proactive KYC vetting, automated anti-circumvention screening, and fair escrow mediation.',
                'meta_title' => 'Trust & Safety — Mitlance',
                'meta_description' => 'Discover how Mitlance safeguards global freelance collaborations.',
                'body_html' => '<h3>Multi-Layer Protection</h3><ul><li><strong>Verified Sellers:</strong> Email, phone OTP, KYC ID verification, and tax checks before publishing live gigs.</li><li><strong>Fair Dispute Resolution:</strong> Frozen escrow with evidence review and balanced partial splits when deliverables diverge from briefs.</li><li><strong>Audited Support Access:</strong> Every ticket reply, dispute mediation, and staff action is logged with full accountability.</li></ul>',
                'show_in_footer' => true,
            ],
        ];

        foreach ($pages as $p) {
            CmsPage::query()->updateOrCreate(['slug' => $p['slug']], [...$p, 'is_published' => true]);
        }

        $now = CarbonImmutable::now();

        $posts = [
            [
                'slug' => 'double-entry-escrow-and-instant-invoices',
                'title' => 'Inside Mitlance Double-Entry Escrow & Automated Invoices',
                'category' => 'product',
                'excerpt' => 'How Mitlance tracks every cent in immutable debit/credit pairs across Gigs, Milestones, Timesheets, and Payouts.',
                'body_html' => '<h3>Zero-Sum Ledger Integrity</h3><p>Unlike legacy marketplaces that edit numeric balance columns directly, Mitlance records every single payment capture, buyer service fee, seller commission, clearance maturation, and partial dispute settlement as a strictly balanced debit/credit pair.</p><p>Buyers automatically receive downloadable PDF invoices on every checkout, milestone funding, and weekly timesheet payment.</p>',
                'is_featured' => true,
            ],
            [
                'slug' => 'tips-for-achieving-top-rated-seller-status',
                'title' => '5 Habits That Accelerate Progression to Top Rated Seller',
                'category' => 'guides',
                'excerpt' => 'From crystal-clear buyer questionnaires to milestone check-ins that boost on-time delivery and 5-star reviews.',
                'body_html' => '<h3>Consistent Quality &amp; Communication</h3><p>Configure structured Step 4 intake questionnaires so every order starts with zero ambiguity. Maintain proactive milestone updates and deliver ahead of SLA targets to reach Top Rated level automatically.</p>',
                'is_featured' => false,
            ],
        ];

        foreach ($posts as $post) {
            CmsPost::query()->updateOrCreate(
                ['slug' => $post['slug']],
                [...$post, 'is_published' => true, 'published_at' => $now],
            );
        }

        $faqs = [
            [
                'question' => 'When are my seller earnings available for withdrawal?',
                'answer' => 'Completed order and milestone net earnings enter a standard security clearance window (default 14 days, configurable in Admin Settings) before moving into Available Balance for payout.',
                'audience' => 'seller',
                'sort_order' => 1,
            ],
            [
                'question' => 'How does Mitlance protect me if a milestone deliverable misses specifications?',
                'answer' => 'You can request revisions directly on the workspace or open a dispute from the active milestone to freeze escrow until Support mediates or Admin settles a refund/split.',
                'audience' => 'buyer',
                'sort_order' => 2,
            ],
            [
                'question' => 'Can I switch between Buyer and Seller modes on one account?',
                'answer' => 'Yes. Every marketplace member account supports Buyer and Seller modes with one-click switching from the sidebar header.',
                'audience' => 'all',
                'sort_order' => 3,
            ],
        ];

        foreach ($faqs as $f) {
            CmsFaq::query()->updateOrCreate(['question' => $f['question']], [...$f, 'is_active' => true]);
        }

        CmsBanner::query()->updateOrCreate(
            ['title' => 'Escrow-Protected Gigs & Milestone Contracts Live Worldwide'],
            [
                'subtitle' => 'Browse verified talent across 10 currencies with transparent double-entry escrow and 24/7 Support Desk.',
                'cta_label' => 'Explore Gigs',
                'cta_url' => '/gigs',
                'placement' => 'marketplace_top',
                'tone' => 'brand',
                'is_active' => true,
                'sort_order' => 1,
            ],
        );
    }
}
