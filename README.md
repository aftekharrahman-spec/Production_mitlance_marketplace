# Production_mitlance_marketplace (Mitlance — Connect. Collaborate. Create.)

International freelance services and project marketplace built with **Laravel 12**, **Inertia.js 2**, **React 19**, **TypeScript**, **Tailwind CSS 4**, **shadcn/ui (Radix Primitives)**, and **Motion (`motion/react`)**.

---

## Tech Stack

- **Backend:** PHP 8.2+, Laravel 12, Spatie Laravel Permission (`^8.5`), HTMLPurifier (`^4.19`), Ziggy (`^2.4`)
- **Frontend:** React 19, TypeScript, Inertia.js 2, Tailwind CSS 4 (`@tailwindcss/vite`), Radix UI / shadcn/ui, Lucide Icons, Motion (`motion/react`)
- **Quality & Testing:** Pest (`^3.8`), PHPUnit (`^11.5`), PHPStan / Larastan (`^3.15` Level 6), Laravel Pint, ESLint, Prettier, TypeScript (`tsc --noEmit`)

---

## Implemented Modules

### Phase 0 — Marketplace Foundation, RBAC & Motion UI
- Multi-role authorization powered by Spatie RBAC (`super_admin`, `admin`, `support`, `seller`, `buyer`) with strict member vs. staff isolation (`EnsureMemberUser` middleware)
- Dual-mode Buyer / Seller account switching (`AccountModeController`) for marketplace members
- Role-specific panels: Buyer Dashboard, Seller Dashboard, Support Dashboard, Admin Dashboard
- Reusable Motion animation primitives (`Reveal`, `Stagger`, `StaggerItem`, `AnimatedNumber`, `PageTransition`)

### Phase 1 — Public Marketplace Catalog, Search & Seller Profiles
- Live homepage showcase (`HomeController`) displaying active categories, trending gigs, popular tags, and platform stats
- Full search & multi-facet catalog (`/gigs`) with keyword query, category/subcategory, budget min/max, delivery time, seller level, country, online status, dynamic subcategory metadata attributes, sorting, mobile filter drawer, and pagination
- 3-level category taxonomy directory (`/categories` and `/categories/{category}/{subcategory?}`) with scoped hierarchy validation
- Public seller profiles (`/@{username}`), public gig pages (`/@{username}/{slug}`) with session-deduplicated impression tracking, related gigs, interactive package/extras calculator, and Schema.org JSON-LD metadata
- Member Saved Gigs (`/saved` & `POST /gigs/{gig}/save`) and dynamic XML sitemap (`/sitemap.xml`)
- Local `DemoGigsSeeder` seeding international demo sellers and 12 active gigs with GD-generated `1280×769` cover images

### Phase 2 — Seller Onboarding, Verifications, 6-Step Gig Wizard & Admin Moderation
- 4-step Seller Onboarding (profile/bio/languages, skills, payout method, verification checklist)
- Multi-stage verification suite: Phone SMS OTP, encrypted private-disk KYC document submission & review, encrypted Tax Profile (`W-8`/`W-9`), encrypted Payout Methods
- 6-step Gig Creation & Publishing Wizard:
  1. **Overview:** Enforced `"I will "` title prefix, `NoContactInfo` validation, 3-level category mapping, dynamic metadata attributes, tags
  2. **Scope & Pricing:** Optional 3-tier pricing (`Basic`, `Standard`, `Premium`), `$5` minimum validation, ascending package pricing, gig extras
  3. **Description & FAQ:** HTMLPurifier-sanitized 700–1,200 character rich-text description + FAQs
  4. **Requirements:** Buyer intake questions (`text`, `choice`, `file`)
  5. **Gallery:** Built-in `1280×769` Canvas image cropper, pure-PHP MP4 `mvhd` duration verification (`≤ 75s`), PDF samples
  6. **Publish:** Verification gate, originality declaration, seller level gig quota enforcement
- Admin KYC verification queue (`/admin/kyc`) and Gig Moderation queue (`/admin/gigs`)

### Phase 3 — Gig Checkout, Payment Gateways, Escrow Ledger & Order Lifecycle
- Polymorphic `PaymentGatewayManager` (`SandboxGateway` & `StripeGateway` with HMAC-verified idempotent `/webhooks/stripe` handler)
- Double-entry Escrow Ledger (`EscrowLedgerService`, `ledger_entries` enforcing balanced debits and credits) tracking buyer escrow liability, seller pending clearance, available balance, platform revenue, and refunds
- Full order lifecycle state machine (`Order`, `OrderFeeCalculator`, requirements intake, private local delivery uploads & authorized downloads, revisions, deadline extensions, mutual cancellations, buyer acceptance, and Admin transactions audit table at `/admin/transactions`)

