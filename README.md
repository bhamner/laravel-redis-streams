# Laravel Redis Streams

A Laravel package for publishing and consuming events using [Redis Streams](https://redis.io/docs/latest/develop/data-types/streams/), with an Eloquent-inspired API and queue-style workers.

Define streams, dispatch typed events, and consume messages across multiple applications without having to manage Redis commands yourself. The package handles consumer groups, pending message recovery, retries, and dead-letter streams.

Works with both PhpRedis and Predis.

[![Build status](https://img.shields.io/github/actions/workflow/status/bhamner/laravel-redis-streams/tests.yml?branch=main&label=build)](https://github.com/bhamner/laravel-redis-streams/actions/workflows/tests.yml)
[![Packagist version](https://img.shields.io/packagist/v/bhamner/laravel-redis-streams.svg)](https://packagist.org/packages/bhamner/laravel-redis-streams)
[![PHP compatibility](https://img.shields.io/packagist/php-v/bhamner/laravel-redis-streams.svg)](https://packagist.org/packages/bhamner/laravel-redis-streams)
[![License](https://img.shields.io/packagist/l/bhamner/laravel-redis-streams.svg)](LICENSE)

## Why This Package?

Laravel queues are great for background jobs, but sometimes you need multiple applications to react to the same event independently without knowing about each other.

Redis Streams provides a way to do that, but working directly with Redis commands, managing consumer groups, recovering pending messages, and handling failures can become tedious.

I built this package to take care of those details and provide an interface that feels natural to Laravel developers. The idea is to spend less time writing messaging infrastructure and more time writing the code that actually handles the events.

## When Would I Use This?

Say you have an application that processes orders. When an order is placed, your billing application needs to process the payment, your inventory application needs to update stock, and your reporting application needs to record the sale.

Rather than having the order application make API calls to each of those applications, it can publish an `OrderPlaced` event to a stream. Each application has its own consumer group and processes the event independently.

You can add another application later without changing anything in the application that publishes the event.

This is particularly useful when:

- Multiple applications need to respond to the same event.
- Applications need to communicate without depending directly on each other.
- Consumers need to recover messages after downtime.
- Different consumers need to process events at their own pace.
- Events need to remain available after they have been processed.

## Features

- **Eloquent-inspired API** — Work with streams using familiar Laravel conventions.
- **Typed events** — Define events as PHP classes instead of passing arrays throughout your application.
- **Persistent event history** — Acknowledging an entry does not remove it from the stream.
- **Consumer groups** — Allow multiple applications to consume the same stream independently.
- **Parallel processing** — Scale processing within a consumer group by adding more workers.
- **Queue-style workers** — Define consumers and run them through an Artisan command.
- **Message recovery** — Reclaim pending messages after a configurable idle period.
- **Retry handling** — Retry failed messages up to a configurable delivery limit.
- **Dead-letter streams** — Preserve failed messages and error details for troubleshooting.
- **Stream trimming** — Limit stream growth when historical entries are no longer needed.
- **Scheduled processing** — Run consumers continuously or through the Laravel scheduler.
- **Redis client support** — Compatible with both PhpRedis and Predis, including Redis connection prefixes.

## Performance

Benchmarked across local Redis, AWS ElastiCache, and Upstash using PhpRedis and Predis. Idle columns are handler-start time while one worker is already blocked, with a no-op handler. The burst column is one worker and 10,000 no-op events. Scaling used a simulated 10 ms handler.

| Environment | Driver | Idle handler-start p50 | Idle handler-start p99 | No-op burst events/sec |
| --- | --- | ---: | ---: | ---: |
| Local Redis | PhpRedis | 0.850 ms | 1.840 ms | 13,682 |
| Local Redis | Predis | 0.875 ms | 1.784 ms | 10,741 |
| AWS ElastiCache | PhpRedis | 1.103 ms | 2.349 ms | 1,558 |
| AWS ElastiCache | Predis | 1.085 ms | 3.764 ms | 1,371 |
| Upstash | Predis | 89.256 ms | 211.917 ms | 7.7 |

### Benchmark highlights

- On AWS ElastiCache with PhpRedis, idle handler-start p99 is 2.349 ms and idle end-to-end p99, through `XACK`, is 2.900 ms.
- Local PhpRedis sustained 3,207 events/sec with a sub-millisecond handler-start p99. The Predis sustained run was 2,543 events/sec, and its handler-start p99 was 1.180 ms.
- A simulated 10 ms handler on ElastiCache scaled from one to eight workers on both drivers. PhpRedis went from 90 to 722 events/sec.
- 356,000 events across 45 scenarios, including no-op handlers and simulated workloads, reported no failed deliveries and no duplicate deliveries. That is an observation from this run, not an exactly-once guarantee.
- ElastiCache was one `cache.t4g.micro` node. The client was a `t4g.small` in the same Availability Zone, with TLS enabled.

These numbers were measured at commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` together with the `Consumer` hooks `waiting`, `received`, and `acknowledged`. Those hooks were not in that commit. They are included in the package now.

Idle latency is not a latency guarantee under load. Burst handler-start times are backlog, not service time.

[Full benchmark results](docs/benchmarks/2026-12-01/report.md) · [Benchmark methodology and reproduction instructions](benchmarks/README.md) · [Benchmark history](docs/benchmarks/README.md)

## Architecture

Producers publish events to a Redis stream without needing to know which applications will consume them. Each consumer group processes the stream independently, and multiple workers within a group can share the workload.

Entries are acknowledged after successful processing. Failed entries remain pending and become eligible for recovery after a configurable idle period. When the delivery limit is reached, the worker copies the failed entry to a dead-letter stream and acknowledges the original.

![Laravel Redis Streams architecture showing event publishing, consumer groups, pending message recovery, retries, and dead-letter handling.](docs/images/architecture.png)

## Requirements

- PHP 8.2 or newer
- Laravel
- Redis 5 or newer
- PhpRedis or Predis

The worker uses `XPENDING` and `XCLAIM` for pending message recovery, so Redis 6.2 and its `XAUTOCLAIM` command are not required.

See [composer.json](composer.json) for supported dependency versions.

## Installation

Install the package using Composer:

```bash
composer require bhamner/laravel-redis-streams
```

Laravel automatically discovers the service provider, so there is no need to register it manually.

The package uses your existing Laravel Redis configuration. By default, it uses the `default` Redis connection. If you want to use a different connection, set `REDIS_STREAM_CONNECTION` in your `.env` file.

To customize the worker defaults, publish the configuration file:

```bash
php artisan vendor:publish --tag=redis-streams-config
```

## Publishing Events

There are a few ways to publish entries, depending on how you want to organize your application.

### Using the Facade

If you just need to append an entry to a stream, you can use the `RedisStream` facade directly.

```php
use Bhamner\RedisStreams\Facades\RedisStream;

$entry = RedisStream::on('orders')->add([
    'type' => 'order.placed',
    'order_id' => '123',
    'total' => '4900',
]);

$entry->id; // Redis id, such as 1710000000000-0
```

### Defining a Stream

If you work with the same stream throughout your application, you can define it as a class, much like an Eloquent model.

```php
use Bhamner\RedisStreams\Stream;

class OrderStream extends Stream
{
    protected string $name = 'orders';
}
```

You can then create entries, query the stream, or retrieve a specific entry by its Redis ID.

```php
OrderStream::create([
    'type' => 'order.placed',
    'order_id' => '123',
]);

$recent = OrderStream::query()
    ->after('0-0')
    ->limit(20)
    ->latest()
    ->get();

$one = OrderStream::find('1710000000000-0');
```

### Typed Events

Instead of constructing arrays every time you publish an event, you can define an event class by extending `StreamEvent`.

```php
use Bhamner\RedisStreams\StreamEvent;

class OrderPlaced extends StreamEvent
{
    public function __construct(
        public string $orderId,
        public int $total,
    ) {}

    public function stream(): string
    {
        return 'orders';
    }
}
```

Publishing an event is similar to dispatching an event or job in Laravel.

```php
OrderPlaced::dispatch(orderId: '123', total: 4900);
```

The package stores the class name in `type` and the public properties as a JSON `payload`. Consumers can reconstruct the event using `$entry->event()`.

If you are sharing typed events across multiple applications, make sure the receiving applications have access to the corresponding event classes.

### Stream Trimming

Unlike a traditional queue, entries remain in a Redis stream after they have been acknowledged. This is useful when you need an event history, but it also means streams can grow over time.

You can pass `maxLength` when adding an entry to limit the size of the stream.

```php
OrderStream::query()->add(
    ['type' => 'order.placed'],
    maxLength: 10000
);
```

Choose a retention limit that gives your slowest consumer group enough time to process its entries. Trimming a stream too aggressively can remove entries that a consumer has not processed yet.

## Consumer Groups

Consumer groups let multiple applications read from the same stream without interfering with one another.

For example, an `orders` stream might have three consumer groups: `billing`, `inventory`, and `reporting`. Each group receives its own delivery of the events.

Within a group, multiple workers can share the workload. If billing needs more processing capacity, you can add more billing workers without affecting inventory or reporting.

When a worker receives an entry, Redis tracks it as pending until it is acknowledged. If the worker fails or stops before acknowledging it, the entry can be reclaimed once it has been idle long enough.

### Reading Entries

You can read an individual entry from a consumer group and acknowledge it when processing is complete.

```php
$entry = OrderStream::group('billing')
    ->consumer('worker-1')
    ->pop(block: 2000);

$entry?->ack();
```

For batch processing, use `read()`.

```php
$entries = OrderStream::group('billing')
    ->consumer('worker-1')
    ->ensure('0')
    ->read(count: 10);

foreach ($entries as $entry) {
    // Process the entry.

    $entry->ack();
}
```

Both `pop()` and `read()` automatically create the consumer group if it does not already exist.

### Starting Position

By default, a new consumer group starts at `$`, which means it receives entries added after the group is created.

If you want a new group to process entries that already exist in the stream, use `ensure('0')`.

The starting position applies when the group is created. It does not reset an existing group's position.

### Pending Messages

You can inspect pending messages and manually reclaim entries when needed.

```php
$summary = OrderStream::group('billing')->summary();

$waiting = OrderStream::group('billing')->pending();

$claimed = OrderStream::group('billing')
    ->consumer('worker-2')
    ->claimIdle(minIdleMilliseconds: 60_000);
```

Claiming transfers ownership of an eligible pending entry to the specified consumer. The entry must still be processed and acknowledged.

If you are using the built-in worker, pending message recovery is handled for you.

## Running a Consumer

Most applications will not need to manage the consumer group directly. Instead, you can define a consumer class and let the worker handle reading entries, acknowledging successful messages, recovering pending entries, and processing failures.

Create a class that extends `Consumer` and specify the stream and consumer group it belongs to.

```php
use Bhamner\RedisStreams\Consumer;
use Bhamner\RedisStreams\Entry;

class BillingConsumer extends Consumer
{
    protected string $stream = 'orders';

    protected string $group = 'billing';

    public function handle(Entry $entry): void
    {
        $event = $entry->event();

        // Process the order.
    }

    public function released(Entry $entry, \Throwable $exception): void
    {
        // The entry remains pending for a later attempt.
    }

    public function failed(Entry $entry, \Throwable $exception): void
    {
        // The delivery limit has been reached.
    }
}
```

Run the consumer using Artisan:

```bash
php artisan redis-streams:work "App\Streams\BillingConsumer" --consumer=billing
```

The worker checks for pending entries that are eligible for recovery, reads new entries from the stream, and passes them to your `handle()` method.

If `handle()` completes successfully, the worker acknowledges the entry automatically.

### Running Multiple Workers

You can run multiple instances of the same consumer to distribute work across several processes.

```bash
php artisan redis-streams:work "App\Streams\BillingConsumer" --consumer=worker-1
```

```bash
php artisan redis-streams:work "App\Streams\BillingConsumer" --consumer=worker-2
```

Both workers belong to the same consumer group, so Redis distributes new entries between them.

For long-running workers in production, use a process manager such as Supervisor or systemd to keep them running.

### Graceful Shutdown

When the `pcntl` PHP extension is available, the worker responds to `SIGTERM` and `SIGINT` by stopping its processing loop.

## Failure Handling and Recovery

### What Happens When a Consumer Fails?

If an exception is thrown while handling an entry, the worker leaves it pending rather than acknowledging it. This gives the worker another opportunity to process it later.

By default, an entry becomes eligible to be reclaimed after 60 seconds of inactivity. This is controlled by `claim_after`.

Redis tracks the delivery count as entries are read and claimed. If an entry continues to fail and reaches `max_deliveries` (5 by default), the worker copies it to a dead-letter stream and acknowledges the original entry.

This keeps a repeatedly failing entry from being retried indefinitely without losing the information you need to investigate the failure.

### Pending Message Recovery

Pending entries are recovered using `XPENDING` and `XCLAIM`.

Once an entry has been idle for at least `claim_after` milliseconds, it becomes eligible to be claimed and processed again. This can happen during a later pass by the same worker or by another worker in the consumer group.

The worker does not sleep inside the failure handler or apply an exponential backoff. Retry eligibility is determined by the configured idle period.

If a claim operation fails, the worker logs the error and continues reading new entries.

### Delivery Guarantees

Redis Streams consumer groups provide at-least-once delivery. An entry may be processed more than once, particularly if a worker completes its work but stops before acknowledging the entry.

For this reason, consumers should be designed to handle duplicate deliveries safely.

For example, a billing consumer should verify that an order has not already been charged before processing a payment.

### Failure Callbacks

There are two callbacks you can override to customize how failures are handled.

| Callback | Description |
| --- | --- |
| `released()` | Called when processing fails but the delivery limit has not been reached. The entry remains pending. |
| `failed()` | Called when processing fails and the delivery limit has been reached. |

The default `released()` implementation writes a warning to the Laravel log.

You can override these methods to add application-specific logging, notifications, or monitoring.

### Dead-Letter Streams

Sometimes an entry cannot be processed successfully, regardless of how many times it is retried. This could be caused by invalid data, an unexpected application state, or a dependency that is no longer available.

Rather than continuously retrying these entries, the worker copies them to a dead-letter stream when the delivery limit is reached.

By default, the dead-letter stream is named `{stream}:dead`.

For example:

| Source stream | Dead-letter stream |
| --- | --- |
| `orders` | `orders:dead` |
| `payments` | `payments:dead` |
| `inventory` | `inventory:dead` |

The failed entry retains its original fields, along with additional information about the failure.

| Field | Description |
| --- | --- |
| `dead_stream` | Original stream name |
| `dead_id` | Original entry ID |
| `dead_group` | Consumer group |
| `dead_consumer` | Consumer name |
| `dead_deliveries` | Delivery count |
| `dead_error` | Error information |
| `dead_failed_at` | Failure timestamp |

After copying the entry to the dead-letter stream, the worker acknowledges the original entry and then calls `failed()`.

You can inspect the dead-letter stream to investigate what went wrong and determine whether the entry should be processed again.

To customize the dead-letter stream name, set `REDIS_STREAM_DEAD_LETTER` in your `.env` file. The `{stream}` placeholder is replaced with the original stream name.

Set the value to an empty string to disable dead-letter storage.

## Scheduled Workers

You don't necessarily need to keep a worker running all the time. For applications with lower event volumes, it may be simpler to run consumers through the Laravel scheduler.

### Processing a Single Batch

The `--once` option claims one batch of eligible pending entries, reads one batch of new entries, and then exits.

```bash
php artisan redis-streams:work "App\Streams\BillingConsumer" --once --consumer=worker-1
```

This works well when there are relatively few entries to process between scheduled runs.

### Processing for a Fixed Duration

If you expect more traffic, `--max-time` lets the worker continue processing batches for a specified amount of time before shutting down.

```bash
php artisan redis-streams:work "App\Streams\BillingConsumer" --consumer=billing --max-time=50
```

For example, a worker scheduled to run every minute can use `--max-time=50` to spend most of that minute processing entries.

When scheduling a worker, use a consistent consumer name. The default name is based on the hostname and process ID, so each scheduled execution may otherwise register as a new consumer in Redis.

### Customizing a Scheduled Consumer

You can override the default worker settings directly on your consumer class.

```php
class BillingConsumer extends Consumer
{
    protected string $stream = 'orders';

    protected string $group = 'billing';

    protected string $start = '0';

    protected ?int $count = 50;

    protected ?float $ignoreOlderThan = 24;
}
```

In this example, a newly created consumer group starts at the beginning of the stream, processes entries in batches of 50, and ignores entries older than 24 hours.

## Configuration

The package provides sensible defaults, but different applications may have different processing and recovery requirements.

| Config | Environment variable | Default |
| --- | --- | --- |
| `connection` | `REDIS_STREAM_CONNECTION` | `default` |
| `block` | `REDIS_STREAM_BLOCK` | `2000` milliseconds |
| `count` | `REDIS_STREAM_COUNT` | `10` |
| `claim_after` | `REDIS_STREAM_CLAIM_AFTER` | `60000` milliseconds |
| `max_deliveries` | `REDIS_STREAM_MAX_DELIVERIES` | `5` |
| `ignore_older_than` | `REDIS_STREAM_IGNORE_OLDER_THAN` | unset |
| `dead_letter_stream` | `REDIS_STREAM_DEAD_LETTER` | `{stream}:dead` |

### Worker Settings

| Setting | Description |
| --- | --- |
| `connection` | Laravel Redis connection used by the package. |
| `block` | How long a blocking read waits for new entries, in milliseconds. |
| `count` | Number of entries requested per batch. |
| `claim_after` | Minimum idle time before a pending entry is eligible to be reclaimed, in milliseconds. |
| `max_deliveries` | Maximum delivery count before a failed entry is dead-lettered. |
| `ignore_older_than` | Maximum entry age in hours. Older entries are acknowledged without being processed. |
| `dead_letter_stream` | Destination for entries that reach the delivery limit. |

### Consumer-Level Configuration

You can override the worker defaults on individual consumer classes using the following properties:

- `$block`
- `$count`
- `$claimAfter`
- `$maxDeliveries`
- `$ignoreOlderThan`
- `$deadLetterStream`
- `$start`

This is useful when different consumers have different processing requirements.

For example, a consumer that handles long-running operations may need a higher `$claimAfter` value to prevent another worker from reclaiming an entry that is still being processed.

An empty `$deadLetterStream` disables dead-letter storage for that consumer.

An `$ignoreOlderThan` value of `0` disables age-based filtering.

A `$start` value of `'0'` starts a newly created group at the beginning of the stream. The default is `'$'`.

### Ignoring Older Entries

Not every application needs to process its entire event history.

For example, if a consumer is responsible for sending time-sensitive notifications, processing entries from several days ago may no longer be useful.

Set `REDIS_STREAM_IGNORE_OLDER_THAN` to the maximum entry age in hours. Older entries will be acknowledged without calling `handle()`.

Age is determined using the timestamp portion of the Redis stream ID. IDs that do not follow the `{milliseconds}-{sequence}` format are still processed.

Leave the setting unset to disable age-based filtering.

## Redis Client Compatibility

The package supports both PhpRedis and Predis using raw Redis commands through Laravel's existing Redis connection.

There is no separate Redis connection to maintain. Stream keys use the prefix configured on the selected connection, including an empty prefix.

### Error Handling

Predis 3.7.1 and newer can return Redis errors from `executeRaw()` through an error flag rather than throwing an exception. The package checks that flag and converts the error into an exception.

A `BUSYGROUP` error is ignored when creating a consumer group because it simply means the group already exists.

Other Redis errors, including failed acknowledgments and failed dead-letter writes, are thrown rather than silently ignored.

## Testing

The test suite requires PHP 8.2 or newer.

By default, tests use a fake Redis client, so you do not need a running Redis server.

```bash
vendor/bin/phpunit
```

### Integration Tests

If you want to run the integration tests against a real Redis server, set `REDIS_HOST`.

```bash
REDIS_HOST=127.0.0.1 vendor/bin/phpunit
```

You can select the Redis client using `REDIS_CLIENT`, with either `phpredis` or `predis`.

```bash
REDIS_HOST=127.0.0.1 REDIS_CLIENT=predis vendor/bin/phpunit
```

The integration tests use Redis database 15 and remove only the streams they create.

## Versioning

Starting with version 1.0.0, this package follows semantic versioning.

- **Patch releases** contain bug fixes.
- **Minor releases** introduce backward-compatible functionality.
- **Major releases** may introduce breaking changes.

The public API includes:

- `Stream`
- `StreamEvent`
- `Group`
- `Entry`
- `Consumer`
- `PendingMessage`
- `PendingSummary`
- `RedisStream` facade
- `redis-streams:work` Artisan command
- `redis-streams` configuration keys

Typed event entries use a `type` field and a JSON `payload`. The default dead-letter stream naming convention is `{stream}:dead`.

`StreamsClient` is the extension point for implementing a custom Redis Streams client.

## Contributing

Bug reports, suggestions, and pull requests are welcome.

If you run into an issue, please [open an issue](https://github.com/bhamner/laravel-redis-streams/issues) and include:

- Your Laravel and Redis versions.
- Whether you are using PhpRedis or Predis.
- A small code example that reproduces the problem.

Security vulnerabilities go through the private process in [SECURITY.md](SECURITY.md). Please use that process instead of a public issue.

If you would like to contribute a change:

1. Fork the repository and create a branch.
2. Add or update tests for changes that affect behavior.
3. Run `vendor/bin/phpunit`.
4. Open a pull request against `main` with a description of the change.

## License

Laravel Redis Streams is open-source software licensed under the [MIT license](LICENSE).