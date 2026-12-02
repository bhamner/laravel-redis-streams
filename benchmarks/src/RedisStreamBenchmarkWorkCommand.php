<?php

namespace Bhamner\RedisStreams\Benchmarks;

use Illuminate\Console\Command;

class RedisStreamBenchmarkWorkCommand extends Command
{
    protected $signature = 'redis-streams:benchmark-work {--consumer=worker-1}';

    protected $description = 'Consume benchmark events until the stop file appears';

    public function handle(BenchmarkConsumer $consumer): int
    {
        $this->applyScheme();

        $name = $this->option('consumer');

        if (is_string($name) && $name !== '') {
            $consumer->as($name);
        }

        $stop = getenv('BENCHMARK_STOP');
        $stop = is_string($stop) ? $stop : '';

        while ($stop === '' || ! is_file($stop)) {
            $consumer->once();
        }

        $consumer->flush();

        return self::SUCCESS;
    }

    /**
     * Testbench's Redis config has no scheme. Workers inherit REDIS_SCHEME
     * from the parent process and apply it before the blocking read.
     */
    private function applyScheme(): void
    {
        $scheme = getenv('REDIS_SCHEME');

        if (! is_string($scheme) || $scheme === '') {
            return;
        }

        config([
            'database.redis.default.scheme' => $scheme,
            'database.redis.default.read_timeout' => 10,
            'database.redis.default.read_write_timeout' => 10,
            'database.redis.cache.scheme' => $scheme,
            'database.redis.cache.read_timeout' => 10,
            'database.redis.cache.read_write_timeout' => 10,
        ]);
    }
}
