# Implementation Plan: Mezzio Async Runtime

**Branch**: `spec/001-mezzio-async-runtime` | **Date**: 2026-12-08 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/001-mezzio-async-runtime/spec.md`

## Summary

Make a Mezzio application run on the TrueAsync HTTP server with zero application changes. The package
starts through an `async:start` launcher, which is the only entry, and builds `TrueAsync\HttpServerConfig` from a
validated `ConfigProvider::HTTP_SERVER` config section, bridges the extension request and response to PSR-7, boots the
application inside each worker thread from the Mezzio skeleton files, and registers `async:*` Symfony
commands under `webware-console`'s config key. The existing exploratory code is replaced; its Http mappers
and configurator split are reviewed and kept where sound. Research and the mezzio-swoole parity table are in
[research.md](./research.md).

## Technical Context

**Language/Version**: PHP `^8.6` (extension floor), `config.platform.php` `8.6.0`

**Primary Dependencies**: `ext-true_async`, `ext-true_async_server`, `mezzio/mezzio` (runtime peer, not required), `laminas/laminas-diactoros` ^3.10, `psr/container`, `psr/http-message`, `psr/http-server-handler`, `psr/http-server-middleware`, `webware/webware-event`, `symfony/console` ^7.4 || ^8.0, `php-standard-library/psl` for config typing. `laminas/laminas-httphandlerrunner` is not required: there is no runner override (see research D1)

**Storage**: N/A (a pid file under a configurable runtime directory)

**Testing**: PHPUnit 13 strict. Unit suite runs without the extension. Integration suite runs in the TrueAsync image (`trueasync/php-true-async:*-php8.6`)

**Target Platform**: Linux containers only, in development (`wslc` on Windows hosts, per the container runtime rule), in CI, and in production. Native Windows is out of scope. `SO_REUSEPORT` balancing and SIGHUP reload are therefore available

**Project Type**: library (Mezzio config-provider component)

**Performance Goals**: no per-request container or pipeline construction after worker boot. Per-request overhead of the bridge is one request object, one body stream, one response write sequence

**Constraints**: no application edits for adoption. Nothing built in the main thread may be assumed present in a worker. No component-to-component `require`

**Scale/Scope**: about 45 classes in 10 namespaces, 9 user stories (3 at P1)

## Constitution Check

| Principle | Status | How the plan satisfies it |
|---|---|---|
| Shared principles (`webware-tools`) | Gap, planned | The package is only partly aligned (no `compose.yml`, `infection.json5.dist`, `codecov.yml`, `renovate.json`, `phpbench.json.dist`, baselines, `.editorconfig`, `bin/mago.bat`, `.github/copilot-instructions.md`, and no `test-coverage` or `mutation-test` scripts). T001 closes it. Container work is US9 (T043 to T045). The two departures (PHP `^8.6` only, Docker/Compose/`wslc` parity) are listed in the constitution |
| I Mezzio-idiomatic transparency | Pass | Launcher-first entry, the host wires nothing, no runner replacement (research D1). Skeleton-default worker bootstrap, no host interface, no app code |
| II Extension owns the network | Pass | Static, TLS, compression, proxies, reload and access log all delegated through `HttpServerConfig`, `StaticHandler` and log sinks. Extension types sit behind interfaces, and integration tests assert the extension is loaded (T002a) |
| III Console via webware-console | Pass | `Console\` commands registered under `ConsoleInterface::class`, no laminas-cli |
| IV Per-request isolation | Pass, provisional | `Isolation\` namespace and `StatefulServiceInterface`, documented unsafe idioms. The mechanism is revisited when a real service needs it (FR-012) |
| V Dependency floor | Pass | `webware-console` is `require-dev` plus `suggest`, confirmed by the owner in clarification 2026-12-08. Webware runtime requires: `webware-event` for PSR-14 (owner decision), and `webware-configmanager-provider-ordering` for the `#[LoadBefore]` attribute class, which is inert when it is only a dev dependency because an uninstalled attribute class is never matched |

No violations to justify.

## Project Structure

### Documentation (this feature)

```text
specs/001-mezzio-async-runtime/
|-- spec.md
|-- research.md
|-- plan.md
|-- data-model.md
|-- quickstart.md
|-- tasks.md
|-- contracts/
|   |-- configuration.md
|   |-- console.md
|   `-- events.md
`-- checklists/
    `-- requirements.md
