<?php

namespace Bhamner\RedisStreams\Benchmarks;

class SummarizeBenchmarkRun
{
    /**
     * @return array{run: string, path: string, commands_at_start: int|null, scenarios: list<array<string, mixed>>}
     */
    public function execute(string $directory): array
    {
        $scenarios = [];
        $missing = [];
        $order = $this->readJson($directory.'/order.json');
        $names = array_values(array_filter(
            $order,
            fn (mixed $name): bool => is_string($name) && $name !== '',
        ));

        if ($names === [] && is_dir($directory)) {
            $names = array_values(array_filter(
                scandir($directory) ?: [],
                fn (string $name): bool => $name !== '.' && $name !== '..' && is_dir($directory.'/'.$name),
            ));
        }

        foreach ($names as $name) {
            $scenario = $this->scenario($directory.'/'.$name);

            if ($scenario === null) {
                $missing[] = $name;

                continue;
            }

            $scenarios[] = $scenario;
        }

        $started = $this->readJson($directory.'/started.json');
        $target = $this->readJson($directory.'/target.json');
        $summary = [
            'run' => $directory,
            'provider' => isset($target['provider']) ? (string) $target['provider'] : null,
            'driver' => isset($target['driver']) ? (string) $target['driver'] : null,
            'client' => isset($target['client']) ? (string) $target['client'] : null,
            'host' => isset($target['host']) ? (string) $target['host'] : null,
            'port' => isset($target['port']) ? (int) $target['port'] : null,
            'scheme' => isset($target['scheme']) ? (string) $target['scheme'] : null,
            'commands_at_start' => isset($started['commands']) ? (int) $started['commands'] : null,
            'ping' => $this->readJson($directory.'/ping.json'),
            'missing' => $missing,
            'scenarios' => $scenarios,
        ];

        if (is_dir($directory)) {
            file_put_contents(
                $directory.'/summary.json',
                json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            );
            file_put_contents($directory.'/report.md', $this->markdown($summary));
        }

        $summary['path'] = $directory.'/report.md';

        return $summary;
    }

    /**
     * Reasons this run should fail a regression check.
     *
     * @param  array{missing?: list<string>, scenarios?: list<array<string, mixed>>}  $summary
     * @return list<string>
     */
    public function problems(array $summary): array
    {
        $problems = [];

        foreach ($summary['missing'] ?? [] as $name) {
            if (is_string($name) && $name !== '') {
                $problems[] = "{$name} produced no scenario result.";
            }
        }

        foreach ($summary['scenarios'] ?? [] as $scenario) {
            if (! is_array($scenario)) {
                continue;
            }

            $name = (string) ($scenario['name'] ?? 'scenario');
            $expected = (int) ($scenario['events'] ?? 0);
            $acknowledged = (int) ($scenario['acknowledged'] ?? 0);
            $workers = (int) ($scenario['workers'] ?? 0);
            $workersFound = (int) ($scenario['workers_found'] ?? 0);

            if (is_string($scenario['error'] ?? null) && $scenario['error'] !== '') {
                $problems[] = "{$name} stopped with an error: {$scenario['error']}";
            }

            if ($acknowledged !== $expected) {
                $problems[] = "{$name} acknowledged {$acknowledged} of {$expected} events.";
            }

            $deliveryFailures = (int) ($scenario['delivery_failures'] ?? 0);

            if ($deliveryFailures > 0) {
                $problems[] = "{$name} recorded {$deliveryFailures} ".$this->plural('failed delivery', 'failed deliveries', $deliveryFailures).'.';
            }

            $duplicates = (int) ($scenario['duplicates'] ?? 0);

            if ($duplicates > 0) {
                $problems[] = "{$name} recorded {$duplicates} ".$this->plural('duplicate delivery', 'duplicate deliveries', $duplicates).'.';
            }

            if ($workers > 0 && $workersFound !== $workers) {
                $problems[] = "{$name} recorded {$workersFound} of {$workers} worker result files.";
            }
        }

        return $problems;
    }

