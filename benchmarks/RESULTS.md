# Results

Measured 2026-12-13 on this machine. Scenario, load profile and checks are Laravel's, from
[its 2026 benchmark](https://github.com/laravel/laravel-framework-benchmarking-2026); see
[README.md](README.md) for what that does and does not make comparable.

## Setup as measured

| | |
| --- | --- |
| App | `trueasync/php-true-async:1.1.3-php8.6`, PHP 8.6.1-dev, 4 workers, `--cpus=1 --memory=4g` |
| PHP settings | `opcache` on with `validate_timestamps=0`, `xdebug.mode=off`, JIT off |
| Database | `mysql:8.4` in a 2 vCPU / 4 GiB container on the same network |
| Generator | `grafana/k6`, 8 vCPU / 8 GiB, same host |
| Traffic | feed first page 50%, next page 20%, previous page 10%, detail 20% |

## Ramp, 1 to 2000 RPS over 20 minutes

Best 10 second window of `phase=load` with no failed requests and every payload check passing.
1,200,379 requests were issued in total and **none** of them failed at the HTTP level; 219
iterations (0.18%) were dropped by the generator at the top of the ramp.

| Requests/s | Median | p95 | p99 | App RSS |
| --- | --- | --- | --- | --- |
| **1,957** | **54.3 ms** | **107.4 ms** | **139.0 ms** | **71 MB** |

## Steady, 50 RPS for 5 minutes

| Requests/s | Median | p95 | p99 | App RSS |
| --- | --- | --- | --- | --- |
| 50 | 1.66 ms | 2.46 ms | 2.85 ms | 71 MB |

## Beside Laravel's published numbers

Their run, from the same scenario:

| Framework | Requests/s | Median | p95 | p99 | RAM |
| --- | --- | --- | --- | --- | --- |
| Laravel Rust | 1,774 | 65 ms | 112 ms | 137 ms | 179 MB |
| Rocket (Rust) | 1,623 | 110 ms | 173 ms | 213 ms | 146 MB |
| Beego (Go) | 1,596 | 275 ms | 685 ms | 940 ms | 159 MB |
| Rails | 253 | 121 ms | 264 ms | 283 ms | 252 MB |
| Django | 183 | 689 ms | 946 ms | 987 ms | 147 MB |
| Laravel PHP (Octane, FrankenPHP) | 97 | 1,995 ms | 2,634 ms | 2,707 ms | 481 MB |
| **Mezzio on webware-async** | **1,957** | **54 ms** | **107 ms** | **139 ms** | **71 MB** |

## What to take from this, and what not to

- The app and the generator ran on the same host, so these latencies exclude an internet round
  trip. Laravel's numbers include one. The throughput figure is the more transferable of the two.
- The app container has a 1 CPU quota on a 16 core host; Laravel's had a dedicated vCPU on a cloud
  instance. A quota is not the same thing as a slow core.
- Their PHP row is Octane on FrankenPHP, not php-fpm, and their application is Eloquent on top of
  that. This application is two handlers over two queries.
- The gzip check fails on the 20% of requests that read a single chirp, because the response is
  about 85 bytes and the server will not compress a body that would grow. Every one of those
  requests was a 200 with a valid payload. See README.md, deviation 7.

## Reproducing

```powershell
./run.ps1 seed
./run.ps1 up -Workers 4
./run.ps1 steady
./run.ps1 ramp
```

Samples land in `results/`, one `.json.gz` per run, and `run.ps1 analyse` recomputes each window.
