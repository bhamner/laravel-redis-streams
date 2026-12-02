<?php

namespace Bhamner\RedisStreams\Benchmarks;

class ResolveRedisBenchmarkTarget
{
    /**
     * The provider, driver, and host of the Redis connection this process will use.
     * The result has no password and no connection URL.
     *
     * @return array{slug: string, provider: string, client: string, driver: string, host: string, port: int, scheme: string}
     */
    public function execute(): array
    {
        $connection = $this->connectionIdentity();
        $match = $this->match($connection);

        return [
            'slug' => $match['slug'] ?? '',
            'provider' => $match['provider'] ?? 'Redis',
            'client' => $connection['client'],
            'driver' => $this->driverLabel($connection['client']),
            'host' => $connection['host'],
            'port' => $connection['port'],
            'scheme' => $connection['scheme'],
        ];
    }

    /**
     * @return array{client: string, host: string, port: int, scheme: string}
     */
    private function connectionIdentity(): array
    {
        $client = (string) config('database.redis.client');
        $default = config('database.redis.default');
        $default = is_array($default) ? $default : [];
        $url = $default['url'] ?? null;

        if (is_string($url) && $url !== '') {
            $parts = parse_url($url);
            $scheme = ($parts['scheme'] ?? '') === 'rediss' ? 'tls' : 'tcp';

            return [
                'client' => $client,
                'host' => (string) ($parts['host'] ?? ''),
                'port' => (int) ($parts['port'] ?? 6379),
                'scheme' => $scheme,
            ];
        }

        $scheme = (string) ($default['scheme'] ?? 'tcp');

        return [
            'client' => $client,
            'host' => (string) ($default['host'] ?? ''),
            'port' => (int) ($default['port'] ?? 6379),
            'scheme' => $scheme === 'tls' ? 'tls' : 'tcp',
        ];
    }

    /**
     * @param  array{client: string, host: string, port: int, scheme: string}  $connection
     * @return array{slug: string, provider: string}|null
     */
    private function match(array $connection): ?array
    {
        $targets = config('benchmark.targets');

        if (! is_array($targets)) {
            return null;
        }

        foreach ($targets as $slug => $target) {
            if (! is_string($slug) || ! is_array($target)) {
                continue;
            }

            $host = (string) ($target['host'] ?? '');

            if ($host === '' || $host !== $connection['host']) {
                continue;
            }

            if ((string) ($target['client'] ?? '') !== $connection['client']) {
                continue;
            }

            return [
                'slug' => $slug,
                'provider' => (string) ($target['provider'] ?? 'Redis'),
            ];
        }

        return null;
    }

    private function driverLabel(string $client): string
    {
        return match ($client) {
            'predis' => 'Predis',
            'phpredis' => 'PhpRedis',
            default => $client,
        };
    }
}
