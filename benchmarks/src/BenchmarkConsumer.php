<?php

namespace Bhamner\RedisStreams\Benchmarks;

use Bhamner\RedisStreams\Consumer;
use Bhamner\RedisStreams\Entry;
use Throwable;

class BenchmarkConsumer extends Consumer
{
    protected string $stream = 'benchmark:events';

    protected string $group = 'benchmark';

    protected ?int $count = 10;

    protected ?int $block = 5000;

    protected ?int $claimAfter = 60000;

    protected ?int $maxDeliveries = 5;

    protected ?float $ignoreOlderThan = 0;

    protected ?string $deadLetterStream = '';

    private int $delayUs;

    private string $scenario;

    private string $resultsPath;

    private string $statusPath;

    private string $progressPath;

    private int $generation = 0;

    private int $processed = 0;

    private int $duplicates = 0;

    private ?int $readStartedAt = null;

    private bool $flushed = false;

    /** @var array<string, int> */
    private array $receivedAt = [];

    /** @var array<string, int> */
    private array $startedAt = [];

    /** @var array<string, int|null> */
    private array $blockedNs = [];

    /** @var array<string, true> */
    private array $handled = [];

    /** @var list<array{id: string, redis_id: string, message: string}> */
    private array $failures = [];

    /**
     * @var list<array{id: string, redis_id: string, published_at_ns: int, received_at_ns: int|null, started_at_ns: int|null, acked_at_ns: int, blocked_ns: int|null}>
     */
    private array $samples = [];

    public function __construct()
    {
        $stream = $this->env('BENCHMARK_STREAM');

        if ($stream !== '') {
            $this->stream = $stream;
        }

        $this->delayUs = (int) $this->env('BENCHMARK_DELAY_US');
        $this->scenario = $this->env('BENCHMARK_SCENARIO');
        $this->resultsPath = $this->env('BENCHMARK_RESULTS');
        $this->statusPath = $this->env('BENCHMARK_STATUS');
        $this->progressPath = $this->env('BENCHMARK_PROGRESS');

        register_shutdown_function(function (): void {
            $this->flush();
        });
    }

    public function handle(Entry $entry): void
    {
        $startedAt = (int) hrtime(true);

        if (isset($this->handled[$entry->id])) {
            $this->duplicates++;
        }

        $this->handled[$entry->id] = true;
        $this->startedAt[$entry->id] = $startedAt;

        if ($this->delayUs > 0) {
            usleep($this->delayUs);
        }
    }

    public function released(Entry $entry, Throwable $exception): void
    {
        $this->recordFailure($entry, $exception);
    }

    public function failed(Entry $entry, Throwable $exception): void
    {
        $this->recordFailure($entry, $exception);
    }

    public function flush(): void
    {
        if ($this->flushed || $this->resultsPath === '') {
            return;
        }

        $this->flushed = true;

        $this->writeJson($this->resultsPath, [
            'scenario' => $this->scenario,
            'worker' => $this->consumer ?? '',
            'duplicates' => $this->duplicates,
            'failures' => $this->failures,
            'samples' => $this->samples,
        ]);
    }

    protected function waiting(): void
    {
        $this->readStartedAt = (int) hrtime(true);
        $this->generation++;

        if ($this->statusPath === '') {
            return;
        }

        $this->writeJson($this->statusPath, [
            'generation' => $this->generation,
            'at_ns' => $this->readStartedAt,
            'consumer' => $this->consumer ?? '',
        ]);
    }

    protected function received(Entry $entry): void
    {
        $now = (int) hrtime(true);
        $blocked = null;

        if ($this->readStartedAt !== null) {
            $blocked = $now - $this->readStartedAt;
            $this->readStartedAt = null;
        }

        $this->receivedAt[$entry->id] = $now;
        $this->blockedNs[$entry->id] = $blocked;
    }

    protected function acknowledged(Entry $entry): void
    {
        $this->samples[] = [
            'id' => (string) $entry->get('id', ''),
            'redis_id' => $entry->id,
            'published_at_ns' => (int) $entry->get('published_at_ns', '0'),
            'received_at_ns' => $this->receivedAt[$entry->id] ?? null,
            'started_at_ns' => $this->startedAt[$entry->id] ?? null,
            'acked_at_ns' => (int) hrtime(true),
            'blocked_ns' => $this->blockedNs[$entry->id] ?? null,
        ];

        unset($this->receivedAt[$entry->id], $this->startedAt[$entry->id], $this->blockedNs[$entry->id]);

        $this->processed++;
        $this->writeProgress();
    }

    private function recordFailure(Entry $entry, Throwable $exception): void
    {
        $this->failures[] = [
            'id' => (string) $entry->get('id', ''),
            'redis_id' => $entry->id,
            'message' => $exception->getMessage(),
        ];
    }

    private function writeProgress(): void
    {
        if ($this->progressPath === '') {
            return;
        }

        $this->writeJson($this->progressPath, [
            'count' => $this->processed,
        ]);
    }

    private function env(string $key): string
    {
        $value = getenv($key);

        return is_string($value) ? $value : '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeJson(string $path, array $payload): void
    {
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $temporary = $path.'.tmp';
        file_put_contents($temporary, json_encode($payload, JSON_THROW_ON_ERROR));
        rename($temporary, $path);
    }
}
