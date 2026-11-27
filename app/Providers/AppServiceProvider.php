<?php

namespace App\Providers;

use App\Services\Assistant\NullPhraser;
use App\Services\Assistant\Phraser;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CurrentBusiness::class);
        $this->app->bind(Phraser::class, fn () => new NullPhraser);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
