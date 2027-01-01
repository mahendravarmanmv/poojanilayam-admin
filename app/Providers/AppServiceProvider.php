<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Short pauses of the live database should not break a page.
        $this->app->bind('db.connector.mysql', \App\Database\RetryingMySqlConnector::class);

        // One set of "waiting for you" numbers per page, shared by the menu, the bell and the dashboard.
        $this->app->scoped(\App\Services\Admin\Attention::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The admin is styled with Bootstrap 5 only; Laravel's default pagination
        // markup is Tailwind and renders as huge unstyled arrows without it.
        Paginator::useBootstrapFive();
    }
}