### Phase 4 — Real-Time Polling Inbox, Anti-Circumvention & Custom Offers
- Threaded direct inbox (`/inbox` and `/inbox/{conversation}/poll`) with unread badge polling, read receipts (`conversation_participants`), typing/presence indicator (`last_seen_at`), and private attachment sharing
- `MessageSafetyScanner` & `NoContactInfo` flagging emails, phone numbers, and off-platform links into `/admin/messages/flagged` for Admin moderation review
- Contextual Custom Offers (`CustomOffer`) inside chat converting accepted offers directly into escrow orders via `CreateOrderFromCustomOfferAction`

### Phase 5 — Upwork-Style Jobs, Proposals, Connects & Fixed/Hourly Contracts
- Buyer job posting workflow (`/jobs/create`, `/jobs/mine`, `/jobs/mine/{id}`) supporting Fixed-Price Milestones and Hourly Contracts, `public` / `invite_only` visibility, skill tagging, brief attachments, freelancer invitations by `@username`, and closing jobs with automatic Connects refunds
- Public job board (`/jobs`, `/jobs/{slug}`) with keyword, contract type, experience level, category, skill, and sort filters
- Seller Connects wallet (`/seller/connects`) & proposal engine (`/seller/proposals`, `POST /jobs/{id}/proposals`) using row-level locking (`lockForUpdate`), bundle purchases backed by double-entry ledger entries, `NoContactInfo` cover letter screening, and seller withdrawals
- Buyer proposal review & hiring workflow (`shortlist`, `interview`, `decline`, `hire`) creating active `Contract` workspaces (`/contracts`, `/contracts/{id}`)
- Fixed-price `ContractMilestone` escrow cycle (fund -> submit deliverable -> request revision -> approve & release escrow -> auto-complete) plus milestone escrow refunds
- Hourly `ContractTimesheet` logging enforcing weekly hour caps and settling approved weekly work diaries through `EscrowLedgerService`

### Phase 6 — Wallet Clearance, Withdrawals, PDF Invoices & Multi-Currency Display
- Automated clearance maturation (`wallet:settle-clearance` hourly command & `SettleClearedEarningsAction`) transitioning matured escrow credits from `pending_clearance` to `available` via strictly append-only ledger pairs (`related_entry_id`)
- Seller Earnings & Wallet workspace (`/seller/earnings`) with clearance schedule timeline, payout methods management (`Stripe Connect`, `PayPal`, `Bank Transfer`), and KYC-gated concurrency-locked withdrawal requests (`RequestWithdrawalAction`, seller cancel/reversal)
- Admin Withdrawals Moderation Queue (`/admin/withdrawals`) under `withdrawals.approve` permission supporting payout remittance settlement (`WithdrawalPaid`) and reason-audited reversals (`WithdrawalReversed`)
- Buyer Billing & Tax Portal (`/billing`, `/invoices/{invoice}`, `/invoices/{invoice}/download`) with saved VAT ID / billing address, idempotent automatic `Invoice` generation across all 4 payment flows (orders, milestones, timesheets, Connects), refund status sync, and zero-dependency pure-PHP `%PDF-1.4` binary generator (`PurePdfInvoiceRenderer`)
- Multi-Currency display switcher (`CurrencySeeder`, `CurrencyService`, `POST /currency`, `<CurrencySwitcher />`) supporting 10 active currencies anchored to strict USD integer-cent settlement

### Phase 7 — Two-Way Reviews, Seller Level Engine & Dispute Resolution Center
- Two-way completed Order & Contract reviews (`reviews`) with Communication/Quality/Value breakdown ratings, computed overall score, duplicate prevention, and one-time public replies displayed across `/seller/reviews`, gig pages (`/@{username}/{slug}`), and seller profiles (`/@{username}`)
- Deterministic `SellerLevelEngine` & nightly `sellers:recompute-levels` command computing completed engagements, completion rate, on-time SLA rate, average rating, and ledger net earnings (`New → Level 1 → Level 2 → Top Rated`)
- Order & Contract Milestone Disputes (`/disputes`, `/disputes/{id}`, `/support/disputes`) freezing escrow & auto-complete on open, preserving `previous_target_status` for clean withdrawal, private local evidence files, Support internal mediation notes & Admin escalation (`disputes.mediate`), and atomic Admin financial settlement (`disputes.resolve`: Full Refund, Full Release, or Partial Split with 100% zero-sum ledger accounting)

