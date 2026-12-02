# Benchmarks, 2026-12-01

These results were measured at package commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` together with the `Consumer` hooks `waiting`, `received`, and `acknowledged`. Those hooks were not in that commit. They are included in the package now, and the suite needs them to record handler-start and acknowledgement time. The default methods do nothing. `acknowledged` runs only after `handle()` returns and `XACK` succeeds.

The suite calls the package. A publisher uses `Stream::add()`. A worker uses `Consumer::once()`, which claims idle entries, blocks in `XREADGROUP`, looks up the delivery count, runs `handle()`, and acknowledges. Hostnames and credentials are omitted. Raw JSON samples are not in this repository.

| Environment | Driver | Idle p50 | Idle p99 | Burst events/sec |
| --- | --- | ---: | ---: | ---: |
| Local Redis | PhpRedis | 0.850 ms | 1.840 ms | 13,682 |
| Local Redis | Predis | 0.875 ms | 1.784 ms | 10,741 |
| AWS ElastiCache | PhpRedis | 1.103 ms | 2.349 ms | 1,558 |
| AWS ElastiCache | Predis | 1.085 ms | 3.764 ms | 1,371 |
| Upstash | Predis | 89.256 ms | 211.917 ms | 7.7 |

The latency columns are idle handler-start: the time from the start of `XADD` to the start of `handle()` while one worker is already blocked. They are not latency under load. Burst throughput is one worker, a no-op handler, and 10,000 events, counted from the first publish timestamp to the last acknowledgement. The local PhpRedis window is 0.731 seconds. The local Predis window is 0.931 seconds. The full scenario, including starting the worker and waiting until it blocked, was 6.058 seconds for PhpRedis and 6.421 seconds for Predis. Each configuration's full tables are linked below.

## Environment

| Target | Where it ran | Scheme |
| --- | --- | --- |
| [local-phpredis](local-phpredis.md) | MAMP Redis 6.2.6 at `127.0.0.1:6379`, PhpRedis | TCP |
| [local-predis](local-predis.md) | MAMP Redis 6.2.6 at `127.0.0.1:6379`, Predis | TCP |
| [elasticache-phpredis](elasticache-phpredis.md) | ElastiCache `cache.t4g.micro` in us-east-2, client on a `t4g.small` in the same Availability Zone, PhpRedis | TLS |
| [elasticache-predis](elasticache-predis.md) | Same ElastiCache node and client, Predis | TLS |
| [upstash-predis](upstash-predis.md) | Upstash, Predis | TLS |

Recorded with the run: local Redis 6.2.6, the ElastiCache node and client sizes above, TLS on ElastiCache and Upstash, and the PhpRedis or Predis driver named in each report. PHP, the operating system, CPU, Laravel, the PhpRedis extension version, the Predis version, and the ElastiCache and Upstash server versions were not recorded.

Redis 6.2 does not report consumer-group lag. A local group counted as caught up when it had nothing pending and its last delivered id matched the stream's last id.

## What the idle numbers mean

On every target, all 1,000 idle reads stayed blocked for at least 100 ms before the publish. The worker was waiting in `XREADGROUP` when the entry arrived.

ElastiCache with PhpRedis reached `handle()` in 1.103 ms at p50 and 2.349 ms at p99. End-to-end, through `XACK`, was 1.369 ms at p50 and 2.900 ms at p99. Steady-state `PING` on that same connection was 0.208 ms at p50. A likely explanation is that most of the handler-start time is the network round trip plus the delivery-count lookup. The run did not split those two costs apart.

Local Redis is faster than that on the same machine: PhpRedis idle handler-start p50 is 0.850 ms, and steady-state `PING` p50 is 0.028 ms. Predis is close to PhpRedis on idle latency and slower on the no-op burst (10,741 events/sec against 13,682).

Upstash idle handler-start p50 is 89.256 ms. Publish p50 for one `XADD` was 44.3 ms, in the same range as `PING` (53.4 ms p50). The package did not add a second round trip on the publish path. The gap from publish to `handle()`, and from `handle()` to `XACK`, is the delivery-count lookup and the acknowledgement crossing the network again.

## Load

A burst fills the stream faster than one worker drains it, so handler-start medians in the burst tables are backlog, not service time. Local PhpRedis acknowledged 10,000 no-op events in 0.731 seconds (13,682 events/sec). Local Predis did the same in 0.931 seconds (10,741 events/sec). Those windows exclude startup. ElastiCache PhpRedis sustained 725.999 events/sec when the publisher was paced at half the probe rate. That sustained run is not the burst column. Its handler-start p99 rose from 2.349 ms idle to 92.893 ms. ElastiCache Predis sustained 667.966 events/sec, and its handler-start p99 rose from 3.764 ms idle to 290.76 ms. Upstash drained a no-op burst at 7.7 events/sec. Eight Upstash workers did not go past about 19 events/sec. A likely explanation is that this publisher waits for each `XADD` to return, and that call averaged about 53 ms. The run did not separate publisher time from Redis time.

A simulated 10 ms `usleep` on ElastiCache scaled with the worker count for both drivers. This is not an application workload:

| Workers | PhpRedis events/sec | Predis events/sec |
| ---: | ---: | ---: |
| 1 | 90.048 | 89.612 |
| 2 | 180.019 | 178.960 |
| 4 | 358.581 | 354.236 |
| 8 | 722.466 | 711.542 |

## Failures

Each configuration processed 71,200 events across the nine scenarios. Five configurations is 356,000 events, and 45 scenarios. Every published scenario reports 0 failed deliveries and 0 duplicate deliveries. The benchmark streams were deleted afterward.

That is what this benchmark suite observed. The scenarios include no-op handlers and simulated 10 ms and 50 ms workloads. It is not an exactly-once guarantee. A handler that throws, or a worker that dies before `XACK`, still leaves the entry pending for another consumer. The published scenarios did not exercise that failure path.

## Samples

The Markdown reports are the summary. The per-event timestamps stayed in the run directory and are not committed. Attach a compressed archive of that JSON to the GitHub release for this commit if the samples need to be reanalyzed.