    private function plural(string $singular, string $plural, int $count): string
    {
        return $count === 1 ? $singular : $plural;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function scenario(string $directory): ?array
    {
        if (! is_file($directory.'/publish.json')) {
            return null;
        }

        $meta = $this->readJson($directory.'/meta.json');
        $published = $this->readJson($directory.'/publish.json');
        $publishSamples = is_array($published['samples'] ?? null) ? $published['samples'] : [];
        $workers = $this->workerFiles($directory.'/workers');

        $samples = [];
        $failureIds = [];
        $deliveryFailures = 0;
        $reportedDuplicates = 0;

        foreach ($workers as $worker) {
            $reportedDuplicates += (int) ($worker['duplicates'] ?? 0);

            foreach ($worker['failures'] ?? [] as $failure) {
                if (is_array($failure)) {
                    $deliveryFailures++;
                    $failureIds[] = (string) ($failure['id'] ?? '');
                }
            }

            foreach ($worker['samples'] ?? [] as $sample) {
                if (is_array($sample)) {
                    $samples[] = $sample;
                }
            }
        }

        $publishNs = [];
        $publishedAt = [];
        $publishedIds = [];

        foreach ($publishSamples as $sample) {
            if (! is_array($sample)) {
                continue;
            }

            $publishNs[] = (int) ($sample['publish_ns'] ?? 0);
            $publishedAt[] = (int) ($sample['published_at_ns'] ?? 0);
            $publishedIds[] = (string) ($sample['id'] ?? '');
        }

        $pickup = [];
        $handlerStart = [];
        $endToEnd = [];
        $ackedAt = [];
        $ackedIds = [];
        $redisIds = [];
        $notWaiting = 0;
        $returnedBeforeSettle = 0;

        foreach ($samples as $sample) {
            $publishedNs = (int) ($sample['published_at_ns'] ?? 0);
            $redisIds[] = (string) ($sample['redis_id'] ?? '');

            if ($sample['received_at_ns'] !== null) {
                $pickup[] = (int) $sample['received_at_ns'] - $publishedNs;
            }

            if ($sample['started_at_ns'] !== null) {
                $handlerStart[] = (int) $sample['started_at_ns'] - $publishedNs;
            }

            if ($sample['acked_at_ns'] !== null) {
                $acked = (int) $sample['acked_at_ns'];
                $endToEnd[] = $acked - $publishedNs;
                $ackedAt[] = $acked;
                $ackedIds[] = (string) ($sample['id'] ?? '');
            }

            if ($sample['blocked_ns'] !== null && (int) $sample['blocked_ns'] < 10_000_000) {
                $notWaiting++;
            }

            if ($sample['blocked_ns'] !== null && (int) $sample['blocked_ns'] < 100_000_000) {
                $returnedBeforeSettle++;
            }
        }

        $missing = array_values(array_diff($publishedIds, $ackedIds));
        $failed = count(array_unique(array_filter(
            array_merge($missing, $failureIds),
            fn (string $id): bool => $id !== '',
        )));
        $duplicates = max($reportedDuplicates, $this->extraDeliveries($redisIds));
        $throughput = null;

        if ($ackedAt !== [] && $publishedAt !== []) {
            $seconds = (max($ackedAt) - min($publishedAt)) / 1_000_000_000;

            if ($seconds > 0) {
                $throughput = round(count($ackedAt) / $seconds, 3);
            }
        }

        return [
            'name' => (string) ($meta['name'] ?? basename($directory)),
            'events' => (int) ($meta['events'] ?? count($publishSamples)),
            'workers' => (int) ($meta['workers'] ?? 0),
            'delay_us' => (int) ($meta['delay_us'] ?? 0),
            'pace' => (string) ($meta['pace'] ?? ''),
            'rate_per_second' => isset($meta['rate_per_second']) ? (int) $meta['rate_per_second'] : null,
            'commands' => isset($meta['commands']) ? (int) $meta['commands'] : null,
            'duration_seconds' => isset($meta['duration_seconds']) ? (float) $meta['duration_seconds'] : null,
            'error' => isset($meta['error']) ? (string) $meta['error'] : null,
            'throughput' => $throughput,
            'acknowledged' => count(array_unique(array_filter(
                $ackedIds,
                fn (string $id): bool => $id !== '',
            ))),
            'workers_found' => $this->workerFileCount($directory.'/workers'),
            'delivery_failures' => $deliveryFailures,
            'failed' => $failed,
            'duplicates' => $duplicates,
            'not_waiting' => $notWaiting,
            'returned_before_settle' => $returnedBeforeSettle,
            'metrics' => [
                'publish' => $this->metric($publishNs),
                'pickup' => $this->metric($pickup),
                'handler_start' => $this->metric($handlerStart),
                'end_to_end' => $this->metric($endToEnd),
            ],
        ];
    }

    /**
     * @param  list<int>  $values
     * @return array{min: float, max: float, mean: float, p50: float, p95: float, p99: float, count: int}|null
     */
    private function metric(array $values): ?array
    {
        if ($values === []) {
            return null;
        }

        return [
            'min' => $this->milliseconds(min($values)),
            'max' => $this->milliseconds(max($values)),
            'mean' => $this->milliseconds(array_sum($values) / count($values)),
            'p50' => $this->milliseconds($this->percentile($values, 0.50)),
            'p95' => $this->milliseconds($this->percentile($values, 0.95)),
            'p99' => $this->milliseconds($this->percentile($values, 0.99)),
            'count' => count($values),
        ];
    }

    /**
     * @param  list<int>  $values
     */
    private function percentile(array $values, float $p): float
    {
        sort($values, SORT_NUMERIC);

        $index = (int) ceil($p * count($values)) - 1;

        return (float) $values[max(0, $index)];
    }

    private function milliseconds(int|float $nanoseconds): float
    {
        return round($nanoseconds / 1_000_000, 3);
    }

    /**
     * @param  list<string>  $redisIds
     */
    private function extraDeliveries(array $redisIds): int
    {
        $extras = 0;

        foreach (array_count_values($redisIds) as $count) {
            if ($count > 1) {
                $extras += $count - 1;
            }
        }

        return $extras;
    }

    private function workerFileCount(string $directory): int
    {
        if (! is_dir($directory)) {
            return 0;
        }

        $count = 0;

        foreach (scandir($directory) ?: [] as $name) {
            if (str_ends_with($name, '.json')) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function workerFiles(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $workers = [];

        foreach (scandir($directory) ?: [] as $name) {
            if (! str_ends_with($name, '.json')) {
                continue;
            }

            $workers[] = $this->readJson($directory.'/'.$name);
        }

        return $workers;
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

    /**
     * @param  array{run: string, provider: string|null, driver: string|null, client: string|null, host: string|null, port: int|null, scheme: string|null, commands_at_start: int|null, ping: array<string, mixed>, scenarios: list<array<string, mixed>>}  $summary
     */
    private function markdown(array $summary): string
    {
        $provider = $summary['provider'] ?? null;
        $driver = $summary['driver'] ?? null;
        $title = 'Redis stream benchmark';

        if (is_string($provider) && $provider !== '' && is_string($driver) && $driver !== '') {
            $title .= ': '.$provider.' + '.$driver;
        }

        $lines = [
            '# '.$title,
            '',
            'The suite index is [../report.md](../report.md).',
            '',
        ];

        if (is_string($provider) && $provider !== '' && is_string($summary['host'] ?? null) && $summary['host'] !== '') {
            $scheme = ($summary['scheme'] ?? '') === 'tls' ? 'TLS' : 'TCP';
            $lines[] = '| | |';
            $lines[] = '| --- | --- |';
            $lines[] = '| Provider | '.$provider.' |';
            $lines[] = '| Driver | '.$driver.' (`'.$summary['client'].'`) |';
            $lines[] = '| Host | '.$summary['host'].':'.$summary['port'].' |';
            $lines[] = '| Scheme | '.$scheme.' |';
            $lines[] = '';
        }

        $lines[] = 'Latencies are milliseconds, measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command. Percentiles use nearest-rank (`ceil`). Throughput is acknowledged events divided by seconds from the first publish timestamp to the last acknowledgement. Both processes used `hrtime(true)` on this machine.';
        $lines[] = '';
        $lines[] = 'Handler-start includes the worker delivery-count lookup that runs before `handle()`. A batch of 10 is handled one entry at a time, so a handler sleep stacks inside the batch until more workers share it.';
        $lines[] = '';

        if ($summary['scenarios'] === []) {
            $lines[] = 'No scenarios were recorded.';
            $lines[] = '';
        }

        foreach ($summary['scenarios'] as $scenario) {
            $lines[] = '## '.$scenario['name'];
            $lines[] = '';
            $lines[] = '- Events: '.$scenario['events'];
            $lines[] = '- Workers: '.$scenario['workers'];
            $lines[] = '- Handler delay: '.((int) $scenario['delay_us'] / 1000).' ms';
            $lines[] = '- Pace: '.$scenario['pace'].($scenario['rate_per_second'] !== null ? ' at '.$scenario['rate_per_second'].' events/sec' : '');
            $lines[] = '- Throughput: '.($scenario['throughput'] === null ? 'n/a' : $scenario['throughput'].' events/sec');
            $lines[] = '- Failed: '.$scenario['failed'];
            $lines[] = '- Duplicates: '.$scenario['duplicates'];
            $lines[] = '- Reads under 10 ms: '.$scenario['not_waiting'];
            $lines[] = '- Reads that returned before the 100 ms idle settle: '.$scenario['returned_before_settle'];
            $lines[] = '- Commands observed: '.($scenario['commands'] === null ? 'n/a' : $scenario['commands']);

            if ($scenario['error'] !== null) {
                $lines[] = '- Error: '.$scenario['error'];
            }

            $lines[] = '';
            $lines[] = '| Metric | Min | Mean | p50 | p95 | p99 | Max |';
            $lines[] = '| --- | ---: | ---: | ---: | ---: | ---: | ---: |';

            foreach (['publish' => 'Publish', 'pickup' => 'Pickup', 'handler_start' => 'Handler-start', 'end_to_end' => 'End-to-end'] as $key => $label) {
                $metric = $scenario['metrics'][$key] ?? null;

                if (! is_array($metric)) {
                    $lines[] = '| '.$label.' | | | | | | |';

                    continue;
                }

                $lines[] = '| '.$label.' | '.$metric['min'].' | '.$metric['mean'].' | '.$metric['p50'].' | '.$metric['p95'].' | '.$metric['p99'].' | '.$metric['max'].' |';
            }

            $lines[] = '';
        }

        $lines = array_merge($lines, $this->pingLines($summary['ping'] ?? []));

        $notes = $summary['run'].'/notes.md';

        if (is_file($notes)) {
            $lines[] = trim((string) file_get_contents($notes));
            $lines[] = '';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $ping
     * @return list<string>
     */
    private function pingLines(array $ping): array
    {
        if ($ping === [] || ! isset($ping['p50'])) {
            return [
                '## Redis PING',
                '',
                'No PING sample was recorded for this run.',
                '',
            ];
        }

        $cold = isset($ping['cold_ms']) ? (string) $ping['cold_ms'] : '';

        return [
            '## Redis PING',
            '',
            'Independent of the stream package, on this same host and driver. '.($ping['count'] ?? 0).' sequential `PING` commands after '.($ping['warmup'] ?? 0).' warmup commands. The first command includes connection setup and is separate from the steady-state row. Milliseconds, nearest-rank percentiles.',
            '',
            '| | Min | Mean | p50 | p95 | p99 | Max |',
            '| --- | ---: | ---: | ---: | ---: | ---: | ---: |',
            '| PING, steady state | '.$ping['min'].' | '.$ping['mean'].' | '.$ping['p50'].' | '.$ping['p95'].' | '.$ping['p99'].' | '.$ping['max'].' |',
            '| First PING, including connection setup | '.$cold.' | | | | | |',
            '',
        ];
    }
}
