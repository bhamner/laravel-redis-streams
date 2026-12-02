<?php

namespace Bhamner\RedisStreams\Benchmarks;

class WriteRedisBenchmarkIndex
{
    /**
     * Write the suite index that lists every provider and driver.
     */
    public function execute(?string $directory = null): string
    {
        $directory ??= dirname(__DIR__).'/results';

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $lines = [
            '# Redis stream benchmarks',
            '',
            'Each provider and driver has its own report, named for that combination. This page is the set. A run records the host and driver it actually used.',
            '',
            'Run one combination with `vendor/bin/testbench redis-streams:benchmark --target=<name>`.',
            '',
            '| Provider | Driver | Host | Status | Report |',
            '| --- | --- | --- | --- | --- |',
        ];

        $targets = config('benchmark.targets');
        $targets = is_array($targets) ? $targets : [];

        foreach ($targets as $slug => $target) {
            if (! is_string($slug) || ! is_array($target)) {
                continue;
            }

            $recorded = $this->readJson($directory.'/'.$slug.'/target.json');
            $completed = $this->isCompleted($directory.'/'.$slug);
            $host = $this->host($target, $recorded);
            $report = $completed ? '['.$slug.']('.$slug.'/report.md)' : $slug;

            $lines[] = '| '.(string) ($target['provider'] ?? '').' | '.$this->driverLabel((string) ($target['client'] ?? '')).' | '.$host.' | '.($completed ? 'Completed' : 'Pending').' | '.$report.' |';
        }

        $lines[] = '';
        $lines[] = 'Local Redis uses `127.0.0.1:6379` for both Predis and PhpRedis. ElastiCache stays pending until `ELASTICACHE_REDIS_HOST` is set, then the same two drivers run with `--target=elasticache-predis` and `--target=elasticache-phpredis`. This index records the host that was used. Remove that host before publishing a report.';
        $lines[] = '';

        $path = $directory.'/report.md';
        file_put_contents($path, implode("\n", $lines));

        return $path;
    }

    /**
     * @param  array<string, mixed>  $target
     * @param  array<string, mixed>  $recorded
     */
    private function host(array $target, array $recorded): string
    {
        $host = (string) ($recorded['host'] ?? $target['host'] ?? '');

        if ($host === '') {
            return 'Not configured';
        }

        $port = (int) ($recorded['port'] ?? $target['port'] ?? 6379);
        $scheme = (string) ($recorded['scheme'] ?? $target['scheme'] ?? 'tcp');

        return $host.':'.$port.' ('.$this->schemeLabel($scheme).')';
    }

    private function isCompleted(string $directory): bool
    {
        $summary = $this->readJson($directory.'/summary.json');

        return is_file($directory.'/report.md') && ($summary['scenarios'] ?? []) !== [];
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function driverLabel(string $client): string
    {
        return match ($client) {
            'predis' => 'Predis',
            'phpredis' => 'PhpRedis',
            default => $client,
        };
    }

    private function schemeLabel(string $scheme): string
    {
        return match ($scheme) {
            'tls', 'rediss' => 'TLS',
            default => 'TCP',
        };
    }
}
