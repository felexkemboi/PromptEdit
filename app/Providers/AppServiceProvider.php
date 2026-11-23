<?php

namespace App\Providers;

use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\WebhookVerifier;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            PixelforgeClient::class,
            fn () => PixelforgeClient::fromConfig()
        );

        $this->app->bind(
            WebhookVerifier::class,
            fn () => WebhookVerifier::fromConfig()
        );
    }

    public function boot(): void
    {
    }
}
