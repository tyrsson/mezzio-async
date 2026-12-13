# Commands

| Command | Options | Purpose | Exit codes |
|---|---|---|---|
| `async:start` | `--workers=N`, `--host=`, `--port=`, `--hot-reload` | Starts the server through `Launcher\ServerLauncher` | 0 stopped, 1 bootstrap or bind failure, 2 configuration error |
| `async:stop` | `--timeout=N` | Sends `SIGTERM` to the recorded pid and waits for exit | 0 stopped, 1 not running, 3 timeout |
| `async:reload` | | Signals the server to rebuild its workers | 0 signalled, 1 not running, 4 single worker |
| `async:status` | | Prints running state, pid, worker count and listeners | 0 running, 1 not running |

## Starting

```bash
php vendor/bin/webware async:start
php vendor/bin/webware async:start --port=9000 --workers=4
php vendor/bin/webware async:start --hot-reload
```

`async:start` blocks until the server stops. The options override the configuration for that run only: they do not write
anything back to the configuration files.

## Running in production

A long running server is started by its supervisor, not by a web server. Whether that is a systemd unit, a container
`CMD`, a Kubernetes `command`, or a compose `command:`, the command is the same one used locally:

```bash
php vendor/bin/webware async:start
```

What the supervisor needs from the process, and what `async:start` gives it:

| Requirement | `async:start` |
|---|---|
| runs in the foreground, never daemonizes | yes, it blocks |
| logs to stdout and stderr | yes, and the extension log sinks write where they are told |
| stops on `SIGTERM` | yes, drains first and exits 0 |
| one process per container | yes, the worker pool lives inside that process |
| a way to make it reload | `SIGHUP`, or `async:reload` against the pid file |

Set `stop_grace_period` (compose) or `TimeoutStopSec` (systemd) above `shutdown_timeout`, so the drain finishes before
the runtime escalates to `SIGKILL`. Leave hot reload off in production: it watches files, and nothing should be editing
them there.

`public/index.php` is not involved. It stays in the repository for FPM and for the console, and no application code is
added to it.

## Stopping

Ctrl+C in the terminal where the server runs is the normal stop, and it is graceful: `SIGINT` is caught, the listeners
close, the request in flight completes, and the process exits 0. `SIGTERM` and `SIGQUIT` do the same, which covers
`docker stop`, `wslc stop` and signals from a supervisor.

When the terminal is gone, stop the server from anywhere on the same host:

```bash
php vendor/bin/webware async:stop
```

That command is a separate process, so it cannot reach the running server's `HttpServer` object. It reads the pid file
and sends a signal; the server process owns the graceful shutdown.

## Reloading

```bash
php vendor/bin/webware async:reload
```

Reload restarts the workers while the listeners stay open, so a client does not have to reconnect. It is a pool feature:
with one worker the command exits 4 and says so, because there is no second worker to hand traffic to. In development,
hot reload is usually the better tool.

A reload is not guaranteed lossless: a request being served by a worker that restarts can be dropped. When nothing may
be lost, stop and start instead.

## Status

```bash
php vendor/bin/webware async:status
```

Prints what the pid file recorded: pid, worker count and listeners. Runtime counters are not available, because
`HttpServer::getStats()` only works inside the server process.

## The pid file

`pid_file` defaults to `data/async/server.pid`, and the record is JSON:

```json
{
  "pid": 4821,
  "workers": 4,
  "listeners": ["0.0.0.0:8080"],
  "boot": "5a6c94aa-e202-4535-b044-257eb16f9359",
  "ticks": 15232662
}
```

`boot` and `ticks` identify the process that wrote the record: the boot the kernel is running, and where in that boot
the process began, in clock ticks. They are there because a pid on its own does not identify a process. The kernel
reuses pids, and inside a container the server normally holds pid 1, which exists again in every new container, so "the
pid is alive" cannot tell the running server apart from a record the previous container left behind. The liveness check
requires the recorded pid to be alive *and* to have the same start, so such a record is replaced rather than honoured. A
record written before these fields existed is placed by its own file timestamp instead.

The record is written after the configuration is applied and removed on shutdown. A crashed run, a restarted container
or a recycled pid all leave a stale record that the next start replaces; no manual cleanup is needed. A second
`async:start` while one is running exits 1 with "already running".

The control commands do not load the extension. They read the pid file, so they work in a plain PHP process on the same
host.
