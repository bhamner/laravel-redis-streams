<?php

namespace Bhamner\RedisStreams\Tests;

use Bhamner\RedisStreams\Benchmarks\RunRedisStreamBenchmark;
use Bhamner\RedisStreams\Benchmarks\SummarizeBenchmarkRun;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Throwable;

class BenchmarkRunTest extends TestCase
{
    public function test_one_run_uses_the_same_stream_id_for_every_scenario(): void
    {
        $runner = new RunRedisStreamBenchmark;
        $this->setRunId($runner, 'abc123');

        $this->assertSame('benchmark:abc123:events:idle', $this->streamName($runner, 'idle'));
        $this->assertSame('benchmark:abc123:events:burst', $this->streamName($runner, 'burst'));
    }

    public function test_separate_runs_use_different_stream_ids(): void
    {
        $first = new RunRedisStreamBenchmark;
        $second = new RunRedisStreamBenchmark;
        $this->setRunId($first, 'run-a');
        $this->setRunId($second, 'run-b');

        $this->assertNotSame(
            $this->streamName($first, 'idle'),
            $this->streamName($second, 'idle'),
        );
    }

    public function test_cleanup_rethrows_an_unexpected_redis_error(): void
    {
        $redis = new RuntimeException('connection reset');

        try {
            $this->cleanupFailure(new RunRedisStreamBenchmark, $redis);
            $this->fail('The cleanup error was swallowed.');
        } catch (Throwable $exception) {
            $this->assertSame($redis, $exception);
        }
    }

    public function test_cleanup_reports_an_upstash_quota_error(): void
    {
        $redis = new RuntimeException('ERR max requests limit exceeded');

        try {
            $this->cleanupFailure(new RunRedisStreamBenchmark, $redis);
            $this->fail('The quota error was swallowed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Upstash reached its monthly command limit.', $exception->getMessage());
            $this->assertSame($redis, $exception->getPrevious());
        }
    }

    public function test_a_complete_scenario_has_no_problems(): void
    {
        $directory = $this->scenarioDirectory('idle', events: 1, workers: 1, acknowledged: true);

        $summary = (new SummarizeBenchmarkRun)->execute($directory);
        $this->removeDirectory($directory);

        $this->assertSame([], (new SummarizeBenchmarkRun)->problems($summary));
    }

    public function test_problems_include_missing_acknowledgments_failures_duplicates_workers_and_errors(): void
    {
        $summarize = new SummarizeBenchmarkRun;

        $problems = $summarize->problems([
            'missing' => ['burst'],
            'scenarios' => [
                $this->scenario('idle', events: 2, acknowledged: 1, workers: 1, workersFound: 1),
                $this->scenario('probe', events: 1, acknowledged: 1, workers: 1, workersFound: 1, deliveryFailures: 1),
                $this->scenario('scale-2', events: 1, acknowledged: 1, workers: 2, workersFound: 1, duplicates: 1),
                $this->scenario('slow-50ms', events: 1, acknowledged: 1, workers: 1, workersFound: 1, error: 'worker exited'),
            ],
        ]);

        $this->assertSame([
            'burst produced no scenario result.',
            'idle acknowledged 1 of 2 events.',
            'probe recorded 1 failed delivery.',
            'scale-2 recorded 1 duplicate delivery.',
            'scale-2 recorded 1 of 2 worker result files.',
            'slow-50ms stopped with an error: worker exited',
        ], $problems);
    }

    public function test_a_second_run_cannot_write_a_locked_results_directory(): void
    {
        $directory = $this->emptyDirectory();
        $this->writeMarker($directory, 'probe', 'previous-probe');
        $holder = new RunRedisStreamBenchmark;
        $holder->claimDirectory($directory);

        try {
            (new RunRedisStreamBenchmark)->execute($directory, 'probe');
            $this->fail('A second run took the locked results directory.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Another benchmark is already writing to '.$directory.'.', $exception->getMessage());
        }

        $this->assertSame('previous-probe', $this->marker($directory, 'probe'));

        $holder->releaseDirectory();
        $next = new RunRedisStreamBenchmark;
        $next->claimDirectory($directory);
        $next->releaseDirectory();
        $this->removeDirectory($directory);
    }

    public function test_a_failed_run_releases_the_results_directory(): void
    {
        $directory = $this->emptyDirectory();
        $this->writeMarker($directory, 'idle', 'keep-idle');
        $runner = new RunRedisStreamBenchmark;

        try {
            $runner->execute($directory, 'not-a-scenario');
            $this->fail('An unknown scenario was accepted.');
        } catch (InvalidArgumentException) {
            $next = new RunRedisStreamBenchmark;
            $next->claimDirectory($directory);
            $next->releaseDirectory();
        }

        $this->assertSame('keep-idle', $this->marker($directory, 'idle'));
        $this->removeDirectory($directory);
    }

    public function test_an_incomplete_run_drops_stale_results_for_scenarios_it_selected(): void
    {
        $directory = $this->emptyDirectory();
        $this->writeMarker($directory, 'probe', 'stale-probe');
        $this->writeMarker($directory, 'burst', 'stale-burst');
        $runner = new RunRedisStreamBenchmark;
        $scenarios = $this->selected($runner, null);
        $this->resetSelectedScenarios($runner, $directory, $scenarios);
        file_put_contents($directory.'/order.json', json_encode(array_column($scenarios, 'name')));
        $this->writeMarker($directory, 'probe', 'current-probe');

        $summary = (new SummarizeBenchmarkRun)->execute($directory);
        $included = array_map(
            fn (array $scenario): string => (string) $scenario['name'],
            $summary['scenarios'],
        );
        $this->removeDirectory($directory);

        $this->assertContains('probe', $included);
        $this->assertNotContains('burst', $included);
        $this->assertContains('burst', $summary['missing']);
    }

