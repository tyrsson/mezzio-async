# Benchmarks

The harness that measures this package is
[tyrsson/mezzio-async-benchmark](https://github.com/tyrsson/mezzio-async-benchmark): a Mezzio
application and the load generator, run against the scenario from
[Laravel's 2026 framework benchmark](https://github.com/laravel/laravel-framework-benchmarking-2026).

It lives in its own repository because it is an application, not a package: it has its own
`composer.json`, its own database, and its own container sizing. It was written here as T038 of
`specs/001-mezzio-async-runtime` and moved out once it worked, so the package does not ship an
application to consumers.

The recorded measurement, and what it does and does not compare against, is in
[RESULTS.md](RESULTS.md).

## Re-running it

```bash
git clone https://github.com/tyrsson/mezzio-async-benchmark
cd mezzio-async-benchmark
./run.ps1 seed
./run.ps1 up -Workers 4
./run.ps1 ramp
```

Its README fixes the scenario, the sizing and the deviations before any number is claimed.
