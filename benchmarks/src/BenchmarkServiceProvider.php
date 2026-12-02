<?php

namespace Bhamner\RedisStreams\Benchmarks;

use Illuminate\Support\ServiceProvider;

class BenchmarkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/targets.php', 'benchmark');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                RedisStreamBenchmarkCommand::class,
                RedisStreamBenchmarkWorkCommand::class,
            ]);
        }
    }
}
