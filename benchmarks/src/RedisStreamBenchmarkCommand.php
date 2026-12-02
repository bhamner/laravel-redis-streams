<?php

namespace Bhamner\RedisStreams\Benchmarks;

use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class RedisStreamBenchmarkCommand extends Command
{
    protected $signature = 'redis-streams:benchmark
        {--scenario= : Run one scenario instead of the full matrix}
        {--run= : Directory name under benchmarks/results}
        {--target= : Provider and driver slug, such as local-predis or upstash-predis}
        {--ping : Measure steady-state PING latency and skip the stream matrix}';

    protected $description = 'Benchmark Redis stream publish, pickup, handler, and acknowledgement latency';

    public function handle(
        RunRedisStreamBenchmark $benchmark,
        SummarizeBenchmarkRun $summarize,
        MeasureRedisPing $ping,
        ResolveRedisBenchmarkTarget $resolve,
        ApplyRedisBenchmarkTarget $apply,
        WriteRedisBenchmarkIndex $index,
    ): int {
        $target = $this->option('target');
        $target = is_string($target) && $target !== '' ? $target : null;

        if ($target !== null) {
            try {
                $apply->execute($target);
            } catch (InvalidArgumentException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }

        $identity = $resolve->execute();
        $run = $this->option('run');
        $run = is_string($run) && $run !== '' ? $run : ($target ?? now()->format('Ymd-His'));
        $scenario = $this->option('scenario');
        $scenario = is_string($scenario) && $scenario !== '' ? $scenario : null;
        $directory = dirname(__DIR__).'/results/'.$run;
        $scheme = $identity['scheme'] === 'tls' ? 'TLS' : 'TCP';

        $this->line($identity['provider'].' + '.$identity['driver'].' at '.$identity['host'].':'.$identity['port'].' ('.$scheme.')');

        try {
            $benchmark->claimDirectory($directory);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        try {
            file_put_contents(
                $directory.'/target.json',
                json_encode($identity, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            );

            if ($this->option('ping')) {
                $result = $ping->execute();

                file_put_contents(
                    $directory.'/ping.json',
                    json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
                );

                $this->line("PING cold (includes connection setup): {$result['cold_ms']} ms");
                $this->line("PING steady state, n={$result['count']} after {$result['warmup']} warmup commands");
                $this->line("min {$result['min']}  mean {$result['mean']}  p50 {$result['p50']}  p95 {$result['p95']}  p99 {$result['p99']}  max {$result['max']} ms");

                $summary = $summarize->execute($directory);
                $index->execute();
                $this->info('Report: '.$summary['path']);

                return self::SUCCESS;
            }

            $failed = false;

            try {
                $benchmark->execute($directory, $scenario, function (string $message): void {
                    $this->line($message);
                });
            } catch (Throwable $exception) {
                $failed = true;
                $this->error($exception->getMessage());
            }

            $summary = $summarize->execute($directory);
            $index->execute();
            $problems = $summarize->problems($summary);

            foreach ($problems as $problem) {
                $this->error($problem);
            }

            $this->info('Report: '.$summary['path']);

            return ($failed || $problems !== []) ? self::FAILURE : self::SUCCESS;
        } finally {
            $benchmark->releaseDirectory();
        }
    }
}