### Phase 8 — Support Desk, Tickets, Live Chat, Knowledge Base & Agent Tools
- Customer Support Tickets (`/tickets`, `/tickets/{id}`) and Agent Ticket Queue (`/support/tickets`) featuring priority-driven automatic SLA timers (`support:check-sla` scheduled check), private local attachments, strict internal staff notes isolated from customers, status transitions, assignment, and reusable Canned Replies (`/canned-replies`)
- Real-Time Live Support Chat (`LiveChatWidget` floating widget + `/support/chat` Agent Console) combining `SupportChatMessageSent` broadcasting compatibility with incremental cursor polling, canned reply insertion, and one-click transcript conversion into tracked support tickets
- Public Searchable Help Center (`/help`, `/help/articles/{slug}`) and Support Knowledge Base Manager (`/support/kb`) with audience filtering, HTMLPurifier sanitization, view analytics, helpfulness voting, and `KbSeeder`
- Support Agent 360° Account Lookup (`/support/users`, `/support/users/{id}`), strictly Read-Only Order / Contract / Conversation Inspectors (`/support/orders/{order}`, `/support/contracts/{contract}`, `/support/conversations/{conversation}`), and `users.impersonate`-gated audited Super Admin impersonation backed by immutable `audit_logs`

### Phase 9 — Full Admin Console, Analytics, CMS, Settings, RBAC & Audit Explorer
- Live Executive Control Center (`/admin`) surfacing total captured GMV, platform net revenue, active escrow held, order/contract telemetry, operational moderation queue counts, and a 7-day GMV/order volume trend chart
- Users & Governance (`/admin/users`, `/admin/users/{id}`) under `users.view` & `users.manage`: status enforcement (active/suspended/banned) with mid-session logout via `EnsureAccountIsActive`, plus manual Seller Level overrides and Pro Verified badge toggling
- Jobs Moderation (`/admin/jobs`) under `jobs.moderate`: open brief inspection, closing/cancelling with atomic `ConnectsService::refundForClosedJob()` applicant credits, and reopening
- 3-Level Taxonomy & Skills CRUD (`/admin/categories`) under `categories.manage`: Level 1/2/3 categories, Skills, and Search Tag pruning with safety guards against deleting used nodes
- CMS Engine (`/admin/content`) and public routes (`/pages/{slug}`, `/blog`, `/blog/{slug}`) under `content.manage`: HTMLPurifier-sanitized Pages (Terms, Privacy, Trust & Safety linked in footer), Blog articles, promotional Banners, FAQs, and `CmsSeeder`
- Unified Platform Settings & Multi-Currency Manager (`/admin/settings`, `/admin/currencies`) under `settings.manage`: configuring site identity, SEO, fees, Connects, withdrawals, Gig verification gates, payment gateways, runtime feature flags, and FX rates with instant `CurrencyService` cache eviction
- Staff & RBAC Matrix (`/admin/staff`) under `staff.manage` and Immutable Audit Log Explorer (`/admin/audit`) under `audit.view` guarding against last-Super-Admin lockouts

### Phase 10 — Hardening, i18n/RTL, SEO, Compliance & Launch Readiness
- **i18n & RTL Support:** `LocaleService`, `ApplyLocale` middleware, `POST /locale`, `useI18n()` React hook, and `<LocaleSwitcher />` supporting English (`en`), Bengali (`bn`), Spanish (`es`), and Arabic (`ar`) with dynamic `dir="rtl"` rendering plus user profile timezone persistence
- **SEO & Discovery:** Expanded `/sitemap.xml` (`SitemapController`) covering gigs, sellers, jobs, categories, CMS pages, blog posts, and KB guides, updated `public/robots.txt`, configurable `seo_settings` meta tags, and Schema.org JSON-LD (`Product`, `Person`, `Article`)
- **Security & Observability:** Global OWASP `SecurityHeaders` middleware, named endpoint rate limiters, runtime `featureFlags` enforcement, JSON readiness endpoint (`GET /health`), and CLI integrity gate (`php artisan app:health-check`)
- **GDPR Privacy & CI/CD:** Privacy Settings (`/settings/privacy`) with sanitized JSON personal archive export (`/settings/privacy/export`), browser session logout, `CookieConsentBanner`, hardened GitHub Actions (`tests.yml`, `lint.yml`), multi-stage `Dockerfile`, and [deploy/DEPLOYMENT.md](deploy/DEPLOYMENT.md)

---

## Local Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan storage:link
php artisan migrate:fresh --seed
npm run build
```

Run local development servers (Laravel on `127.0.0.1:8085`, queue listener, and Vite HMR on `5178`):

```bash
composer run dev
```

---

## Seeded Local Demo Accounts

Password for all local seeded accounts (created by `DemoUsersSeeder` in non-production environments): `password`

| Role | Email | Username |
| --- | --- | --- |
| Super Admin | `superadmin@hirely.test` | `superadmin` |
| Admin | `admin@hirely.test` | `admin` |
| Support | `support@hirely.test` | `support` |
| Seller | `seller@hirely.test` | `sofia` |
| Buyer | `buyer@hirely.test` | `ben` |

---

## Quality Checks & Tests

```bash
php vendor/bin/pint --test
php vendor/bin/phpstan analyse --no-progress
npx tsc --noEmit
npm run lint
npm run build
php artisan test
```
