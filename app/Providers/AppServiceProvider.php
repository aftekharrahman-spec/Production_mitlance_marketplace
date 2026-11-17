<?php

namespace App\Providers;

use App\Enums\Role;
use App\Listeners\RecordMailDelivery;
use App\Models\User;
use App\Services\Mail\DynamicMailConfigurator;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DynamicMailConfigurator::class);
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

        // Super Admin implicitly passes every Gate/Policy check.
        Gate::before(fn (User $user) => $user->hasRole(Role::SuperAdmin->value) ? true : null);

        RateLimiter::for('public-feedback', fn (Request $request) => Limit::perMinute(30)->by($request->ip() ?: 'anon'));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by($request->ip() ?: 'stripe'));

        Event::listen(MessageSent::class, RecordMailDelivery::class);

        if (! $this->app->runningInConsole()) {
            $this->app->make(DynamicMailConfigurator::class)->apply();
        }

        Queue::before(function () {
            $this->app->make(DynamicMailConfigurator::class)->apply();
        });
    }
}
