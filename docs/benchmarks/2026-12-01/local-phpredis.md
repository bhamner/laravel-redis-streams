# Redis stream benchmark: Local Redis + PhpRedis

Measured at package commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` plus the `Consumer` hooks `waiting`, `received`, and `acknowledged`. Those hooks were not in that commit. They are included in the package now.

The combined report is [report.md](report.md).

| | |
| --- | --- |
| Provider | Local Redis |
| Driver | PhpRedis (`phpredis`) |
| Host | 127.0.0.1:6379 |
| Scheme | TCP |

Latencies are milliseconds, measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command. Percentiles use nearest-rank (`ceil`). Throughput is acknowledged events divided by seconds from the first publish timestamp to the last acknowledgement. Both processes used `hrtime(true)` on this machine.

Handler-start includes the worker delivery-count lookup that runs before `handle()`. A batch of 10 is handled one entry at a time, so a handler sleep stacks inside the batch until more workers share it.

## probe

- Events: 200
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 6414.042 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 20
- Reads that returned before the 100 ms idle settle: 21
- Commands observed: 697

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.04 | 0.064 | 0.059 | 0.091 | 0.127 | 0.358 |
| Pickup | 0.345 | 9.783 | 9.513 | 17.273 | 18.033 | 18.12 |
| Handler-start | 0.487 | 9.839 | 9.567 | 17.321 | 18.081 | 18.168 |
| End-to-end | 0.55 | 9.89 | 9.614 | 17.367 | 18.127 | 18.22 |

## idle

- Events: 1000
- Workers: 1
- Handler delay: 0 ms
- Pace: idle
- Throughput: 8.668 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 0
- Commands observed: 7011

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.205 | 0.626 | 0.581 | 1.026 | 1.42 | 2.087 |
| Pickup | 0.218 | 0.666 | 0.633 | 1.05 | 1.5 | 1.9 |
| Handler-start | 0.315 | 0.893 | 0.85 | 1.41 | 1.84 | 2.54 |
| End-to-end | 0.381 | 1.032 | 0.98 | 1.616 | 2.051 | 2.809 |

## burst

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 13681.744 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1001
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34017

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.018 | 0.028 | 0.025 | 0.051 | 0.068 | 0.702 |
| Pickup | 0.29 | 238.012 | 247.187 | 425.828 | 442.615 | 446.728 |
| Handler-start | 0.422 | 238.035 | 247.208 | 425.845 | 442.634 | 446.746 |
| End-to-end | 0.488 | 238.055 | 247.226 | 425.861 | 442.651 | 446.761 |

## sustained

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: sustained at 3207 events/sec
- Throughput: 3207.082 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 9204
- Reads that returned before the 100 ms idle settle: 9205
- Commands observed: 66831

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.019 | 0.034 | 0.031 | 0.058 | 0.083 | 0.254 |
| Pickup | 0.03 | 0.19 | 0.169 | 0.38 | 0.48 | 4.262 |
| Handler-start | 0.051 | 0.214 | 0.192 | 0.406 | 0.512 | 4.31 |
| End-to-end | 0.068 | 0.235 | 0.211 | 0.428 | 0.543 | 4.337 |

## workload-10ms

- Events: 10000
- Workers: 1
- Handler delay: 10 ms
- Pace: burst
- Throughput: 71.33 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34158

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.019 | 0.03 | 0.027 | 0.05 | 0.08 | 0.279 |
| Pickup | 0.254 | 69834.024 | 69735.793 | 132915.939 | 138486.196 | 139870.836 |
| Handler-start | 0.378 | 69834.208 | 69735.938 | 132916.08 | 138486.332 | 139870.963 |
| End-to-end | 10.918 | 69847.777 | 69751.236 | 132929.169 | 138501.288 | 139886.337 |

## slow-50ms

- Events: 10000
- Workers: 1
- Handler delay: 50 ms
- Pace: burst
- Throughput: 17.224 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34597

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.018 | 0.03 | 0.027 | 0.054 | 0.081 | 0.761 |
| Pickup | 0.318 | 290096.479 | 290089.363 | 551208.482 | 574425.95 | 580231.384 |
| Handler-start | 0.495 | 290096.679 | 290089.51 | 551208.673 | 574426.111 | 580231.547 |
| End-to-end | 59.843 | 290154.263 | 290143.263 | 551266.441 | 574481.984 | 580291.52 |

## scale-2

- Events: 10000
- Workers: 2
- Handler delay: 10 ms
- Pace: burst
- Throughput: 143.502 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1002
- Commands observed: 34227

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.018 | 0.03 | 0.027 | 0.05 | 0.073 | 0.744 |
| Pickup | 0.179 | 34677.799 | 34705.214 | 65852.996 | 68623.511 | 69367.552 |
| Handler-start | 0.302 | 34677.972 | 34705.42 | 65853.179 | 68623.647 | 69367.991 |
| End-to-end | 11.854 | 34691.478 | 34717.404 | 65866.938 | 68639.012 | 69382.613 |

## scale-4

- Events: 10000
- Workers: 4
- Handler delay: 10 ms
- Pace: burst
- Throughput: 288.493 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1004
- Commands observed: 35184

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.018 | 0.029 | 0.027 | 0.048 | 0.086 | 0.186 |
| Pickup | 0.185 | 17137.528 | 17144.502 | 32589.79 | 33971.378 | 34346.484 |
| Handler-start | 0.312 | 17137.687 | 17144.678 | 32589.924 | 33971.534 | 34346.603 |
| End-to-end | 12.596 | 17151.151 | 17157.576 | 32604.003 | 33985.508 | 34361.76 |

## scale-8

- Events: 10000
- Workers: 8
- Handler delay: 10 ms
- Pace: burst
- Throughput: 578.453 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1008
- Commands observed: 37339

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.018 | 0.029 | 0.027 | 0.05 | 0.074 | 0.194 |
| Pickup | 0.168 | 8445.716 | 8433.241 | 16067.167 | 16747.629 | 16974.834 |
| Handler-start | 0.274 | 8445.872 | 8433.359 | 16067.3 | 16747.761 | 16974.947 |
| End-to-end | 11.875 | 8459.289 | 8448.503 | 16081.416 | 16761.733 | 16987.247 |

## Redis PING

Independent of the stream package, on this same host and driver. 1000 sequential `PING` commands after 20 warmup commands. The first command includes connection setup and is separate from the steady-state row. Milliseconds, nearest-rank percentiles.

| | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| PING, steady state | 0.016 | 0.038 | 0.028 | 0.059 | 0.071 | 0.127 |
| First PING, including connection setup | 0.076 | | | | | |

## How to read this

This run used MAMP's Redis 6.2.6 at `127.0.0.1:6379` with PhpRedis. Redis 6.2 does not report group lag. A group counted as caught up when it had nothing pending and its last delivered id matched the stream's last id.

Latencies are measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command. Under these tested conditions the run observed no failed deliveries and no duplicate deliveries across 71,200 events. Every benchmark stream key was deleted afterward.

Idle reads all lasted longer than the 100 ms settle, so the worker was blocked in `XREADGROUP` before each publish. Idle handler-start p50 is 0.850 ms. Steady-state `PING` p50 on this same host and driver is 0.028 ms.

The sustained rate is half the probe's 6,414.042 events/sec, rounded down to the integer 3,207 events/sec. The consumer kept that pace: handler-start p50 was 0.192 ms.

A no-op burst on one worker reached 13,682 events/sec. That is 10,000 acknowledgements over the 0.731 seconds from the first publish timestamp to the last acknowledgement. Handler-start p50 of 247 ms is the backlog inside that window. Total scenario runtime was 6.1 seconds, including orchestration: starting the worker, waiting until it was blocked, and shutting it down. The 10 ms and 50 ms medians are events waiting behind the handler sleep. Eight workers reach 578 events/sec on the 10 ms workload.
