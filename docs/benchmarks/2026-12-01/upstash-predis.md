# Redis stream benchmark: Upstash + Predis

Measured at package commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` plus the `Consumer` hooks `waiting`, `received`, and `acknowledged`. Those hooks were not in that commit. They are included in the package now.

The combined report is [report.md](report.md).

| | |
| --- | --- |
| Provider | Upstash |
| Driver | Predis (`predis`) |
| Host | omitted |
| Scheme | TLS |

Latencies are milliseconds, measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command. Percentiles use nearest-rank (`ceil`). Throughput is acknowledged events divided by seconds from the first publish timestamp to the last acknowledgement. Both processes used `hrtime(true)` on this machine.

Handler-start includes the worker delivery-count lookup that runs before `handle()`. A batch of 10 is handled one entry at a time, so a handler sleep stacks inside the batch until more workers share it.

## probe

- Events: 200
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 7.811 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 17
- Commands observed: 241

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 42.765 | 52.443 | 45.391 | 115.134 | 119.611 | 124.232 |
| Pickup | 85.886 | 7635.042 | 7722.234 | 14286.42 | 14904.453 | 15069.297 |
| Handler-start | 212.557 | 7694.586 | 7766.701 | 14406.938 | 15024.092 | 15114.987 |
| End-to-end | 257.344 | 7740.4 | 7815.655 | 14455.195 | 15069.684 | 15161.044 |

## idle

- Events: 1000
- Workers: 1
- Handler delay: 0 ms
- Pace: idle
- Throughput: 2.669 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 0
- Commands observed: 2004

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 40.896 | 53.973 | 44.303 | 126.703 | 151.971 | 366.442 |
| Pickup | 40.961 | 54.932 | 44.272 | 127.352 | 166.888 | 358.429 |
| Handler-start | 83.579 | 103.179 | 89.256 | 177.076 | 211.917 | 405.072 |
| End-to-end | 128.206 | 168.019 | 137.115 | 229.89 | 340.132 | 693.403 |

## burst

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 7.731 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 743
- Commands observed: 713

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 41.692 | 54.696 | 45.235 | 119.636 | 135.434 | 417.913 |
| Pickup | 75.959 | 373381.733 | 373871.99 | 708612.357 | 738539.148 | 746457.39 |
| Handler-start | 120.425 | 373435.801 | 373919.52 | 708668.647 | 738584.833 | 746503.156 |
| End-to-end | 165.965 | 373489.24 | 374030.586 | 708761.544 | 738629.715 | 746546.998 |

## sustained

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: sustained at 3 events/sec
- Throughput: 3 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 4771
- Commands observed: 19903

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 40.341 | 60.01 | 44.861 | 124.879 | 146.195 | 565.555 |
| Pickup | 40.377 | 90.393 | 60.554 | 254.472 | 429.301 | 1007.728 |
| Handler-start | 81.369 | 140.768 | 111.675 | 304.714 | 485.98 | 1050.838 |
| End-to-end | 123.471 | 193.097 | 167.396 | 364.353 | 579.272 | 1234.288 |

## workload-10ms

- Events: 10000
- Workers: 1
- Handler delay: 10 ms
- Pace: burst
- Throughput: 7.065 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 766
- Commands observed: 837

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 40.977 | 53.562 | 45.282 | 118.709 | 126.7 | 300.097 |
| Pickup | 142.21 | 440059.13 | 441828.693 | 836483.993 | 871645.656 | 879640.1 |
| Handler-start | 187.179 | 440111.746 | 441874.349 | 836528.303 | 871757.696 | 879686.238 |
| End-to-end | 247.051 | 440178.966 | 441950.649 | 836581.756 | 871811.759 | 879759.574 |

## slow-50ms

- Events: 10000
- Workers: 1
- Handler delay: 50 ms
- Pace: burst
- Throughput: 5.246 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 681
- Commands observed: 12314

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 41.095 | 53.081 | 45.205 | 118.851 | 125.133 | 279.146 |
| Pickup | 147.111 | 684306.294 | 688005.993 | 1304624.494 | 1361055.008 | 1375213.39 |
| Handler-start | 194.346 | 684356.043 | 688051.137 | 1304667.798 | 1361101.009 | 1375256.733 |
| End-to-end | 296.133 | 684475.773 | 688149.274 | 1304861.235 | 1361205.861 | 1375359.694 |

## scale-2

- Events: 10000
- Workers: 2
- Handler delay: 10 ms
- Pace: burst
- Throughput: 14.179 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 770
- Commands observed: 11249

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 40.855 | 52.998 | 45.214 | 118.612 | 124.714 | 297.974 |
| Pickup | 42.611 | 88199.745 | 88282.373 | 166593.136 | 173699.074 | 175425.187 |
| Handler-start | 86.847 | 88251.551 | 88327.376 | 166635.364 | 173742.755 | 175470.078 |
| End-to-end | 143.541 | 88318.747 | 88381.03 | 166694.387 | 173805.265 | 175588.288 |

## scale-4

- Events: 10000
- Workers: 4
- Handler delay: 10 ms
- Pace: burst
- Throughput: 18.901 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 2828
- Commands observed: 14250

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 40.867 | 52.847 | 45.194 | 118.735 | 125.077 | 161.495 |
| Pickup | 41.297 | 283.572 | 282.948 | 562.758 | 675.175 | 909.671 |
| Handler-start | 82.869 | 335.384 | 338.239 | 621.987 | 729.635 | 956.919 |
| End-to-end | 136.745 | 403.516 | 402.469 | 691.802 | 796.969 | 1033.219 |

## scale-8

- Events: 10000
- Workers: 8
- Handler delay: 10 ms
- Pace: burst
- Throughput: 18.766 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 83
- Commands observed: 12485

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 40.701 | 53.266 | 45.807 | 115.909 | 125.813 | 435.554 |
| Pickup | 40.594 | 53.014 | 45.645 | 115.702 | 125.554 | 341.769 |
| Handler-start | 82.658 | 106.457 | 92.085 | 166.301 | 179.606 | 523.646 |
| End-to-end | 136.851 | 171.171 | 150.77 | 228.322 | 245.915 | 698.199 |

## Redis PING

Independent of the stream package, on this same host and driver. 1000 sequential `PING` commands after 20 warmup commands. The first command includes connection setup and is separate from the steady-state row. Milliseconds, nearest-rank percentiles.

| | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| PING, steady state | 49.585 | 60.598 | 53.388 | 104.697 | 140.384 | 189.061 |
| First PING, including connection setup | 447.755 | | | | | |

## How to read this

Latencies are measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command, embeds that value, and the worker subtracts it. Publish latency is the duration of that same call.

Under these tested conditions the run observed no failed deliveries and no duplicate deliveries across 71,200 events. Every benchmark stream key was deleted afterward. Upstash did not return a monthly command-limit error.

"Commands observed" is the change in Redis `INFO` `total_commands_processed` during that scenario. On this database that counter is not the bill. It finished at 74,219, which is greater than the 71,200 `XADD`s and still far below the roughly 300,000 commands the publisher and worker issue. The per-scenario deltas are inconsistent with the commands sent: the 10,000-event burst shows 713. The counter was also lower at the start of this run than at the end of an earlier smoke run. The 300,000 figure is the expected total, roughly 60% of the free tier's 500,000 commands per month. Check the Upstash usage page before running the matrix again.

The separate `PING` p50 is 53.4 ms. Idle publish p50 was 44.3 ms for one `XADD`, in that same range, so the package does not add a second round trip on the publish path. Idle p50 then adds 45 ms to reach `handle()` and 48 ms more until `XACK` returns. Those gaps are the delivery-count `XPENDING` and the `XACK`.

Idle reads all lasted longer than the 100 ms settle (none of the 1,000 returned early), so the worker was blocked in `XREADGROUP` before each publish.

The sustained rate is half the probe's 7.811 events/sec, rounded down to the integer 3 events/sec.

Burst, workload, and slow-handler medians are backlog, not service time. One worker drains a no-op stream at about 7.7 events/sec. Two workers roughly double that. Four workers clear the 10 ms backlog and land near 19 events/sec. Eight workers do not go faster: mean publish time is about 53 ms, so this synchronous publisher, which waits for each `XADD` to return before sending the next, tops out near 19 events/sec. That ceiling is the publisher, not Redis. At that point handler-start p50 (92 ms) matches the idle figure (89 ms).
