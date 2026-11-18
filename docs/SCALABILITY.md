# Mitlance Enterprise Scaling Guide (Phase 24)

This codebase is engineered to scale seamlessly from a single managed server (Stage 1) through dedicated cache/database tiers (Stage 2) to horizontal multi-node clusters + CDN object storage (Stage 3) **using environment configuration alone**.

---

## Stage 1 — Single Node (Current Hostinger / Managed VPS)
Recommended `.env` defaults:
- `APP_ENV=production`, `APP_DEBUG=false`
- `DB_CONNECTION=mysql`
- `CACHE_STORE=database` (or `file`), `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`
- `MEDIA_DISK=public` (with `php artisan storage:link`)
- `GIG_SEARCH_DRIVER=database`
- `MARKETPLACE_CACHE_ENABLED=true`
- `TELEMETRY_ASYNC=false` (unless a dedicated `php artisan queue:work` daemon is running)

Built-in protections already active in Stage 1:
- **Versioned read-through caching** (`MarketplaceCacheService`) for homepage snapshots, taxonomy trees, catalog facets, user unread counters/notifications, and `/sitemap.xml`.
- **Composite indexes** (`2026_11_18_002400_add_scalability_composite_indexes.php`) across hot catalog, order SLA, escrow clearance, notification, and tag tables.
- **Chunked cron tasks** (`chunkById`) with `withoutOverlapping()` & `onOneServer()` in `routes/console.php`.
- **Split Vite vendor chunks** + lazy `LiveChatWidget` + immutable `/build/assets/*` HTTP cache headers.

---

## Stage 2 — High-Concurrency Single Region (10k–100k MAU)
Switch these `.env` keys with zero application code changes:
```dotenv
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1

TELEMETRY_ASYNC=true
TELEMETRY_QUEUE=telemetry

DB_READ_HOST=10.0.0.2
DB_WRITE_HOST=10.0.0.1
DB_STICKY=true

TRUSTED_PROXIES=*
SLOW_QUERY_MS=250
```
Process topology:
1. Run `php artisan queue:work redis --queue=default,telemetry --tries=3 --max-time=3600` (or Laravel Horizon) under Supervisor.
2. Run a single cron entry calling `php artisan schedule:run` every minute — `onOneServer()` + `withoutOverlapping()` prevent duplicate execution.
3. Monitor `storage/logs/performance-YYYY-MM-DD.log` for slow SQL warnings (`>= SLOW_QUERY_MS`).

---

## Stage 3 — Multi-Node Horizontal Cluster + Global CDN + Dedicated Search (100k+ MAU)
1. **Shared Object Storage & CDN Media (`StorageDisks`)**:
   ```dotenv
   # Option A: Pull-zone CDN (BunnyCDN / Cloudflare) in front of local disk (no extra packages)
   MEDIA_DISK=cdn
   MEDIA_CDN_URL=https://cdn.mitlance.com/storage

   # Option B: Multi-node object storage (S3 / Cloudflare R2 - requires league/flysystem-aws-s3-v3)
   MEDIA_DISK=s3
   AWS_ACCESS_KEY_ID=...
   AWS_SECRET_ACCESS_KEY=...
   AWS_BUCKET=mitlance-media-prod
   AWS_DEFAULT_REGION=auto
   AWS_ENDPOINT=https://<account>.r2.cloudflarestorage.com
   AWS_URL=https://cdn.mitlance.com
   ```
   - Install `composer require league/flysystem-aws-s3-v3 "^3.0"` before switching `MEDIA_DISK=s3`.
   - `GigMedia` stores the source `disk` per record (`public` vs `s3`), so legacy local files keep resolving during incremental sync (`rclone` / `aws s3 sync`) to Cloudflare R2 / Amazon S3.
   - New Gig uploads & avatars immediately write to `MEDIA_DISK` and serve globally from `AWS_URL`.
2. **External Full-Text Search Engine (`GigSearchEngineInterface`)**:
   - Bind a Meilisearch or Typesense implementation of `App\Contracts\GigSearchEngineInterface` in `AppServiceProvider` gated on `config('mitlance.search.driver')`, leaving all controllers (`HomeController`, `GigCatalogController`, `CategoryController`) unchanged.
3. **Health & Load Balancer Probes**:
   - Point AWS ALB / Cloudflare Load Balancer / Kubernetes readiness probes at `GET /health` (returns JSON status checks for DB, Cache, and Storage with `Cache-Control: no-store`).
