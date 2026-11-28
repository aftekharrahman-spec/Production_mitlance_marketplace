<?php

namespace App\Providers;

use App\Contracts\GigSearchEngineInterface;
use App\Enums\Role;
use App\Listeners\RecordMailDelivery;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\Contest;
use App\Models\ContestBid;
use App\Models\ConversationParticipant;
use App\Models\Gig;
use App\Models\GigMedia;
use App\Models\GigPackage;
use App\Models\KbArticle;
use App\Models\Message;
use App\Models\Order;
use App\Models\ProjectJob;
use App\Models\Review;
use App\Models\SellerProfile;
use App\Models\User;
use App\Observers\MarketplaceCacheObserver;
use App\Services\Cache\MarketplaceCacheService;
use App\Services\GigSearchService;
use App\Services\Mail\DynamicMailConfigurator;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DynamicMailConfigurator::class);
        $this->app->singleton(MarketplaceCacheService::class);
        $this->app->singleton(GigSearchEngineInterface::class, GigSearchService::class);
    }

    public function boot(): void
    {
        // Strict Eloquent in non-production: catches N+1 queries, silently discarded
        // attributes and access to missing attributes during development & tests.
        Model::shouldBeStrict(! $this->app->isProduction());

        Date::use(CarbonImmutable::class);

        // Destructive migration commands are blocked in production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        // Configure reverse-proxy trust when deployed behind Cloudflare, Nginx, or ALB.
        $this->configureTrustedProxies();

        // Super Admin implicitly passes every Gate/Policy check.
        Gate::before(fn (User $user) => $user->hasRole(Role::SuperAdmin->value) ? true : null);

        $this->configureRateLimiters();
        $this->registerCacheObservers();
        $this->registerSlowQueryTelemetry();

        Event::listen(MessageSent::class, RecordMailDelivery::class);

        if (! $this->app->runningInConsole()) {
            $this->app->make(DynamicMailConfigurator::class)->apply();
        }

        Queue::before(function () {
            $this->app->make(DynamicMailConfigurator::class)->apply();
        });
    }

    private function configureTrustedProxies(): void
    {
        $trustedProxies = config('mitlance.trusted_proxies');
        if (! is_string($trustedProxies) || trim($trustedProxies) === '') {
            return;
        }

        $trimmed = trim($trustedProxies);
        $proxies = $trimmed === '*'
            ? '*'
            : array_values(array_filter(array_map('trim', explode(',', $trimmed))));

        if ($proxies !== []) {
            TrustProxies::at($proxies);
        }
    }

    private function configureRateLimiters(): void
    {
        RateLimiter::for('public-feedback', fn (Request $request) => Limit::perMinute(30)->by($request->ip() ?: 'anon'));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by($request->ip() ?: 'stripe'));

        RateLimiter::for('marketplace-browse', fn (Request $request) => Limit::perMinute(
            max(30, (int) config('mitlance.rate_limits.marketplace_browse', 120))
        )->by($this->rateLimitKey($request)));

        RateLimiter::for('marketplace-write', fn (Request $request) => Limit::perMinute(
            max(10, (int) config('mitlance.rate_limits.marketplace_write', 45))
        )->by($this->rateLimitKey($request)));

        RateLimiter::for('search-suggest', fn (Request $request) => Limit::perMinute(
            max(20, (int) config('mitlance.rate_limits.search_suggest', 90))
        )->by($this->rateLimitKey($request)));
    }

    private function rateLimitKey(Request $request): string
    {
        $user = $request->user();

        return $user ? 'u:'.$user->id : 'ip:'.($request->ip() ?: 'anon');
    }

    private function registerCacheObservers(): void
    {
        $models = [
            Category::class,
            Gig::class,
            GigPackage::class,
            GigMedia::class,
            ProjectJob::class,
            Contest::class,
            ContestBid::class,
            SellerProfile::class,
            Review::class,
            Order::class,
            CmsPage::class,
            CmsPost::class,
            KbArticle::class,
            DatabaseNotification::class,
            Message::class,
            ConversationParticipant::class,
            User::class,
        ];

        foreach ($models as $modelClass) {
            $modelClass::observe(MarketplaceCacheObserver::class);
        }
    }

    private function registerSlowQueryTelemetry(): void
    {
        if (! (bool) config('mitlance.performance.log_slow_queries', true) || $this->app->runningUnitTests()) {
            return;
        }

        $thresholdMs = max(50, (int) config('mitlance.performance.slow_query_ms', 500));

        DB::listen(function (QueryExecuted $query) use ($thresholdMs): void {
            if ($query->time < $thresholdMs) {
                return;
            }

            Log::channel('performance')->warning('Slow database query detected', [
                'connection' => $query->connectionName,
                'time_ms' => round($query->time, 2),
                'sql' => $query->sql,
            ]);
        });
    }
}
