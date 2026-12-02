<?php

namespace Bhamner\RedisStreams\Benchmarks;

use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;

class ApplyRedisBenchmarkTarget
{
    /**
     * Point this process, and worker processes it starts, at one catalog target.
     */
    public function execute(string $slug): void
    {
        $targets = config('benchmark.targets');
        $target = is_array($targets) ? ($targets[$slug] ?? null) : null;

        if (! is_array($target)) {
            $known = is_array($targets) ? implode(', ', array_keys($targets)) : '';

            throw new InvalidArgumentException('Unknown benchmark target ['.$slug.']. Expected one of: '.$known.'.');
        }

        $host = $target['host'] ?? null;
        $url = $target['url'] ?? null;
        $host = is_string($host) ? $host : '';
        $url = is_string($url) && $url !== '' ? $url : null;

        if ($host === '' && $url === null) {
            throw new InvalidArgumentException($target['provider'].' is not configured. Set its host before running '.$slug.'.');
        }

        $client = (string) $target['client'];

        if ($client === 'phpredis' && ! extension_loaded('redis')) {
            throw new InvalidArgumentException('The PhpRedis extension is not loaded, so '.$slug.' cannot run.');
        }

        $connection = [
            'url' => $url,
            'host' => $host,
            'username' => $target['username'] ?? null,
            'password' => $target['password'] ?? null,
            'port' => (string) ($target['port'] ?? 6379),
            'database' => (string) config('database.redis.default.database', '0'),
            'scheme' => (string) ($target['scheme'] ?? 'tcp'),
            'timeout' => config('database.redis.default.timeout') ?? 10,
            'read_timeout' => config('database.redis.default.read_timeout') ?? 10,
            'read_write_timeout' => config('database.redis.default.read_write_timeout') ?? 10,
            'max_retries' => config('database.redis.default.max_retries', 3),
            'backoff_algorithm' => config('database.redis.default.backoff_algorithm', 'decorrelated_jitter'),
            'backoff_base' => config('database.redis.default.backoff_base', 100),
            'backoff_cap' => config('database.redis.default.backoff_cap', 1000),
        ];

        config([
            'database.redis.client' => $client,
            'database.redis.default' => $connection,
            'database.redis.cache' => $connection,
        ]);

        $this->publishEnvironment($client, $connection);
        app()->forgetInstance('redis');
        app()->forgetInstance('redis.connection');
        Redis::clearResolvedInstances();
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function publishEnvironment(string $client, array $connection): void
    {
        $values = [
            'REDIS_CLIENT' => $client,
            'REDIS_HOST' => (string) ($connection['host'] ?? ''),
            'REDIS_PORT' => (string) ($connection['port'] ?? '6379'),
            'REDIS_USERNAME' => (string) ($connection['username'] ?? ''),
            'REDIS_PASSWORD' => (string) ($connection['password'] ?? ''),
            'REDIS_URL' => (string) ($connection['url'] ?? ''),
            'REDIS_SCHEME' => (string) ($connection['scheme'] ?? 'tcp'),
        ];

        foreach ($values as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
