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
        //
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
