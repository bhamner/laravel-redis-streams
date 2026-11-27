<?php

namespace Bhamner\RedisStreams;

use Bhamner\RedisStreams\Console\WorkCommand;
use Bhamner\RedisStreams\Redis\StreamsClientFactory;
use Illuminate\Support\ServiceProvider;

class RedisStreamsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/redis-streams.php', 'redis-streams');

        $this->app->singleton(StreamsClientFactory::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/redis-streams.php' => config_path('redis-streams.php'),
            ], 'redis-streams-config');
        }

        // A web request can call this command through Artisan after providers
        // boot. Registering it only for a console process leaves that call
        // unable to find redis-streams:work.
        $this->commands([
            WorkCommand::class,
        ]);
    }
}
