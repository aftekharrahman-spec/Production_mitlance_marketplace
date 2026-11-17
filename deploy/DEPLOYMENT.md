# Hirely Production Deployment Blueprint

## 1. Environment Configuration
1. Copy `.env.example` to `.env`, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain.com`, and generate `php artisan key:generate`.
2. Switch database & cache drivers from local SQLite to production engines:
   - `DB_CONNECTION=mysql` (or `pgsql`) with credentials
   - `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=database`
3. Configure Stripe & Webhook credentials:
   - `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`
   - Register Stripe endpoint: `https://your-domain.com/webhooks/stripe`
4. Configure Mailgun / SES SMTP (`MAIL_MAILER=smtp`) and S3/R2 bucket (`FILESYSTEM_DISK=s3`) if offloading storage.

## 2. Release Commands
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --class=ReferenceDataSeeder --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link
php artisan app:health-check
```

## 3. Background Workers & Scheduler
- **Queue Worker (Supervisor):**
  `php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600`
- **Scheduler Cron (every minute):**
  `* * * * * cd /var/www/html && php artisan schedule:run >> /dev/null 2>&1`
  Scheduled jobs include:
  - `orders:auto-complete` (hourly)
  - `wallet:settle-clearance` (hourly)
  - `sellers:recompute-levels` (daily)
  - `support:check-sla` (every 15 minutes)
- **Health Probe:** Load balancers should poll `GET /health` expecting HTTP `200`.
