<?php

namespace App\Providers;

use App\Services\Realtime;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Realtime::class);
    }

    public function boot(): void
    {
        //
    }
}
