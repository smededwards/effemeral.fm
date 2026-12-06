<?php

namespace App\Providers;

use App\Console\ImportProgress;
use Illuminate\Support\ServiceProvider;

/**
 * Registers application-wide services and framework configuration.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    /**
     * Register application services.
     */
    public function register(): void
    {
        $this->app->singleton(ImportProgress::class);
    }

    /**
     * Bootstrap any application services.
     */
    /**
     * Configure framework defaults used by the application.
     */
    public function boot(): void
    {
        //
    }
}
