# Redis stream benchmark: ElastiCache + PhpRedis

Measured at package commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` plus the `Consumer` hooks `waiting`, `received`, and `acknowledged`. Those hooks were not in that commit. They are included in the package now.

The combined report is [report.md](report.md).

| | |
| --- | --- |
| Provider | ElastiCache |
| Driver | PhpRedis (`phpredis`) |
| Host | omitted |
| Scheme | TLS |

Latencies are milliseconds, measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command. Percentiles use nearest-rank (`ceil`). Throughput is acknowledged events divided by seconds from the first publish timestamp to the last acknowledgement. Both processes used `hrtime(true)` on this machine.

Handler-start includes the worker delivery-count lookup that runs before `handle()`. A batch of 10 is handled one entry at a time, so a handler sleep stacks inside the batch until more workers share it.

## probe

- Events: 200
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 1452.042 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 21
- Reads that returned before the 100 ms idle settle: 22
- Commands observed: 700

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.22 | 0.286 | 0.268 | 0.356 | 0.412 | 0.868 |
| Pickup | 0.959 | 44.36 | 48.49 | 76.47 | 79.557 | 79.862 |
| Handler-start | 1.368 | 44.631 | 48.732 | 76.681 | 79.801 | 80.083 |
| End-to-end | 1.621 | 44.881 | 48.985 | 76.898 | 80.041 | 80.297 |

## idle

- Events: 1000
- Workers: 1
- Handler delay: 0 ms
- Pace: idle
- Throughput: 9.412 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 0
- Commands observed: 7011

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.502 | 0.726 | 0.645 | 0.834 | 1.266 | 18.72 |
| Pickup | 0.592 | 0.775 | 0.71 | 0.81 | 1.034 | 18.498 |
| Handler-start | 0.96 | 1.237 | 1.103 | 1.261 | 2.349 | 38.241 |
| End-to-end | 1.207 | 1.539 | 1.369 | 1.629 | 2.9 | 58.903 |

## burst

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 1558.376 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1002
- Reads that returned before the 100 ms idle settle: 1002
- Commands observed: 34023

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.21 | 0.273 | 0.254 | 0.363 | 0.461 | 5.44 |
| Pickup | 0.762 | 1782.69 | 1726.258 | 3500.596 | 3621.339 | 3651.842 |
| Handler-start | 1.082 | 1782.94 | 1726.512 | 3500.825 | 3621.587 | 3652.062 |
| End-to-end | 1.33 | 1783.179 | 1726.72 | 3501.049 | 3621.806 | 3652.264 |

## sustained

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: sustained at 726 events/sec
- Throughput: 725.999 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 6912
- Reads that returned before the 100 ms idle settle: 6916
- Commands observed: 57675

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.234 | 0.356 | 0.313 | 0.412 | 0.845 | 28.813 |
| Pickup | 0.726 | 4.32 | 1.487 | 4.915 | 92.652 | 104.353 |
| Handler-start | 0.93 | 4.574 | 1.74 | 5.322 | 92.893 | 104.599 |
| End-to-end | 1.131 | 4.817 | 1.968 | 5.631 | 93.148 | 104.86 |

## workload-10ms

- Events: 10000
- Workers: 1
- Handler delay: 10 ms
- Pace: burst
- Throughput: 90.048 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1001
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34124

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.212 | 0.256 | 0.247 | 0.309 | 0.378 | 3.693 |
| Pickup | 0.691 | 54224.56 | 54369.152 | 103066.651 | 107386.239 | 108455.901 |
| Handler-start | 1.012 | 54224.87 | 54369.525 | 103067.132 | 107386.56 | 108456.155 |
| End-to-end | 11.463 | 54235.489 | 54380.129 | 103077.733 | 107397.076 | 108466.733 |

## slow-50ms

- Events: 10000
- Workers: 1
- Handler delay: 50 ms
- Pace: burst
- Throughput: 19.525 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1001
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34525

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.214 | 0.258 | 0.243 | 0.311 | 0.375 | 11.5 |
| Pickup | 0.728 | 254699.106 | 254634.452 | 484059.369 | 504433.767 | 509523.158 |
| Handler-start | 1.064 | 254699.453 | 254634.724 | 484059.642 | 504434.018 | 509523.41 |
| End-to-end | 51.553 | 254750.138 | 254685.349 | 484110.273 | 504484.671 | 509574.08 |

## scale-2

- Events: 10000
- Workers: 2
- Handler delay: 10 ms
- Pace: burst
- Throughput: 180.019 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1002
- Commands observed: 34416

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.21 | 0.268 | 0.241 | 0.33 | 0.695 | 13.467 |
| Pickup | 0.602 | 26575.492 | 26655.195 | 50389.201 | 52311.02 | 52829.165 |
| Handler-start | 0.931 | 26575.817 | 26655.486 | 50389.506 | 52311.304 | 52829.529 |
| End-to-end | 11.322 | 26586.414 | 26666.042 | 50400.117 | 52321.649 | 52840.287 |

## scale-4

- Events: 10000
- Workers: 4
- Handler delay: 10 ms
- Pace: burst
- Throughput: 358.581 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 997
- Reads that returned before the 100 ms idle settle: 1003
- Commands observed: 35083

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.21 | 0.281 | 0.246 | 0.373 | 0.649 | 17.47 |
| Pickup | 0.57 | 12513.741 | 12359.456 | 23784.5 | 24750.844 | 25033.317 |
| Handler-start | 0.918 | 12514.081 | 12359.847 | 23784.781 | 24751.207 | 25033.609 |
| End-to-end | 11.47 | 12524.658 | 12370.38 | 23795.267 | 24761.831 | 25044.232 |

## scale-8

- Events: 10000
- Workers: 8
- Handler delay: 10 ms
- Pace: burst
- Throughput: 722.466 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1003
- Reads that returned before the 100 ms idle settle: 1011
- Commands observed: 37421

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.211 | 0.27 | 0.253 | 0.357 | 0.462 | 9.351 |
| Pickup | 0.327 | 5492.094 | 5465.792 | 10485.004 | 10933.203 | 11089.274 |
| Handler-start | 0.558 | 5492.393 | 5466.034 | 10485.254 | 10933.484 | 11089.532 |
| End-to-end | 10.905 | 5502.853 | 5476.437 | 10495.827 | 10943.916 | 11100.001 |

## Redis PING

Independent of the stream package, on this same host and driver. 1000 sequential `PING` commands after 20 warmup commands. The first command includes connection setup and is separate from the steady-state row. Milliseconds, nearest-rank percentiles.

| | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| PING, steady state | 0.188 | 0.215 | 0.208 | 0.257 | 0.289 | 0.852 |
| First PING, including connection setup | 0.234 | | | | | |
