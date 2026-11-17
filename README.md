# Production_mitlance_marketplace (Hirely)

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
