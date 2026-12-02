<?php

namespace Bhamner\RedisStreams\Benchmarks;

use Illuminate\Support\Facades\Redis;

class MeasureRedisPing
{
    /**
     * Steady-state PING latencies on the default Redis connection.
     * The first command in the process is reported separately because it includes connection setup.
     *
     * @return array{cold_ms: float, warmup: int, count: int, min: float, max: float, mean: float, p50: float, p95: float, p99: float}
     */
    public function execute(int $samples = 1000, int $warmup = 20): array
    {
        $connection = Redis::connection();
        $coldStartedAt = (int) hrtime(true);
        $connection->ping();
        $coldNs = (int) hrtime(true) - $coldStartedAt;

        for ($index = 0; $index < $warmup; $index++) {
            $connection->ping();
        }

        $nanoseconds = [];

        for ($index = 0; $index < $samples; $index++) {
            $startedAt = (int) hrtime(true);
            $connection->ping();
            $nanoseconds[] = (int) hrtime(true) - $startedAt;
        }

        $summary = $this->summarize($nanoseconds);
        $summary['cold_ms'] = round($coldNs / 1_000_000, 3);
        $summary['warmup'] = $warmup;

        return $summary;
    }

    /**
     * @param  list<int>  $nanoseconds
     * @return array{cold_ms: float, warmup: int, count: int, min: float, max: float, mean: float, p50: float, p95: float, p99: float}
     */
    public function summarize(array $nanoseconds): array
    {
        return [
            'cold_ms' => 0.0,
            'warmup' => 0,
            'count' => count($nanoseconds),
            'min' => $this->milliseconds(min($nanoseconds)),
            'max' => $this->milliseconds(max($nanoseconds)),
            'mean' => $this->milliseconds(array_sum($nanoseconds) / count($nanoseconds)),
            'p50' => $this->milliseconds($this->percentile($nanoseconds, 0.50)),
            'p95' => $this->milliseconds($this->percentile($nanoseconds, 0.95)),
            'p99' => $this->milliseconds($this->percentile($nanoseconds, 0.99)),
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
}
