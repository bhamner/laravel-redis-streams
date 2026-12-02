# Redis stream benchmark: Local Redis + Predis

Measured at package commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` plus the `Consumer` hooks `waiting`, `received`, and `acknowledged`. Those hooks were not in that commit. They are included in the package now.

The combined report is [report.md](report.md).

| | |
| --- | --- |
| Provider | Local Redis |
| Driver | Predis (`predis`) |
| Host | 127.0.0.1:6379 |
| Scheme | TCP |

Latencies are milliseconds, measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command. Percentiles use nearest-rank (`ceil`). Throughput is acknowledged events divided by seconds from the first publish timestamp to the last acknowledgement. Both processes used `hrtime(true)` on this machine.

Handler-start includes the worker delivery-count lookup that runs before `handle()`. A batch of 10 is handled one entry at a time, so a handler sleep stacks inside the batch until more workers share it.

## probe

- Events: 200
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 5087.365 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 22
- Reads that returned before the 100 ms idle settle: 22
- Commands observed: 703

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.048 | 0.067 | 0.066 | 0.094 | 0.114 | 0.276 |
| Pickup | 0.264 | 12.241 | 11.494 | 24.295 | 24.892 | 25.657 |
| Handler-start | 0.451 | 12.309 | 11.562 | 24.379 | 24.949 | 25.725 |
| End-to-end | 0.535 | 12.371 | 11.62 | 24.454 | 25.016 | 25.787 |

## idle

- Events: 1000
- Workers: 1
- Handler delay: 0 ms
- Pace: idle
- Throughput: 9.014 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 0
- Commands observed: 7014

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.213 | 0.575 | 0.575 | 0.833 | 1.272 | 1.633 |
| Pickup | 0.241 | 0.644 | 0.649 | 0.957 | 1.35 | 2.008 |
| Handler-start | 0.362 | 0.888 | 0.875 | 1.312 | 1.784 | 2.935 |
| End-to-end | 0.434 | 1.032 | 0.996 | 1.527 | 2.006 | 3.064 |

## burst

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 10740.578 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1001
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34019

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.021 | 0.031 | 0.028 | 0.053 | 0.072 | 0.805 |
| Pickup | 0.466 | 314.962 | 318.565 | 583.963 | 605.967 | 611.928 |
| Handler-start | 0.637 | 314.992 | 318.591 | 583.988 | 605.993 | 611.955 |
| End-to-end | 0.715 | 315.015 | 318.612 | 584.009 | 606.015 | 611.979 |

## sustained

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: sustained at 2543 events/sec
- Throughput: 2543.089 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 9607
- Reads that returned before the 100 ms idle settle: 9608
- Commands observed: 68446

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.025 | 0.047 | 0.042 | 0.073 | 0.124 | 0.701 |
| Pickup | 0.042 | 0.209 | 0.165 | 0.442 | 1.094 | 3.847 |
| Handler-start | 0.07 | 0.247 | 0.203 | 0.483 | 1.18 | 3.877 |
| End-to-end | 0.091 | 0.275 | 0.23 | 0.514 | 1.256 | 3.901 |

## workload-10ms

- Events: 10000
- Workers: 1
- Handler delay: 10 ms
- Pace: burst
- Throughput: 79.718 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34143

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.023 | 0.039 | 0.035 | 0.064 | 0.102 | 2.126 |
| Pickup | 0.288 | 62487.381 | 62466.964 | 118744.932 | 123764.219 | 125035.303 |
| Handler-start | 0.442 | 62487.564 | 62467.179 | 118745.124 | 123764.396 | 125035.431 |
| End-to-end | 10.693 | 62499.678 | 62479.986 | 118757.359 | 123776.233 | 125047.392 |

## slow-50ms

- Events: 10000
- Workers: 1
- Handler delay: 50 ms
- Pace: burst
- Throughput: 17.309 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34598

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.023 | 0.039 | 0.034 | 0.064 | 0.104 | 1.45 |
| Pickup | 0.291 | 287078.467 | 286914.27 | 548216.31 | 571485.949 | 577277.05 |
| Handler-start | 0.411 | 287078.702 | 286914.538 | 548216.522 | 571486.204 | 577277.348 |
| End-to-end | 54.26 | 287135.939 | 286974.06 | 548267.804 | 571544.343 | 577335.272 |

## scale-2

- Events: 10000
- Workers: 2
- Handler delay: 10 ms
- Pace: burst
- Throughput: 142.498 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1002
- Commands observed: 34199

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.023 | 0.035 | 0.034 | 0.05 | 0.074 | 0.266 |
| Pickup | 0.257 | 34905.326 | 34907.689 | 66303.959 | 69092.782 | 69802.865 |
| Handler-start | 0.407 | 34905.534 | 34907.82 | 66304.115 | 69092.99 | 69803.046 |
| End-to-end | 11.445 | 34919.076 | 34920.146 | 66314.722 | 69107.289 | 69816.572 |

## scale-4

- Events: 10000
- Workers: 4
- Handler delay: 10 ms
- Pace: burst
- Throughput: 286.015 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1004
- Reads that returned before the 100 ms idle settle: 1004
- Commands observed: 35261

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.023 | 0.035 | 0.034 | 0.05 | 0.083 | 0.256 |
| Pickup | 0.188 | 17247.379 | 17241.706 | 32801.929 | 34185.832 | 34586.154 |
| Handler-start | 0.304 | 17247.57 | 17241.89 | 32802.111 | 34186.04 | 34586.399 |
| End-to-end | 12.657 | 17261.075 | 17257.092 | 32814.764 | 34200.919 | 34601.998 |

## scale-8

- Events: 10000
- Workers: 8
- Handler delay: 10 ms
- Pace: burst
- Throughput: 574.425 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1008
- Commands observed: 37360

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.023 | 0.035 | 0.034 | 0.052 | 0.076 | 0.3 |
| Pickup | 0.217 | 8472.742 | 8472.086 | 16112.482 | 16791.764 | 17033.782 |
| Handler-start | 0.348 | 8472.919 | 8472.272 | 16112.682 | 16792.023 | 17034.007 |
| End-to-end | 12.412 | 8486.352 | 8487.259 | 16127.472 | 16806.591 | 17045.7 |

## Redis PING

Independent of the stream package, on this same host and driver. 1000 sequential `PING` commands after 20 warmup commands. The first command includes connection setup and is separate from the steady-state row. Milliseconds, nearest-rank percentiles.

| | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| PING, steady state | 0.018 | 0.04 | 0.038 | 0.06 | 0.073 | 0.153 |
| First PING, including connection setup | 0.903 | | | | | |

## How to read this

This run used MAMP's Redis 6.2.6 at `127.0.0.1:6379` with Predis. Redis 6.2 does not report group lag. A group counted as caught up when it had nothing pending and its last delivered id matched the stream's last id.

Latencies are measured from the beginning of `XADD`. The publisher captures `hrtime(true)` immediately before `Stream::add()` sends the command. Under these tested conditions the run observed no failed deliveries and no duplicate deliveries across 71,200 events. Every benchmark stream key was deleted afterward.

Idle reads all lasted longer than the 100 ms settle, so the worker was blocked in `XREADGROUP` before each publish. Idle handler-start p50 is 0.875 ms. Steady-state `PING` p50 on this same host and driver is 0.038 ms.

The sustained rate is half the probe's 5,087.365 events/sec, rounded down to the integer 2,543 events/sec. The consumer kept that pace: handler-start p50 was 0.203 ms.

A no-op burst on one worker reached 10,741 events/sec. That is 10,000 acknowledgements over the 0.931 seconds from the first publish timestamp to the last acknowledgement. Handler-start p50 of 319 ms is the backlog inside that window. Total scenario runtime was 6.4 seconds, including orchestration: starting the worker, waiting until it was blocked, and shutting it down. The 10 ms and 50 ms medians are events waiting behind the handler sleep. Eight workers reach 574 events/sec on the 10 ms workload.
