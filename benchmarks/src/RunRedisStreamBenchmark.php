<?php

namespace Bhamner\RedisStreams\Benchmarks;

use Bhamner\RedisStreams\Redis\ConnectionPrefix;
use Bhamner\RedisStreams\Redis\RedisCommand;
use Bhamner\RedisStreams\Stream;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class RunRedisStreamBenchmark
{
    private const int COMMAND_BUDGET = 400_000;

    private int $lastCommandCount = 0;

    private string $runId = '';

    /** @var resource|null */
    private $directoryLock = null;

    private ?string $lockedDirectory = null;

    /**
     * Hold an exclusive lock for this results directory until releaseDirectory().
     */
    public function claimDirectory(string $directory): void
    {
        if (is_resource($this->directoryLock)) {
            if ($this->lockedDirectory === $directory) {
                return;
            }

            throw new RuntimeException('This benchmark runner already holds '.$this->lockedDirectory.'.');
        }

        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('The benchmark results directory could not be created: '.$directory.'.');
        }

        $handle = fopen($directory.'/.run.lock', 'c');

        if ($handle === false) {
            throw new RuntimeException('The benchmark results directory could not be locked: '.$directory.'.');
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            throw new RuntimeException('Another benchmark is already writing to '.$directory.'.');
        }

        $this->directoryLock = $handle;
        $this->lockedDirectory = $directory;
    }

    public function releaseDirectory(): void
    {
        if (! is_resource($this->directoryLock)) {
            return;
        }

        flock($this->directoryLock, LOCK_UN);
        fclose($this->directoryLock);
        $this->directoryLock = null;
        $this->lockedDirectory = null;
    }

    /**
     * @param  (callable(string): void)|null  $report
     */
    public function execute(string $directory, ?string $only = null, ?callable $report = null): void
    {
        $releaseOnExit = ! is_resource($this->directoryLock);
        $this->claimDirectory($directory);

        try {
            $this->runId = bin2hex(random_bytes(8));
            $scenarios = $this->selected($only);
            $this->resetSelectedScenarios($directory, $scenarios);
            $this->writeJson($directory.'/order.json', array_column($scenarios, 'name'));
            $this->writeJson($directory.'/started.json', [
                'run_id' => $this->runId,
                'commands' => $this->commandCount(),
                'at' => date(DATE_ATOM),
            ]);

            $started = $this->lastCommandCount;

            foreach ($scenarios as $scenario) {
                if ($this->commandCount() - $started >= self::COMMAND_BUDGET) {
                    $this->report($report, 'Stopped before '.$scenario['name'].' because this run passed '.self::COMMAND_BUDGET.' commands.');

                    return;
                }

                $rate = null;

                if ($scenario['pace'] === 'sustained') {
                    $rate = $this->probeRate($directory);

                    if ($rate === null) {
                        throw new RuntimeException('The sustained scenario needs a completed probe.');
                    }

                    $this->report($report, 'Sustained rate: '.$rate.' events/sec.');
                }

                try {
                    $this->runScenario($directory, $scenario, $rate, $report);
                } catch (Throwable $exception) {
                    if ($this->isQuota($exception)) {
                        $this->report($report, 'Stopped because Upstash reached its monthly command limit.');

                        return;
                    }

                    throw $exception;
                }
            }
        } finally {
            if ($releaseOnExit) {
                $this->releaseDirectory();
            }
        }
    }

    public function __destruct()
    {
        $this->releaseDirectory();
    }

    /**
     * @param  list<array{name: string, events: int, workers: int, delay_us: int, pace: string}>  $scenarios
     */
    private function resetSelectedScenarios(string $directory, array $scenarios): void
    {
        foreach ($scenarios as $scenario) {
            $this->deleteDirectory($directory.'/'.$scenario['name']);
        }
    }

    /**
     * @param  array{name: string, events: int, workers: int, delay_us: int, pace: string}  $scenario
     * @param  (callable(string): void)|null  $report
     */
    private function runScenario(string $runDirectory, array $scenario, ?int $rate, ?callable $report): void
    {
        $directory = $runDirectory.'/'.$scenario['name'];
        $this->deleteDirectory($directory);
        mkdir($directory.'/workers', 0777, true);
        mkdir($directory.'/status', 0777, true);

        $stream = $this->streamName($scenario['name']);
        $processes = [];
        $samples = [];
        $error = null;
        $startedAt = hrtime(true);
        $commandsBefore = $this->commandCount();

        $this->report($report, 'Running '.$scenario['name'].': '.$scenario['events'].' events, '.$scenario['workers'].' worker'.($scenario['workers'] === 1 ? '' : 's').'.');

        try {
            $this->deleteStream($stream);
            Stream::on($stream)->group('benchmark')->ensure('$');
            $processes = $this->startWorkers($directory, $scenario);
            $this->waitUntilReady($processes, $scenario['workers'], $directory);
            $samples = $this->publish($stream, $directory, $scenario, $rate, $processes);
            $this->writeJson($directory.'/publish.json', ['samples' => $samples]);
            $this->waitUntilCaughtUp($stream, count($samples), $processes, $this->timeoutSeconds($scenario, $rate));
        } catch (Throwable $exception) {
            $error = $exception;

            if (! is_file($directory.'/publish.json')) {
                $this->writeJson($directory.'/publish.json', ['samples' => $samples]);
            }
        } finally {
            $this->stopWorkers($directory, $processes);

            try {
                $this->deleteStream($stream);
            } catch (Throwable $exception) {
                $error ??= $exception;
            }

            $commandsAfter = $this->commandCount();
            $this->writeJson($directory.'/meta.json', [
                'name' => $scenario['name'],
                'events' => $scenario['events'],
                'workers' => $scenario['workers'],
                'delay_us' => $scenario['delay_us'],
                'pace' => $scenario['pace'],
                'rate_per_second' => $rate,
                'commands_before' => $commandsBefore,
                'commands_after' => $commandsAfter,
                'commands' => max(0, $commandsAfter - $commandsBefore),
                'duration_seconds' => round(((int) hrtime(true) - (int) $startedAt) / 1_000_000_000, 3),
                'error' => $error?->getMessage(),
            ]);
        }

        if ($error !== null) {
            throw $error;
        }

        $this->report($report, 'Finished '.$scenario['name'].'.');
    }

    /**
     * @param  array{name: string, events: int, workers: int, delay_us: int, pace: string}  $scenario
     * @param  list<Process>  $processes
     * @return list<array{id: string, redis_id: string, published_at_ns: int, publish_ns: int}>
     */
    private function publish(string $stream, string $directory, array $scenario, ?int $rate, array $processes): array
    {
        if ($scenario['pace'] === 'idle') {
            return $this->publishIdle($stream, $directory, $scenario['events'], $processes);
        }

        if ($scenario['pace'] === 'sustained') {
            return $this->publishSustained($stream, $scenario['events'], (int) $rate, $processes);
        }

        return $this->publishBurst($stream, $scenario['events'], $processes);
    }

    /**
     * @param  list<Process>  $processes
     * @return list<array{id: string, redis_id: string, published_at_ns: int, publish_ns: int}>
     */
    private function publishIdle(string $stream, string $directory, int $events, array $processes): array
    {
        $status = $directory.'/status/worker-1.json';
        $progress = $directory.'/progress/worker-1.json';
        $samples = [];
        $seen = 0;

        for ($index = 0; $index < $events; $index++) {
            $seen = $this->waitForFreshWait($status, $seen, $processes);
            usleep(100_000);
            $samples[] = $this->publishOne($stream);
            $this->waitForProgress($progress, $index + 1, $processes);
        }

        return $samples;
    }

    /**
     * @param  list<Process>  $processes
     * @return list<array{id: string, redis_id: string, published_at_ns: int, publish_ns: int}>
     */
    private function publishBurst(string $stream, int $events, array $processes): array
    {
        $samples = [];

        for ($index = 0; $index < $events; $index++) {
            if ($index % 100 === 0) {
                $this->assertRunning($processes);
            }

            $samples[] = $this->publishOne($stream);
        }

        return $samples;
    }

    /**
     * @param  list<Process>  $processes
     * @return list<array{id: string, redis_id: string, published_at_ns: int, publish_ns: int}>
     */
    private function publishSustained(string $stream, int $events, int $rate, array $processes): array
    {
        $intervalNs = (int) floor(1_000_000_000 / max(1, $rate));
        $origin = (int) hrtime(true);
        $samples = [];

        for ($index = 0; $index < $events; $index++) {
            if ($index % 100 === 0) {
                $this->assertRunning($processes);
            }

            $remaining = $origin + ($index * $intervalNs) - (int) hrtime(true);

            if ($remaining > 0) {
                usleep((int) ($remaining / 1000));
            }

            $samples[] = $this->publishOne($stream);
        }

        return $samples;
    }

    /**
     * @return array{id: string, redis_id: string, published_at_ns: int, publish_ns: int}
     */
    private function publishOne(string $stream): array
    {
        $id = bin2hex(random_bytes(8));
        $publishedAt = (int) hrtime(true);

        try {
            $entry = Stream::on($stream)->add([
                'id' => $id,
                'published_at_ns' => (string) $publishedAt,
            ]);
        } catch (Throwable $exception) {
            if ($this->isQuota($exception)) {
                throw new RuntimeException('Upstash reached its monthly command limit.', previous: $exception);
            }

            throw $exception;
        }

        return [
            'id' => $id,
            'redis_id' => $entry->id,
            'published_at_ns' => $publishedAt,
            'publish_ns' => (int) hrtime(true) - $publishedAt,
        ];
    }

    /**
     * @param  array{name: string, events: int, workers: int, delay_us: int, pace: string}  $scenario
     * @return list<Process>
     */
    private function startWorkers(string $directory, array $scenario): array
    {
        $inherited = getenv();
        $base = [];

        foreach (is_array($inherited) ? $inherited : [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $base[$key] = (string) $value;
            }
        }

        $processes = [];

        for ($index = 1; $index <= $scenario['workers']; $index++) {
            $name = 'worker-'.$index;
            $env = $base;
            $env['BENCHMARK_STREAM'] = $this->streamName($scenario['name']);
            $env['BENCHMARK_RUN'] = $this->runId;
            $env['BENCHMARK_SCENARIO'] = $scenario['name'];
            $env['BENCHMARK_DELAY_US'] = (string) $scenario['delay_us'];
            $env['BENCHMARK_RESULTS'] = $directory.'/workers/'.$name.'.json';
            $env['BENCHMARK_STATUS'] = $directory.'/status/'.$name.'.json';
            $env['BENCHMARK_PROGRESS'] = $scenario['pace'] === 'idle' ? $directory.'/progress/'.$name.'.json' : '';
            $env['BENCHMARK_STOP'] = $directory.'/stop';

            $root = dirname(__DIR__, 2);
            $env['TESTBENCH_WORKING_PATH'] = $root;

            $process = new Process(
                [PHP_BINARY, $root.'/vendor/bin/testbench', 'redis-streams:benchmark-work', '--consumer='.$name],
                $root,
                $env,
            );
            $process->setTimeout(null);
            $process->start();
            $processes[] = $process;
        }

        return $processes;
    }

    /**
     * @param  list<Process>  $processes
     */
    private function waitUntilReady(array $processes, int $workers, string $directory): void
    {
        $deadline = time() + 60;

        while (time() < $deadline) {
            $this->assertRunning($processes);
            $ready = 0;

            for ($index = 1; $index <= $workers; $index++) {
                $status = $this->readJson($directory.'/status/worker-'.$index.'.json');

                if ((int) ($status['generation'] ?? 0) >= 1) {
                    $ready++;
                }
            }

            if ($ready === $workers) {
                return;
            }

            usleep(20_000);
        }

        throw new RuntimeException('Workers did not reach a blocking read.');
    }

    /**
     * @param  list<Process>  $processes
     */
    private function waitForFreshWait(string $path, int $afterGeneration, array $processes): int
    {
        $deadline = time() + 60;

        while (time() < $deadline) {
            $this->assertRunning($processes);
            $status = $this->readJson($path);
            $generation = (int) ($status['generation'] ?? 0);
            $at = (int) ($status['at_ns'] ?? 0);
            $age = (int) hrtime(true) - $at;

            if ($generation > $afterGeneration && $at > 0 && $age >= 0 && $age < 1_000_000_000) {
                return $generation;
            }

            usleep(5_000);
        }

        throw new RuntimeException('Worker did not enter a fresh blocking read.');
    }

    /**
     * @param  list<Process>  $processes
     */
    private function waitForProgress(string $path, int $count, array $processes): void
    {
        $deadline = time() + 60;

        while (time() < $deadline) {
            $this->assertRunning($processes);
            $progress = $this->readJson($path);

            if ((int) ($progress['count'] ?? 0) >= $count) {
                return;
            }

            usleep(5_000);
        }

        throw new RuntimeException('Timed out waiting for '.$count.' idle acknowledgements.');
    }

    /**
     * @param  list<Process>  $processes
     */
    private function waitUntilCaughtUp(string $stream, int $published, array $processes, int $timeoutSeconds): void
    {
        $deadline = time() + $timeoutSeconds;

        while (time() < $deadline) {
            $this->assertRunning($processes);

            if ($this->caughtUp($stream, $published)) {
                return;
            }

            sleep(1);
        }

        throw new RuntimeException('Timed out with '.$published.' published events still outstanding.');
    }

    private function caughtUp(string $stream, int $published): bool
    {
        if ($published === 0) {
            return true;
        }

        $info = $this->groupInfo($stream);

        if ($info === null || $info['pending'] !== 0) {
            return false;
        }

        if ($info['lag'] !== null) {
            return $info['lag'] === 0;
        }

        if ($info['entries_read'] !== null) {
            return $info['entries_read'] >= $published;
        }

        $lastId = $this->lastGeneratedId($stream);

        return $lastId !== null && $info['last_delivered_id'] === $lastId;
    }

    /**
     * @return array{pending: int, lag: int|null, entries_read: int|null, last_delivered_id: string|null}|null
     */
    private function groupInfo(string $stream): ?array
    {
        $response = RedisCommand::execute($this->client(), ['XINFO', 'GROUPS', $this->key($stream)]);

        if (! is_array($response)) {
            return null;
        }

        foreach ($response as $group) {
            if (! is_array($group)) {
                continue;
            }

            $fields = $this->pairs($group);

            if (($fields['name'] ?? null) !== 'benchmark') {
                continue;
            }

            return [
                'pending' => (int) ($fields['pending'] ?? 0),
                'lag' => array_key_exists('lag', $fields) ? (int) $fields['lag'] : null,
                'entries_read' => array_key_exists('entries-read', $fields) ? (int) $fields['entries-read'] : null,
                'last_delivered_id' => isset($fields['last-delivered-id']) ? (string) $fields['last-delivered-id'] : null,
            ];
        }

        return null;
    }

    private function lastGeneratedId(string $stream): ?string
    {
        $response = RedisCommand::execute($this->client(), ['XINFO', 'STREAM', $this->key($stream)]);

        if (! is_array($response)) {
            return null;
        }

        $id = $this->pairs($response)['last-generated-id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @param  array<int|string, mixed>  $group
     * @return array<string, mixed>
     */
    private function pairs(array $group): array
    {
        if (! array_is_list($group)) {
            return $group;
        }

        $fields = [];

        for ($index = 0; $index < count($group); $index += 2) {
            $fields[(string) $group[$index]] = $group[$index + 1] ?? null;
        }

        return $fields;
    }

    /**
     * @param  list<Process>  $processes
     */
    private function stopWorkers(string $directory, array $processes): void
    {
        if ($processes === []) {
            return;
        }

        file_put_contents($directory.'/stop', '1');
        $deadline = time() + 20;

        while (time() < $deadline) {
            $running = false;

            foreach ($processes as $process) {
                $process->getIncrementalOutput();
                $process->getIncrementalErrorOutput();

                if ($process->isRunning()) {
                    $running = true;
                }
            }

            if (! $running) {
                return;
            }

            usleep(200_000);
        }

        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(5);
            }
        }
    }

    /**
     * @param  list<Process>  $processes
     */
    private function assertRunning(array $processes): void
    {
        foreach ($processes as $index => $process) {
            $process->getIncrementalOutput();
            $process->getIncrementalErrorOutput();

            if ($process->isRunning()) {
                continue;
            }

            $message = trim($process->getErrorOutput()."\n".$process->getOutput());

            throw new RuntimeException($message !== '' ? $message : 'Benchmark worker '.($index + 1).' exited early.');
        }
    }

    private function deleteStream(string $stream): void
    {
        try {
            RedisCommand::execute($this->client(), ['DEL', $this->key($stream)]);
        } catch (Throwable $exception) {
            $this->cleanupFailure($exception);
        }
    }

    /**
     * @throws Throwable
     */
    private function cleanupFailure(Throwable $exception): void
    {
        if ($this->isQuota($exception)) {
            throw new RuntimeException('Upstash reached its monthly command limit.', previous: $exception);
        }

        throw $exception;
    }

    private function probeRate(string $directory): ?int
    {
        $probe = (new SummarizeBenchmarkRun)->scenario($directory.'/probe');
        $throughput = $probe['throughput'] ?? null;

        if (! is_numeric($throughput) || (float) $throughput <= 0) {
            return null;
        }

        return max(1, (int) floor(((float) $throughput) / 2));
    }

    /**
     * @param  array{name: string, events: int, workers: int, delay_us: int, pace: string}  $scenario
     */
    private function timeoutSeconds(array $scenario, ?int $rate): int
    {
        if ($scenario['pace'] === 'idle') {
            return $scenario['events'] * 2 + 60;
        }

        if ($scenario['pace'] === 'sustained') {
            return (int) ceil($scenario['events'] / max(1, (int) $rate)) + 180;
        }

        $secondsPerEvent = 0.25 + ($scenario['delay_us'] / 1_000_000);

        return (int) ceil($scenario['events'] * $secondsPerEvent / max(1, $scenario['workers'])) + 180;
    }

    /**
     * @return list<array{name: string, events: int, workers: int, delay_us: int, pace: string}>
     */
    private function selected(?string $only): array
    {
        $scenarios = $this->scenarios();

        if ($only === null || $only === '') {
            return $scenarios;
        }

        foreach ($scenarios as $scenario) {
            if ($scenario['name'] !== $only) {
                continue;
            }

            if ($scenario['pace'] === 'sustained') {
                return [$scenarios[0], $scenario];
            }

            return [$scenario];
        }

        $names = implode(', ', array_column($scenarios, 'name'));

        throw new InvalidArgumentException("Unknown scenario [{$only}]. Expected one of: {$names}.");
    }

    /**
     * @return list<array{name: string, events: int, workers: int, delay_us: int, pace: string}>
     */
    private function scenarios(): array
    {
        return [
            ['name' => 'probe', 'events' => 200, 'workers' => 1, 'delay_us' => 0, 'pace' => 'burst'],
            ['name' => 'idle', 'events' => 1000, 'workers' => 1, 'delay_us' => 0, 'pace' => 'idle'],
            ['name' => 'burst', 'events' => 10000, 'workers' => 1, 'delay_us' => 0, 'pace' => 'burst'],
            ['name' => 'sustained', 'events' => 10000, 'workers' => 1, 'delay_us' => 0, 'pace' => 'sustained'],
            ['name' => 'workload-10ms', 'events' => 10000, 'workers' => 1, 'delay_us' => 10_000, 'pace' => 'burst'],
            ['name' => 'slow-50ms', 'events' => 10000, 'workers' => 1, 'delay_us' => 50_000, 'pace' => 'burst'],
            ['name' => 'scale-2', 'events' => 10000, 'workers' => 2, 'delay_us' => 10_000, 'pace' => 'burst'],
            ['name' => 'scale-4', 'events' => 10000, 'workers' => 4, 'delay_us' => 10_000, 'pace' => 'burst'],
            ['name' => 'scale-8', 'events' => 10000, 'workers' => 8, 'delay_us' => 10_000, 'pace' => 'burst'],
        ];
    }

    private function streamName(string $scenario): string
    {
        return 'benchmark:'.$this->runId.':events:'.$scenario;
    }

    private function key(string $stream): string
    {
        return ConnectionPrefix::fromClient($this->client()).$stream;
    }

    private function client(): object
    {
        return Redis::connection()->client();
    }

    private function commandCount(): int
    {
        try {
            $info = Redis::info();
        } catch (Throwable $exception) {
            if ($this->isQuota($exception)) {
                throw new RuntimeException('Upstash reached its monthly command limit.', previous: $exception);
            }

            return $this->lastCommandCount;
        }

        foreach (['Stats', 'stats'] as $section) {
            if (isset($info[$section]['total_commands_processed'])) {
                $this->lastCommandCount = (int) $info[$section]['total_commands_processed'];

                return $this->lastCommandCount;
            }
        }

        $this->lastCommandCount = (int) ($info['total_commands_processed'] ?? $this->lastCommandCount);

        return $this->lastCommandCount;
    }

    private function isQuota(Throwable $exception): bool
    {
        $current = $exception;

        while ($current !== null) {
            if (str_contains(strtolower($current->getMessage()), 'max requests limit')) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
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
     * @param  array<string, mixed>|list<string>  $payload
     */
    private function writeJson(string $path, array $payload): void
    {
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function deleteDirectory(string $directory): void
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
                $this->deleteDirectory($path);

                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }

    /**
     * @param  (callable(string): void)|null  $report
     */
    private function report(?callable $report, string $message): void
    {
        if ($report !== null) {
            $report($message);
        }
    }
}