```

### Source Code (repository root)

```text
src/
|-- ConfigProvider.php
|-- Bootstrap/
|   |-- WorkerBootstrapInterface.php
|   |-- WorkerBootstrap.php
|   |-- WorkerState.php                 # per-thread holder, successor of WorkerRuntime
|   `-- Container/WorkerBootstrapFactory.php
|-- Config/
|   `-- ServerConfigFactory.php         # array under ConfigProvider::HTTP_SERVER -> validated TrueAsync\HttpServerConfig
|-- Console/
|   |-- AsyncStartCommand.php
|   |-- AsyncStopCommand.php
|   |-- AsyncReloadCommand.php
|   |-- AsyncStatusCommand.php
|   `-- Container/                      # one factory per command
|-- Event/                              # ServerStart, WorkerStart, WorkerStop, ServerShutdown, ResponseSent
|-- Exception/                          # ExceptionInterface, ConfigurationException, ExtensionNotLoadedException, BootstrapException
|-- Http/
|   |-- RequestFactory.php              # HttpRequest -> ServerRequestInterface
|   |-- ResponseEmitter.php             # ResponseInterface -> HttpResponse, chunked
|   |-- RequestDispatcher.php           # the callable registered with addHttpHandler
|   |-- CookieParser.php, HostHeader.php, UploadedFileAdapter.php, UploadedFilesNormalizer.php   # salvaged
|   `-- Container/
|-- Isolation/
|   |-- StatefulServiceInterface.php
|   |-- StatefulServiceTracker.php
|   # no RequestContext: use the extension's Async\request_context()
|-- Listener/                           # default listeners, Listener\Container\ for factories
|-- Log/
|   `-- LogSinkMapper.php               # settings -> setLogSinks() arrays, incl. the native access category
|-- Process/
|   |-- PidFile.php
|   `-- Signaller.php
|-- Launcher/
|   |-- ServerLauncher.php              # config, bootloader, signals, start(); the only entry
|   `-- Container/ServerLauncherFactory.php
`-- Server/
    |-- ServerAdapterInterface.php      # create, addHandler, addStatic, start, stop, reload
    |-- TrueAsyncServerAdapter.php      # the only class that news up HttpServer
    `-- Container/

test/unit/                              # mirrors src/, no extension required
test/integration/                       # real server in the TrueAsync image
benchmarks/                             # phpbench or a load script for SC-003
docs/v1/                                # published with commondoc, like the rest of Webware's docs
|-- containers.md                       # docker, docker compose and wslc equivalents, BYO-image requirements
Dockerfile                              # TrueAsync base + composer, git, unzip, Mago
compose.yml                             # profiles: tooling (default), server, integration
docker/php-dev.ini                      # opcache and error settings for development and hot reload
```