    public function test_a_single_scenario_run_keeps_unselected_results(): void
    {
        $directory = $this->emptyDirectory();
        $this->writeMarker($directory, 'probe', 'stale-probe');
        $this->writeMarker($directory, 'idle', 'keep-idle');
        $runner = new RunRedisStreamBenchmark;
        $this->resetSelectedScenarios($runner, $directory, $this->selected($runner, 'probe'));

        $this->assertFileDoesNotExist($directory.'/probe/publish.json');
        $this->assertSame('keep-idle', $this->marker($directory, 'idle'));
        $this->removeDirectory($directory);
    }

    public function test_a_scenario_without_a_worker_file_is_a_problem(): void
    {
        $directory = $this->scenarioDirectory('idle', events: 1, workers: 1, acknowledged: true, writeWorker: false);
        file_put_contents($directory.'/order.json', json_encode(['idle', 'burst']));

        $summary = (new SummarizeBenchmarkRun)->execute($directory);
        $problems = (new SummarizeBenchmarkRun)->problems($summary);
        $this->removeDirectory($directory);

        $this->assertContains('idle recorded 0 of 1 worker result files.', $problems);
        $this->assertContains('burst produced no scenario result.', $problems);
    }

    /**
     * @return array<string, mixed>
     */
    private function scenario(
        string $name,
        int $events,
        int $acknowledged,
        int $workers,
        int $workersFound,
        int $deliveryFailures = 0,
        int $duplicates = 0,
        ?string $error = null,
    ): array {
        return [
            'name' => $name,
            'events' => $events,
            'acknowledged' => $acknowledged,
            'workers' => $workers,
            'workers_found' => $workersFound,
            'delivery_failures' => $deliveryFailures,
            'duplicates' => $duplicates,
            'error' => $error,
        ];
    }

    private function scenarioDirectory(string $name, int $events, int $workers, bool $acknowledged, bool $writeWorker = true): string
    {
        $directory = sys_get_temp_dir().'/redis-streams-benchmark-'.bin2hex(random_bytes(4));
        $scenario = $directory.'/'.$name;
        mkdir($scenario.'/workers', 0777, true);
        file_put_contents($directory.'/order.json', json_encode([$name]));
        file_put_contents($scenario.'/meta.json', json_encode([
            'name' => $name,
            'events' => $events,
            'workers' => $workers,
            'delay_us' => 0,
            'pace' => 'burst',
        ]));
        file_put_contents($scenario.'/publish.json', json_encode([
            'samples' => [
                ['id' => 'event-1', 'redis_id' => '1-0', 'published_at_ns' => 1_000, 'publish_ns' => 10],
            ],
        ]));

        if ($writeWorker) {
            file_put_contents($scenario.'/workers/worker-1.json', json_encode([
                'duplicates' => 0,
                'failures' => [],
                'samples' => $acknowledged ? [[
                    'id' => 'event-1',
                    'redis_id' => '1-0',
                    'published_at_ns' => 1_000,
                    'received_at_ns' => 1_100,
                    'started_at_ns' => 1_200,
                    'acked_at_ns' => 1_300,
                    'blocked_ns' => 50_000_000,
                ]] : [],
            ]));
        }

        return $directory;
    }

    private function emptyDirectory(): string
    {
        $directory = sys_get_temp_dir().'/redis-streams-benchmark-'.bin2hex(random_bytes(4));
        mkdir($directory, 0777, true);

        return $directory;
    }

    private function writeMarker(string $directory, string $scenario, string $token): void
    {
        $path = $directory.'/'.$scenario;
        mkdir($path, 0777, true);
        file_put_contents($path.'/meta.json', json_encode([
            'name' => $scenario,
            'events' => 1,
            'workers' => 1,
            'delay_us' => 0,
            'pace' => 'burst',
        ]));
        file_put_contents($path.'/publish.json', json_encode([
            'samples' => [
                ['id' => $token, 'redis_id' => '1-0', 'published_at_ns' => 1, 'publish_ns' => 1],
            ],
        ]));
    }

    private function marker(string $directory, string $scenario): ?string
    {
        $path = $directory.'/'.$scenario.'/publish.json';

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        $id = $decoded['samples'][0]['id'] ?? null;

        return is_string($id) ? $id : null;
    }

    /**
     * @return list<array{name: string, events: int, workers: int, delay_us: int, pace: string}>
     */
    private function selected(RunRedisStreamBenchmark $runner, ?string $only): array
    {
        $method = new ReflectionMethod($runner, 'selected');

        return $method->invoke($runner, $only);
    }

    /**
     * @param  list<array{name: string, events: int, workers: int, delay_us: int, pace: string}>  $scenarios
     */
    private function resetSelectedScenarios(RunRedisStreamBenchmark $runner, string $directory, array $scenarios): void
    {
        $method = new ReflectionMethod($runner, 'resetSelectedScenarios');
        $method->invoke($runner, $directory, $scenarios);
    }

    private function setRunId(RunRedisStreamBenchmark $runner, string $runId): void
    {
        $property = new ReflectionProperty($runner, 'runId');
        $property->setValue($runner, $runId);
    }

    private function streamName(RunRedisStreamBenchmark $runner, string $scenario): string
    {
        $method = new ReflectionMethod($runner, 'streamName');

        return $method->invoke($runner, $scenario);
    }

    private function cleanupFailure(RunRedisStreamBenchmark $runner, Throwable $exception): void
    {
        $method = new ReflectionMethod($runner, 'cleanupFailure');
        $method->invoke($runner, $exception);
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = scandir($directory) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.'/'.$item;

            if (is_dir($path)) {
                $this->removeDirectory($path);

                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }
}
