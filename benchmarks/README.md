# Benchmarks

This suite measures the package itself. A publisher calls `Stream::add()`. A worker runs `Consumer::once()`, including the delivery-count lookup, `handle()`, and `XACK`. It is not a raw `PING` benchmark. A separate `PING` sample is recorded on the same host and driver so the two can be compared.

Results from 2026-12-01 are published in [docs/benchmarks/2026-12-01](../docs/benchmarks/2026-12-01/report.md). Raw timing samples are written under `benchmarks/results/` and are gitignored. Publish a compressed archive of those samples with a GitHub release instead of committing them.

## Requirements

- The repository dependencies installed with Composer, including Orchestra Testbench.
- PHP 8.2 or newer.
- PhpRedis for the `phpredis` targets. Predis is installed as a dev dependency.
- A Redis 5 or newer server for the target you run.

Run the commands from the repository root.

## Targets

| Target | Provider | Driver | Environment |
| --- | --- | --- | --- |
| `local-predis` | Local Redis | Predis | `LOCAL_REDIS_HOST` (default `127.0.0.1`), `LOCAL_REDIS_PORT` (default `6379`) |
| `local-phpredis` | Local Redis | PhpRedis | Same local host and port |
| `upstash-predis` | Upstash | Predis | `UPSTASH_REDIS_HOST` or `REDIS_HOST`, plus the matching port, username, password, and URL |
| `elasticache-predis` | ElastiCache | Predis | `ELASTICACHE_REDIS_HOST`, optional port, scheme, username, password, and URL |
| `elasticache-phpredis` | ElastiCache | PhpRedis | Same ElastiCache variables |

Passwords stay in the environment. A finished run records the host, port, scheme, and client in `target.json` and in the generated report. Remove the host before publishing that report.

Set `REDIS_PREFIX` to an empty string when you want stream keys to match the names the suite uses.

## Run

```bash
vendor/bin/testbench redis-streams:benchmark --target=local-phpredis
```

One scenario:

```bash
vendor/bin/testbench redis-streams:benchmark --target=local-phpredis --scenario=idle
```

`PING` only, 1,000 steady-state samples after 20 warmup commands:

```bash
vendor/bin/testbench redis-streams:benchmark --target=local-phpredis --ping
```

Reports are written to `benchmarks/results/<target>/`.

## Scenarios

Each full run executes these scenarios in order. The sustained scenario publishes at half the probe throughput, rounded down.

| Scenario | Events | Workers | Handler | Pace |
| --- | ---: | ---: | --- | --- |
| `probe` | 200 | 1 | no-op | burst |
| `idle` | 1,000 | 1 | no-op | one event at a time, after the worker is blocked |
| `burst` | 10,000 | 1 | no-op | as fast as `XADD` returns |
| `sustained` | 10,000 | 1 | no-op | half the probe rate |
| `workload-10ms` | 10,000 | 1 | 10 ms | burst |
| `slow-50ms` | 10,000 | 1 | 50 ms | burst |
| `scale-2` | 10,000 | 2 | 10 ms | burst |
| `scale-4` | 10,000 | 4 | 10 ms | burst |
| `scale-8` | 10,000 | 8 | 10 ms | burst |

The idle scenario waits until the worker has entered `XREADGROUP BLOCK` and that status is less than one second old, then waits another 100 ms before publishing. A read that returns in under 100 ms is counted as having missed that settle.

Each run generates an identifier and puts it in the stream key, `benchmark:{runId}:events:{scenario}`. The publisher and every worker for that run use the same key. A second run gets a different identifier, so it does not delete the first run's stream.

A run holds an exclusive lock on its results directory until it finishes or fails. A second execution aimed at that same directory stops with an error and leaves the directory in place. Before publishing, the run deletes the scenario directories it is about to execute. A single-scenario run leaves the other scenario directories untouched. A run that stops early therefore cannot report leftover files from an earlier execution as its own.

## How a sample is timed

The publisher and worker share one `hrtime(true)` clock because they run on the same machine. Latencies in the report are milliseconds from the publish timestamp. Percentiles use nearest-rank (`ceil`). Throughput is acknowledged events divided by the seconds from the first publish timestamp to the last acknowledgement. That window is not the scenario's wall clock. Starting the worker and waiting until it blocks sit outside it.

| Timestamp | Recorded by |
| --- | --- |
| Publish start | The publisher, immediately before `Stream::add()` |
| Blocking-read start | `waiting()`, immediately before `XREADGROUP` |
| Entry pickup | `received()`, when the worker has the entry and before the delivery-count lookup |
| Handler start | `handle()`, at the beginning of the benchmark handler |
| Acknowledgment | `acknowledged()`, after `XACK` returns |

The published 2026-12-01 numbers were measured at commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` together with these hooks. The hooks were not in that commit. They are included in the package now. Checking out only that commit will not record handler-start or acknowledgement time.

## Consumer hooks

`waiting`, `received`, and `acknowledged` are protected methods on `Consumer`. The defaults do nothing. A subclass overrides one only when it needs the signal.

For each pass, `once()` claims idle entries and processes them, calls `waiting()`, then reads new entries and processes those. `waiting()` runs once per pass, before the blocking read, not before claimed entries.

`process()` calls `received()` first. Then:

- An entry older than the cutoff is acknowledged. `handle()` and `acknowledged()` are not called.
- An entry that has already exceeded the delivery limit is copied to the dead-letter stream, acknowledged, and passed to `failed()`. `handle()` and `acknowledged()` are not called.
- `handle()` runs. The handler-start timestamp is the first line of the benchmark handler, which is after the delivery-count lookup.
- If `handle()` returns, the worker sends `XACK`. `acknowledged()` runs only after that command returns.
- If `handle()` throws before the delivery limit, the entry stays pending and `released()` is called. `acknowledged()` is not called.
- If `handle()` throws at the delivery limit, the worker writes the dead letter, acknowledges the entry, and calls `failed()`. `acknowledged()` is not called.

A hook that throws is a normal exception from the worker. It does not acknowledge the entry by itself.

Handler-start includes the delivery-count `XPENDING` that runs before `handle()`. The worker reads up to 10 entries at a time and handles them one by one, so a handler sleep stacks inside the batch until more workers share it.

Both processes use `hrtime(true)` on the same machine. This measures one host. It does not measure clock skew between two machines.

## Publishing a run

1. Run the targets you want to keep.
2. Copy each `report.md` into `docs/benchmarks/<date>/`, named for the target.
3. Remove hostnames and credentials from the published Markdown.
4. Record the package commit the run used.
5. Leave `benchmarks/results/` out of Git. Attach a compressed archive of the raw JSON to the GitHub release.
