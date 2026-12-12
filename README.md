# webware/webware-async

[![PHP Version](https://img.shields.io/packagist/php-v/webware/webware-async)](https://packagist.org/packages/webware/webware-async)
[![Latest Version](https://img.shields.io/packagist/v/webware/webware-async)](https://packagist.org/packages/webware/webware-async)
[![License](https://img.shields.io/github/license/webinertia/webware-async)](LICENSE)
[![Continuous Integration](https://github.com/webinertia/webware-async/actions/workflows/required/webinertia/.github/.github/workflows/continuous-integration.yml/badge.svg)](https://github.com/webinertia/webware-async/actions/workflows/required/webinertia/.github/.github/workflows/continuous-integration.yml)
[![codecov](https://codecov.io/gh/webinertia/webware-async/graph/badge.svg)](https://codecov.io/gh/webinertia/webware-async)
[![Mutation testing badge](https://img.shields.io/endpoint?style=flat&url=https%3A%2F%2Fbadge-api.stryker-mutator.io%2Fgithub.com%2Fwebinertia%2Fwebware-async%2F1.0.x)](https://dashboard.stryker-mutator.io/reports/github.com/webinertia/webware-async/1.0.x)

TrueAsync HTTP server integration for Mezzio and Webware applications.

The server is `TrueAsync\HttpServer` from the `true_async_server` extension. This package maps the extension to PSR-7,
runs a Mezzio application inside it, and exposes the extension settings as configuration. The application keeps writing
idiomatic Mezzio: the pipeline, the routes and the handlers do not change, and no application code is added.

## Requirements

- PHP 8.6+
- `ext-true_async`
- `ext-true_async_server`

## Installation

```bash
composer require webware/webware-async
```

Register `Webware\Async\ConfigProvider` in `config/config.php`. It carries `#[LoadBefore(App\ConfigProvider::class)]`, so
the application provider loads after it and wins wherever both set the same key.

The attribute is read by `Webware\ConfigManager\ConfigAggregator`. Under Laminas' aggregator it is inert, so list this
provider before `App\ConfigProvider` yourself.

That is the whole application change. Nothing in `public/index.php`, `config/pipeline.php` or the route files has to move.

## Running a server

```bash
php vendor/bin/webware async:start
```

The server starts from the command line, not from `public/index.php`: that file stays as it is, for FPM and for the console.

`async:start` blocks until the server stops. Ctrl+C is the graceful stop: the request in flight is answered, the
listeners close, and the process exits 0. `SIGTERM` and `SIGQUIT` behave the same way, which is what a container
runtime and `async:stop` send.

The commands are registered under `Webware\Console\ConsoleInterface::class`. With `webware/webware-console` installed
they appear in the console menu with no further registration; the package does not require the console.

## Commands

| Command | Options | Purpose | Exit codes |
|---|---|---|---|
| `async:start` | `--workers=N`, `--host=`, `--port=`, `--hot-reload` | Starts the server through `Launcher\ServerLauncher`. Options override the configuration for this run only | 0 stopped, 1 bootstrap or bind failure, 2 configuration error |
| `async:stop` | `--timeout=N` | Sends `SIGTERM` to the pid in the pid file and waits for exit | 0 stopped, 1 not running, 3 timeout |
| `async:reload` | | Signals the server to rebuild its workers. Refused when the recorded worker count is 1 | 0 signalled, 1 not running, 4 single worker |
| `async:status` | | Prints running state, pid, worker count and listeners from the pid file | 0 running, 1 not running |

The control commands do not load the extension. They read the pid file, so they run in a plain PHP process on the same
host. Startup writes that file after the listeners are configured and removes it on shutdown, so a crashed run leaves a
stale record that the next start replaces.

## Workers

`workers` decides how the application is built.

| Setting | Application built | Reload |
|---|---|---|
| `1` (default) | in the server process, before the server starts | not available |
| `2` or more | once per worker, by the bootloader, so each worker has its own container | available |
| `auto` | as `2` or more, using `Async\available_parallelism()` | available |

One worker runs coroutines in one process: the smallest footprint, and fine for a small site. A pool trades memory for
parallelism, because every worker builds its own container. `max_workers` caps what `auto` resolves to.

## Configuration

Everything lives under the `http-server` key. The constants on `Webware\Async\ConfigProvider` name the keys.

```php
'http-server' => [
    'listeners'         => [['host' => '0.0.0.0', 'port' => 8080]],
    'workers'           => 1,
    'static'            => [['prefix' => '/assets/', 'root' => 'public/assets']],
    'hot_reload'        => ['enabled' => false, 'paths' => ['src', 'config']],
    'log'               => ['severity' => 'warn', 'sinks' => []],
],
```

| Key | Default | Meaning |
|---|---|---|
| `listeners` | one HTTP/1.1 listener on `0.0.0.0:8080` | `host`, `port`, or `path` for a unix socket, plus `protocol` and `tls` per listener |
| `workers` | `1` | see Workers |
| `max_workers` | `null` | caps `auto` |
| `keep_alive_timeout` | `30` | seconds |
| `read_timeout`, `write_timeout` | `null` | seconds, off unless set |
| `shutdown_timeout` | `10` | seconds to drain |
| `max_body_size` | `10485760` | bytes |
| `max_connections`, `max_inflight_requests` | `null` | extension limits, off unless set |
| `backpressure_target_ms` | `20` | extension backpressure target |
| `compression` | `['enabled' => true]` | plus `level`, `brotli`, `zstd`, `min_size`, `mime_types` |
| `trusted_proxies` | `[]` | forwarded header trust |
| `tls` | `null` | `certificate` and `private_key` paths |
| `static` | `[]` | see Static files |
| `hot_reload` | disabled | `paths`, `extensions`, `debounce_ms`, `max_hold_ms` |
| `stream_threshold` | `1048576` | buffered below this many bytes, streamed above it |
| `bootstrap` | skeleton files | `autoload`, `container`, `pipeline`, `routes`, resolved against the application root |
| `pid_file` | `data/async/server.pid` | written at startup, removed on shutdown |
| `log` | `severity: warn`, no sinks | native log sinks: `stderr`, `stdout` or `file`, with `format`, `category` and `level` |

The list defaults are empty in the provider, because the config aggregator appends lists instead of replacing them. The
code that reads each list applies the documented default when it is empty.

## Static files

The extension serves static files itself, so a mount costs nothing in PHP.

```php
'static' => [[
    'prefix' => '/assets/',
    'root'   => 'public/assets',
]],
```

`prefix` must start and end with `/` and must be unique. Per mount, `index`, `on_missing` (`next` falls through to the
pipeline, which is where a 404 comes from), `dotfiles` (denied by default), `symlinks`, `precompressed`, `etag`,
`cache_control`, `hide` and `mime_types` are available.

## Hot reload

```php
'hot_reload' => [
    'enabled'     => true,
    'paths'       => ['src', 'config'],
    'extensions'  => ['php'],
    'debounce_ms' => 300,
    'max_hold_ms' => 2000,
],
```

or `async:start --hot-reload` for one run. A change under a watched path makes the extension rebuild every worker, so the
next request sees the new code with no connection dropped.

Hot reload is a pool feature. With one worker the flag has no effect, and the launcher says so on stderr at startup
rather than ignoring it silently.

## Events

The package dispatches PSR-14 events through `webware-event` when the application's container has an event dispatcher:

| Event | When | Accessors |
|---|---|---|
| `ServerStartEvent` | before the server starts | `getConfig()` |
| `WorkerStartedEvent` | after a worker builds its application | `getWorkerId()` |
| `ResponseSentEvent` | after a response is emitted | `getWorkerId()`, `getMethod()`, `getPath()`, `getStatus()`, `getDurationMs()` |
| `ServerStoppedEvent` | after the server stops | `isGraceful()` |

Each worker resolves the dispatcher of its own container. Register a factory for `Phly\EventDispatcher\EventDispatcher`,
which `webware-event` aliases but does not factory, and attach listeners through the `listeners` config key.

## Errors and client disconnects

The extension cancels the handler coroutine with a 499 when a client disconnects, and Stratigility's `ErrorHandler`
catches every throwable, so a disconnect would be reported to the application's error listeners as if it were a bug.

The package replaces the error handler service with `Http\ErrorHandler`: a disconnect is answered with an
empty 499 and never reaches the listeners, while every other throwable is reported exactly as before, with the
application's own error response.

Because the service is replaced rather than decorated, an application that attaches error listeners through a delegator
must accept `Psr\Http\Server\MiddlewareInterface` instead of `Laminas\Stratigility\Middleware\ErrorHandler`, and may call
`attachListener()`, which this package forwards to the real handler:

```php
public function __invoke(ContainerInterface $container, string $name, callable $callback): MiddlewareInterface
{
    $errorHandler = $callback();
    $errorHandler->attachListener($listener);

    return $errorHandler;
}
```

## Limitations

- Forwarded headers are the application's concern. `trusted_proxies` is passed to the extension; reading the headers is
  not done for the application.
- Runtime statistics are not exposed. `HttpServer::getStats()` only works inside the server process, so `async:status`
  reports what the pid file recorded instead.
- A worker keeps its container for the life of the process, so services are long lived. Keep them stateless: there is no
  reset mechanism in v1, only the rule that per-request state belongs to the request.
- A reload is not guaranteed lossless: it rebuilds workers, and a connection being served by the worker that restarts
  can be dropped. Use the shutdown path when losslessness matters.

## Documentation

The full documentation lives in [docs/v1](docs/v1/README.md): installation, configuration, commands, workers, hot reload,
static files, events, error handling, containers, parity with mezzio-swoole, and the migration from the exploratory API.

Markdown is linted by the required workflow with `markdownlint-cli2` 0.24.2 and the repository's
`markdownlint-cli2.jsonc`, so the published documentation parses cleanly. Check a docs change before pushing it:

```bash
bin/docs-lint
```

The script uses a host install of that exact version when there is one, and otherwise runs it in `node:22-bookworm-slim`
through `wslc` or `docker`. The pinned version matters: an unpinned run reports a different set of findings.

## License

BSD-3-Clause. See [LICENSE](LICENSE).
