# Benchmarks

These are the numbers for SC-003: throughput and latency of a Mezzio application served by
`webware/webware-async`.

They exist to sit beside [Laravel's 2026 framework
benchmark](https://github.com/laravel/laravel-framework-benchmarking-2026), so the scenario is
that benchmark's scenario and not one chosen here. The deviations are listed below and are part
of the result.

There is no php-fpm leg. The comparison that matters is against the compiled runtimes, and a php-fpm
number measures a server nobody in this comparison deploys.

## The scenario, fixed before any number is claimed

| | |
| --- | --- |
| Endpoints | `GET /api/v1/chirps` and `GET /api/v1/chirps/{id}` |
| Feed shape | 50 rows per page, newest first, each row `{id, text, author_id, author: {id, username}}` |
| Detail shape | one row, same shape |
| Envelope | `{data, current_page, per_page, total, last_page, next_page_url, prev_page_url}` |
| Data | 10 authors, 200 chirps, seeded by `seed.sql` |
| Database | MySQL 8.4 |
| App instance | 1 vCPU, 4 GiB, no edge cache |
| Load generator | separate container, `grafana/k6`, 5 s timeout |
| Traffic mix | feed first page 50%, feed next page 20%, feed previous page 10%, detail 20% |
| Ramp profile | `ramping-arrival-rate`, 1 to 2000 RPS over 20 minutes, 200 preallocated VUs, 1500 max |
| Steady profile | 50 RPS for 5 minutes |
| Reported window | the best 10 second window of `phase=load` with no failed checks |
| Metrics | requests/s, median, p95, p99, app container RSS |

`k6/benchmark.js` is Laravel's `k6/benchmark.js` from that repository, unchanged in profile and
checks, so a run here is the same load as a run there.

## Deviations from Laravel's run

Each of these makes the comparison approximate. They are not corrected for.

1. **One physical host.** Laravel ran the app on one cloud instance and the generator on another.
   Here both run on the same 16-core workstation; the app is pinned with `--cpus=1 --memory=4g`,
   and the generator takes the rest. There is no network between them, so latency excludes
   internet round trip.
2. **Container, not a cloud VM.** 1 vCPU is a cgroup quota on a fast host, not a dedicated vCPU.
3. **PHP 8.6.1-dev**, the version the TrueAsync image ships, against Laravel's 8.5.
4. **No Cloudflare.** The original benchmark's gzip and `Vary` checks ran behind Cloudflare with
   caching bypassed; here the server has to satisfy them itself.
5. **Workers.** 4, matching Laravel's Octane configuration, plus 1 and 16 for contrast. `auto` on
   this host resolves to 16, which the 1 vCPU limit then throttles.
6. **No tuning beyond `opcache` and `xdebug.mode=off`.** `php-prod.ini` is the only change from
   the image defaults. Xdebug is compiled into the runtime image and has to be switched off
   explicitly, or the measurement includes a debugger.
7. **The detail response is not compressed.** It is about 85 bytes, and the server declines to
   compress a body that would come out larger. The generator requires gzip on every response, so
   its `gzip response encoding` check fails on the 20% of requests that are detail reads. Every
   one of those requests is still a 200 with a valid payload, which the payload checks confirm. The
   original run did not see this because Cloudflare compressed small responses. Percentiles here
   are therefore computed over `phase=load` with zero HTTP failures and every payload check
   passing; the gzip check is reported separately and never gates the window.

## Reference numbers

Laravel PHP, from the article that summarises Laravel's own run:

| Requests/s | Median | p95 | p99 | RAM |
| --- | --- | --- | --- | --- |
| 97 | 1995 ms | 2634 ms | 2707 ms | 481 MB |

Treat these as the other side of a comparison, not as a target. What this harness measured against
them is in [RESULTS.md](RESULTS.md).

## Running

Prerequisites: `wslc` on the host, with the images `trueasync/php-true-async:1.1.3-php8.6`,
`mysql:8.4` and `grafana/k6` pulled locally.

```powershell
# 1. database, seeded once
./run.ps1 seed

# 2. the application under test, pinned to 1 vCPU and 4 GiB
./run.ps1 up -Workers 4

# 3. smoke first: 50 RPS for 30 seconds, so a broken payload is not discovered 19 minutes in
./run.ps1 steady -Duration 30s

# 4. the measured runs
./run.ps1 ramp
./run.ps1 steady
```

`run.ps1` writes `results/<timestamp>-<profile>-<workers>.json` and prints the window it selected.

## What the application is

`benchmarks/app` is a Mezzio application with two handlers and one repository, served by
`webware/webware-async`. It has no templates, no sessions, and no middleware beyond the router,
which is what the applications in Laravel's benchmark have too.

`public/index.php` is there for anyone who wants to run it under a conventional server later. The
benchmark itself never uses it.
