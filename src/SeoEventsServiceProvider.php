<?php

declare(strict_types=1);

namespace Sve1lov\SeoEvents;

use Illuminate\Support\ServiceProvider;

final class SeoEventsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EventStore::class, fn ($app) => new EventStore($app['db']->connection()));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([RollupCommand::class]);
        }
    }
}
