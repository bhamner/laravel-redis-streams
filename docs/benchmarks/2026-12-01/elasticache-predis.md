# Redis stream benchmark: ElastiCache + Predis

Measured at package commit `0a2514ac659fa6d82677fe7e98b21516fd8fd0c4` plus the `Consumer` hooks `waiting`, `received`, and `acknowledged`. Those hooks were not in that commit. They are included in the package now.

The combined report is [report.md](report.md).

| | |
| --- | --- |
| Provider | ElastiCache |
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
- Throughput: 1337.171 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 22
- Reads that returned before the 100 ms idle settle: 22
- Commands observed: 702

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.221 | 0.304 | 0.277 | 0.504 | 0.554 | 0.785 |
| Pickup | 0.867 | 47.413 | 47.494 | 84.154 | 86.012 | 87.874 |
| Handler-start | 1.254 | 47.7 | 47.755 | 84.393 | 86.257 | 88.119 |
| End-to-end | 1.54 | 47.97 | 48.023 | 84.652 | 86.475 | 88.409 |

## idle

- Events: 1000
- Workers: 1
- Handler delay: 0 ms
- Pace: idle
- Throughput: 9.413 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 0
- Reads that returned before the 100 ms idle settle: 0
- Commands observed: 7013

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.545 | 0.692 | 0.639 | 0.77 | 1.971 | 10.68 |
| Pickup | 0.654 | 0.829 | 0.737 | 0.879 | 2.369 | 27.801 |
| Handler-start | 0.944 | 1.211 | 1.085 | 1.254 | 3.764 | 30.722 |
| End-to-end | 1.193 | 1.507 | 1.359 | 1.605 | 5.668 | 31.346 |

## burst

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: burst
- Throughput: 1370.939 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 996
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34022

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.206 | 0.282 | 0.257 | 0.338 | 0.47 | 11.803 |
| Pickup | 0.992 | 2321.864 | 2374.925 | 4205.881 | 4368.977 | 4428.568 |
| Handler-start | 1.454 | 2322.153 | 2375.215 | 4206.119 | 4369.244 | 4439.503 |
| End-to-end | 1.84 | 2322.418 | 2375.444 | 4206.364 | 4369.474 | 4440.208 |

## sustained

- Events: 10000
- Workers: 1
- Handler delay: 0 ms
- Pace: sustained at 668 events/sec
- Throughput: 667.966 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 6587
- Reads that returned before the 100 ms idle settle: 6591
- Commands observed: 56377

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.224 | 0.369 | 0.311 | 0.435 | 1.224 | 37.013 |
| Pickup | 0.784 | 14.519 | 1.678 | 114.483 | 290.014 | 315.536 |
| Handler-start | 1.024 | 14.816 | 1.96 | 114.719 | 290.76 | 315.938 |
| End-to-end | 1.239 | 15.093 | 2.208 | 115.944 | 291.452 | 316.45 |

## workload-10ms

- Events: 10000
- Workers: 1
- Handler delay: 10 ms
- Pace: burst
- Throughput: 89.612 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34126

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.208 | 0.251 | 0.239 | 0.307 | 0.368 | 8.355 |
| Pickup | 0.8 | 54509.033 | 54567.996 | 103596.119 | 107959.246 | 109044.069 |
| Handler-start | 1.167 | 54509.368 | 54568.269 | 103596.424 | 107959.538 | 109044.346 |
| End-to-end | 11.588 | 54520.001 | 54578.871 | 103606.994 | 107970.226 | 109054.957 |

## slow-50ms

- Events: 10000
- Workers: 1
- Handler delay: 50 ms
- Pace: burst
- Throughput: 19.463 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 997
- Reads that returned before the 100 ms idle settle: 1001
- Commands observed: 34528

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.208 | 0.26 | 0.249 | 0.318 | 0.447 | 5.099 |
| Pickup | 1.054 | 255298.369 | 254999.741 | 485598.972 | 506034.887 | 511123.719 |
| Handler-start | 1.507 | 255298.774 | 255000.022 | 485599.434 | 506035.229 | 511123.991 |
| End-to-end | 51.961 | 255349.537 | 255050.697 | 485650.054 | 506085.926 | 511174.661 |

## scale-2

- Events: 10000
- Workers: 2
- Handler delay: 10 ms
- Pace: burst
- Throughput: 178.96 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1000
- Reads that returned before the 100 ms idle settle: 1002
- Commands observed: 34261

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.21 | 0.275 | 0.25 | 0.337 | 0.641 | 15.586 |
| Pickup | 0.6 | 26570.456 | 26522.967 | 50436.246 | 52564.224 | 53090.673 |
| Handler-start | 0.976 | 26570.813 | 26523.276 | 50436.564 | 52564.489 | 53090.96 |
| End-to-end | 11.521 | 26581.424 | 26533.929 | 50447.116 | 52574.867 | 53101.56 |

## scale-4

- Events: 10000
- Workers: 4
- Handler delay: 10 ms
- Pace: burst
- Throughput: 354.236 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 999
- Reads that returned before the 100 ms idle settle: 1004
- Commands observed: 35077

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.209 | 0.259 | 0.243 | 0.344 | 0.465 | 4.945 |
| Pickup | 0.637 | 12783.867 | 12668.493 | 24299.37 | 25326.532 | 25597.337 |
| Handler-start | 1.04 | 12784.269 | 12668.991 | 24299.775 | 25326.848 | 25597.632 |
| End-to-end | 11.567 | 12794.893 | 12679.57 | 24310.198 | 25337.399 | 25608.203 |

## scale-8

- Events: 10000
- Workers: 8
- Handler delay: 10 ms
- Pace: burst
- Throughput: 711.542 events/sec
- Failed: 0
- Duplicates: 0
- Reads under 10 ms: 1003
- Reads that returned before the 100 ms idle settle: 1011
- Commands observed: 37494

| Metric | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Publish | 0.21 | 0.272 | 0.251 | 0.375 | 0.528 | 11.048 |
| Pickup | 0.398 | 5594.913 | 5583.027 | 10676.936 | 11130.826 | 11283.782 |
| Handler-start | 0.755 | 5595.268 | 5583.475 | 10677.335 | 11131.163 | 11284.097 |
| End-to-end | 11.213 | 5605.781 | 5593.969 | 10687.852 | 11141.574 | 11294.722 |

## Redis PING

Independent of the stream package, on this same host and driver. 1000 sequential `PING` commands after 20 warmup commands. The first command includes connection setup and is separate from the steady-state row. Milliseconds, nearest-rank percentiles.

| | Min | Mean | p50 | p95 | p99 | Max |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| PING, steady state | 0.184 | 0.226 | 0.21 | 0.317 | 0.369 | 0.455 |
| First PING, including connection setup | 39.075 | | | | | |
