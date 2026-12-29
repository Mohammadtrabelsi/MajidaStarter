<?php

namespace App\Providers;

use App\Listeners\ReportFailedJob;
use App\Models\Post;
use App\Observers\CrudNotificationObserver;
use App\Observers\IncompleteDataObserver;
use App\Observers\PostSitemapObserver;
use App\Services\StructuredDataService;
use App\Support\DataQuality\IncompleteDataAlerts;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped so that the observer and the importer share one batch.
        $this->app->scoped(IncompleteDataAlerts::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurePasswordRules();
        $this->configureRateLimiting();
        $this->registerCrudNotifications();
        $this->registerIncompleteDataAlerts();
        $this->registerStructuredData();

        Event::listen(JobFailed::class, ReportFailedJob::class);

        // Keeps sitemap.xml fresh between scheduled runs (see config/sitemap.php).
        Post::observe(PostSitemapObserver::class);
    }

    /**
     * Register the generic CRUD notification observer against every model
     * declared in config/crud_notifications.php. Adding a resource to that
     * config is all it takes to start notifying — no per-model wiring here.
     */
    /**
     * JSON-LD for the public pages that have no controller of their own
     * (the blog pages get theirs from BlogController).
     */
    private function registerStructuredData(): void
    {
        View::composer('welcome', fn ($view) => $view->with(
            'structuredData', app(StructuredDataService::class)->forHome(),
        ));

        View::composer('about', fn ($view) => $view->with(
            'structuredData', app(StructuredDataService::class)->forPage([__('marketing.about') => route('about')]),
        ));

        View::composer('docs', fn ($view) => $view->with(
            'structuredData', app(StructuredDataService::class)->forPage([__('marketing.docs') => route('docs')]),
        ));
    }

    private function registerCrudNotifications(): void
    {
        if (! config('crud_notifications.enabled', true)) {
            return;
        }

        /** @var array<class-string<Model>, mixed> $models */
        $models = (array) config('crud_notifications.models', []);

        foreach (array_keys($models) as $model) {
            $model::observe(CrudNotificationObserver::class);
        }
    }

    /**
     * Alerts on records saved with missing data (config/data_quality.php).
     */
    private function registerIncompleteDataAlerts(): void
    {
        foreach ((array) config('data_quality.models', []) as $definition) {
            $definition['model']::observe(IncompleteDataObserver::class);
        }
    }

    /**
     * A single, centrally-tunable password policy used by every validation
     * rule in the app. Kept lenient in local/testing so factories and tests
     * stay fast, and hardened in production with complexity + breach checks.
     */
    private function configurePasswordRules(): void
    {
        Password::defaults(function () {
            $rule = Password::min(8);

            return $this->app->isProduction()
                ? $rule->mixedCase()->numbers()->uncompromised()
                : $rule;
        });
    }

    /**
     * Named rate limiter guarding the stateless API auth endpoints against
     * credential stuffing / enumeration, keyed by email + client IP.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth', function (Request $request) {
            $key = mb_strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(6)->by($key);
        });

        // Authenticated API traffic: per user (or token), falling back to IP.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Public blog listing / search: cheap to hit, so cap scraping per IP.
        RateLimiter::for('blog', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));
    }
}
