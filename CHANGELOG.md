# Changelog

## Unreleased

### Changed

- Supported Laravel releases are 12.77.0 and 13.46.0 or newer. Laravel 11 is no longer supported.
- Predis 3.7.1 or newer is required when Predis is the Redis client.

## 1.1.0

### Added

- Consumer lifecycle hooks for instrumentation and performance monitoring.
- Reproducible benchmark suite supporting PhpRedis and Predis.
- Published performance benchmarks across local Redis, AWS ElastiCache, and Upstash.

### Improved

- Performance documentation, including latency, throughput, and consumer scalability measurements.
- Composer distribution exclusions to keep development and benchmark files out of production installations.

### Testing

- Added tests covering consumer lifecycle hook execution and acknowledgment behavior.

## 1.0.0

- `redis-streams:work` is registered whenever the provider boots. A web request can call it through Artisan. Publishing the config file stays limited to the console.
- A PhpRedis blocking read that returns `false` with no last error is an empty reply. A timed-out `XREADGROUP BLOCK` returns that empty reply.
- The README documents the architecture, and the test workflow runs the suite against Redis on PHP 8.2, 8.3, and 8.4.

## 0.3.0 - 2026-09-29

- `redis-streams:work --max-time` exits after the given number of seconds so a scheduler can run it.
- Idle claims use `XPENDING` and `XCLAIM`, which work on Redis 5 and newer. `XAUTOCLAIM` is not required.
- PhpRedis `rawCommand` errors and Predis `executeRaw` errors are thrown. A `BUSYGROUP` error while creating a group is ignored.
- A failed claim is logged, and the worker still reads new entries.

## 0.2.0 - 2026-09-29

- Dead-letter stream `{stream}:dead`, with `dead_stream`, `dead_id`, `dead_group`, `dead_consumer`, `dead_deliveries`, `dead_error`, and `dead_failed_at`. An empty name disables it.
- `ignore_older_than` acknowledges entries older than the given hours without calling `handle()`.
- Stream keys use the connection prefix, including an empty prefix.

## 0.1.0 - 2026-09-25

- Fluent API for Redis Streams consumer groups: `Stream`, `StreamEvent`, `Group`, `Entry`, `Consumer`, and the `RedisStream` facade.
- `redis-streams:work` reads a group, acknowledges on success, and stops on `SIGTERM` or `SIGINT` when `pcntl` is loaded.
- PhpRedis and Predis through Laravel's Redis connection.
