<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Reverb\Contracts\ApplicationProvider;

class ReverbApplicationManagerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ApplicationProvider::class, ReverbDatabaseApplicationProvider::class);

    }

    public function boot(): void {}
}