**Structure Decision**: a flat Mezzio component. Console, Event and Listener placement follow the
ecosystem rules, and `Webware\Async\Async\...` is avoided. `Runtime\`, `AsyncHandlerFactoryInterface` and
`AsyncServerInitializer` are deleted.

## Design

### Startup flow, `workers = 1`

1. `async:start` gets the validated `HttpServerConfig` from `ServerConfigFactory` and asserts the extension.
2. It builds the server through `ServerAdapterInterface`, registers static mounts, dispatches
   `ServerStartEvent`, writes the pid file, and installs the SIGTERM, SIGINT and SIGQUIT handler.
3. It runs `WorkerBootstrapInterface::boot()` in the calling process (the extension runs no bootloader at
   `workers = 1`), stores the handler in `WorkerState`, and calls `start()`.

### Startup flow, `workers > 1`

Same as above, except the parent builds no application. It sets the bootloader (and, for reload,
`enableReloadOnSignal()` or `enableHotReload()`) to a closure that
calls `WorkerBootstrapInterface::boot()` in the worker and stores the resulting handler in `WorkerState`.
The registered `RequestDispatcher` reads `WorkerState`. The bootloader closure is built with no captured
objects so it survives deep copy. Settings travel as a plain array.

### Request flow

`RequestDispatcher` receives `HttpRequest` and `HttpResponse`, awaits the body, builds the PSR-7 request,
calls the pipeline handler, emits the response, resets stateful services (provisional, FR-012), and dispatches
`ResponseSentEvent`. The access record is written by the extension's own log sinks, not by this class. Pipeline
exceptions are produced by Mezzio's `ErrorHandler`. The dispatcher has no `try` of its own: it does not catch
`HttpException` or `AsyncCancellation`, and anything else that escapes is answered with 500 by the extension's
bailout firewall, which keeps the worker serving (FR-007).

### Process control

`PidFile` writes JSON (pid, worker count, listeners) after bind and deletes it on shutdown. `Signaller` sends SIGTERM for
stop, and SIGHUP for reload only when the recorded worker count is above 1. Status reads the pid file and checks
liveness. Runtime statistics are not exposed in v1.

### Risks

| Risk | Mitigation |
|---|---|
| Extension behaviour here is taken from stubs, not run | First task builds the TrueAsync image and runs a smoke test before any design hardens |
| Container thread safety (a service holds a resource that cannot be rebuilt per worker) | Documented. Bootstrap runs once per worker so no sharing occurs |
| Bootloader cannot reproduce a customised `public/index.php` | FR-004 override and the open clarification |
| `Async\available_parallelism()` over-provisions in containers | `workers` accepts an integer and a cap (`max_workers`) |
| Windows contributors cannot run the extension natively | Not a goal: everything runs in `wslc` containers (VIII) |
| Hot reload may not see edits on a virtiofs bind mount from the Windows host | Test in T002. Fallbacks: named VHD volume with native ext4, or the SIGHUP trigger |
| `compose.async.yml` in `mezzio-bleeding-edge` is a Docker Compose file and `wslc` has no compose | One service, so it maps to one `wslc run`. Docker Desktop app can also import it. See research 3b. No translation is done without asking which services are affected |
| PHP `^8.6` excludes the current CI legs below 8.6 | `webware-ci.json` already pins `["8.6"]` and passes ignore-platform flags for the extensions. Keep |

## Containers (Docker, Docker Compose and wslc)

One image, three ways to run it. The `Dockerfile` is the single source of truth, `compose.yml` is the Docker and CI
form, and `docs/v1/containers.md` carries the `docker run` and `wslc run` equivalents plus the requirements for building
an image without these files.

| Compose service (profile) | Purpose | `docker run` / `wslc run` equivalent |
|---|---|---|
| `tooling` (default) | `sleep infinity`, bind-mounts `.:/app`, Composer, PHPUnit, Mago, Infection | `run -d --name webware-async-tooling -v <repo>:/app <image> sleep infinity`, then `exec` |
| `server` (`server`) | Starts `php vendor/bin/webware async:start` on a published port, `stop_signal: SIGTERM` | `run --rm -p 8081:8080 --stop-signal SIGTERM -v <repo>:/app <image> php vendor/bin/webware async:start` |
| `integration` (`integration`) | One-shot `composer test-integration` with the extension asserted | `run --rm -v <repo>:/app <image> composer test-integration` |

Rules:

- No second service is required, so nothing depends on compose-only orchestration (health-gated start, restart policy).
- The compose file stays inside the subset the `wslc` desktop importer supports, and `docker compose config` must pass.
- The `Dockerfile` is the preset's own, copied from `webware-tools` 2.1.0 or later, which added the `BASE_IMAGE` and
  `REQUIRED_EXTENSIONS` build arguments (webware-tools PR #106). This package sets `BASE_IMAGE` to
  `trueasync/php-true-async:<pinned tag>` and `REQUIRED_EXTENSIONS` to `intl pcntl zip true_async true_async_server`.
  There is no local deviation. Because the preset `Dockerfile` is copied, not consumed from `vendor/`, `require-dev`
  moves to `webware/webware-tools ^2.1` so the version that documents `BASE_IMAGE` is the one in use.
- CI builds the image on every pull request (SC-007) and runs the integration profile.
- **Hardening conventions are binding** (owner, 2026-12-08: "not deviate from the current usage in the docker files as far the hardened approach", including quoting). This package's `Dockerfile` is the preset file, so it inherits the style, and the upstream `BASE_IMAGE` change (shipped in `webware-tools` 2.1.0) was written to it. Any edit made here MUST follow the preset's existing style, read from `presets/webware-alignment/artifacts/Dockerfile`:
  - `# syntax=docker/dockerfile:1` first line, and the same banner-comment style explaining each block.
  - Every version is a pinned `ARG` (`PHP_VERSION`, `COMPOSER_VERSION`, `XDEBUG_VERSION`), never `latest`. Composer is copied from a named stage, not installed by script. No `MAGO_VERSION` arg: Mago is derived from the `webware-tools` pin through `composer.lock`.
  - Every multi-command `RUN` starts with `set -eux;` and chains with `; \`, or `&& \` where a failure must stop the chain.
  - Every shell variable is double-quoted and braced: `"${TARGETARCH}"`, `"${MAGO_VERSION}"`, `"$(nproc)"`.
  - `apt-get install -y --no-install-recommends`, one package per line sorted alphabetically, then `apt-get clean; rm -rf /var/lib/apt/lists/*` in the same layer.
  - Downloads use `curl -fsSL`, binaries are placed with `install -m 0755`, temporary files are removed in the same `RUN`, and the tool is smoke-tested (`mago --version`).
  - Fail closed with explicit `echo "..." >&2; exit 1` on unsupported architecture, missing lock pin or missing version.
  - Extension guards use `command -v "..." >/dev/null 2>&1` and only decide whether a step is skipped on a custom base. They never swallow a failure: on the default `php:*-cli` base the same steps run and fail loudly. No `|| true`, no `curl | sh`, no unpinned `pecl install`.
  - `.dockerignore` stays as the preset ships it.
  Any deliberate departure is listed in this plan with the reason, never made silently.
- `docs/v1/containers.md` includes, for adopters: a minimal Dockerfile and compose service for their own Mezzio app, the
  required extension and ini list, the stop signal, the published port, and the root-user and bind-mount notes from
  research 3b.

## Complexity Tracking

No constitution violations.
