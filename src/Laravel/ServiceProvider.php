<?php

namespace Wevitos\Laravel;

use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use Wevitos\Wevitos;

class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Wevitos::class, function () {
            return Wevitos::init([
                'apiKey' => config('services.wevitos.api_key', ''),
                'environment' => config('app.env', 'production'),
                'release' => config('services.wevitos.release', ''),
            ]);
        });
    }

    public function boot(): void
    {
        // Ensure client is initialized
        $this->app->make(Wevitos::class);
    }
}
