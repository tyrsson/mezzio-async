---

description: "Task list for the Mezzio async runtime"
---

# Tasks: Mezzio Async Runtime

**Input**: `specs/001-mezzio-async-runtime/` (spec.md, plan.md, research.md, data-model.md, contracts/)

**Tests**: Required. The shared principles in `webware-tools` set PHPUnit 13 strict mode and Infection at 95.

**Format**: `[ID] [P?] [Story] Description`. `[P]` means a different file with no dependency on an incomplete task.

## Phase 0: Prerequisites (separate specs, not part of this feature)

- [ ] T001 Run the `webware-alignment` preset as its own spec to add `Dockerfile` (with `BASE_IMAGE` set to the TrueAsync image and `REQUIRED_EXTENSIONS` extended, see T043), `compose.yml`, `infection.json5.dist`, `codecov.yml`, `renovate.json`, `phpbench.json.dist`, baselines, `.editorconfig`, `bin/mago.bat`, `.github/copilot-instructions.md`, and `test-coverage`, `mutation-test` composer scripts. Raise `require-dev` to `webware/webware-tools ^2.1` first. The upstream `BASE_IMAGE` change shipped in `webware-tools` 2.1.0 (PR #106), so no local deviation is needed
- [X] T002 Prototype run in `wslc` on the TrueAsync image against the real `mezzio-bleeding-edge` app (read-only mount). Results are in `research.md` section 3c: 24 observations, 5 of which changed the design (no `routes.php`, closure transfer limits, `ErrorHandler` swallowing cancellation, reload not strictly lossless, host-side edits not reloading on a virtiofs bind mount)
- [X] T002a Integration test guard that asserts `extension_loaded('true_async_server')` before running. Prototype printed it first, pattern confirmed
- [ ] T002b Check whether VS Code Dev Containers can drive `wslc` or `wslcd`, and whether a Dev Container restores hot reload for Windows-side saves. Until then the Dev Container recommendation is unverified
- [X] T003 Clarify session 2026-12-08 resolved the console `require` question (no `require`), FR-004 (standard files only), FR-008 (start, stop, reload, status), FR-012 (Laminas `resetState` pattern) and FR-021 (ErrorHandler delegator). FR-001 (runner override) stays open for T041

## Phase 1: Setup

- [X] T004 Delete `src/Runtime/`, `src/Console/Container/AsyncStartCommandFactory.php` and the old unit tests. Move salvage candidates (`CookieParser`, `HostHeader`, `UploadedFilesNormalizer`, `UploadedFileAdapter`, `PathResolver`) to their new namespaces. Done for the runtime, config, console and old Http bridge code. `PathResolver` is now `PathResolver`. The four Http salvage files stay where they are until Phase 4 wires them in
- [X] T005 Update `composer.json`: `webware/webware-event ^1.0@alpha` and `php-standard-library/type` in `require` (event needs `--ignore-platform-req=php` because `phly/phly-event-dispatcher` stops at PHP 8.5, so the flag is also in `webware-ci.json` `composer_options` and the integration workflow), `webware/webware-console` and `webware/provider-ordering-preprocessor` in `require-dev`. The `suggest` entries are added, and `ConfigProvider` carries `#[LoadBefore(App\ConfigProvider::class)]` (owner direction), so the application provider loads after it. Mago needs two approved `@mago-expect` lines because `App\ConfigProvider` exists only in the host. `laminas/laminas-httphandlerrunner` is added only if T041 keeps the optional runner
- [X] T006 [P] Create `Exception/` types (`ExceptionInterface`, `ConfigurationException`, `ExtensionNotLoadedException`, `BootstrapException`, `ProcessControlException`)

## Phase 2: Foundation (blocks all stories)

- [X] T007 Config shape per data-model.md under the `ConfigProvider::HTTP_SERVER` constant, plus constants for the package-only keys. No package-side config classes
- [X] T008 `Config\ServerConfigValidator` (pure `Psl\Type` validation, with `ServerConfigSchema`, `ListenerValidator`, `LogValidator`) and `Config\ServerConfigFactory`, which applies the result to a `TrueAsync\HttpServerConfig` through `ListenerConfigurator`, `CompressionConfigurator` and `LogConfigurator`. Validation is unit tested for every invalid value without the extension. Applying it is covered by the integration suite. Filesystem checks (readable certificate, existing watch paths, writable pid directory) are not in the validator: they need the application root and belong to the launcher (T012)
- [X] T009 [P] `Server\ServerAdapterInterface` and `Server\TrueAsyncServerAdapter` (the only `new HttpServer`). The adapter also owns the SIGTERM, SIGINT and SIGQUIT watchers
- [X] T010 Removed: `ServerConfigFactory` (T008) returns the `HttpServerConfig` directly, so no builder is needed
- [X] T011 `ConfigProvider` with defaults, CLI-only dependencies, and the `ConsoleInterface::class` commands map. Only `async:start` is registered so far

## Phase 3: US1 Zero-change adoption (P1) and US3 Multi-worker boot (P1)

- [X] T012 [US1] `Launcher\ServerLauncher` and its factory, single-worker path
- [X] T013 [US3] `Bootstrap\WorkerBootstrapInterface`, `WorkerBootstrap` (container, application, pipeline, then `routes.php` only if it exists), `WorkerState`; closure built without captured objects. The pool bootloader always uses the skeleton bootstrap, and the interface is used for the single-worker path. Same definition for the launcher at `workers = 1` and for every worker at `workers > 1` (FR-003, FR-004)
- [X] T014 [US3] Launcher pool path: bootloader wiring, `workers = auto`, `enableReloadOnSignal()`, bootstrap failure exits non-zero (`start()` returned `false`). Verified with a real two-worker server
- [X] T014a [US3] Launcher signal handling for `SIGTERM`, `SIGINT` and `SIGQUIT` through `HttpServer::stop()` (FR-013). Implemented in the adapter, and SIGTERM idle stop exiting 0 is tested at one and two workers. Still to test: SIGINT, SIGQUIT, and an in-flight request finishing
- [X] T015 [US1] Extension check producing `ExtensionNotLoadedException` with an actionable message (`Server\ExtensionGuard`, run by `ServerConfigFactory::create`)
- [X] T017 [US1] Integration test against two fixtures: a skeleton with `config/routes.php`, and a route-provider app with no routes file (routes applied by a container delegator, the Webware shape). Runs `async:start` from each fixture and asserts a routed page, 404, 405, a redirect and a form body with cookies (SC-001). The fixtures are minimal Mezzio apps built with the real Mezzio, router and service manager, not the `webware` host
- [X] T017a [US1] Functional smoke suite shipped with the fixtures (routed page, 404, redirect, POST form body, file upload, cookie round trip) run under the PHP built-in server and under the async server, asserting equal results (SC-002). `Process\BuiltinServerParityTest` runs both runtimes against the same fixture application (a `server.php` front controller was added for the built-in server) and compares status, body and `Location`, with the port normalised out of the 404 body. Uploads and cookies are covered by `Psr7RequestContractTest`
- [X] T017b [US1] Integration test for routed middleware, which is how a Mezzio application actually runs: `Process\RouteMiddlewareTest` proves a per-route chain runs in declared order before the handler, that a middleware can end the chain with a 401 and the handler never runs, that a route parameter reaches the handler, and that a parameter failing its constraint is a 404. Fixtures live in `fixtures/Mezzio/` (`StampMiddleware` with first and second subclasses, `GuardMiddleware`, `StampHandler`)
- [X] T018 [US3] Integration test: `workers = 2` answers from more than one worker, each with a booted container (both fixtures)
- [ ] T018a [US3] Integration test that the registered handler transfers to a pool: a pool start with the real `RequestDispatcher` succeeds, and a deliberately bad handler (a class declared inside it) is rejected at `start()` (FR-022)

## Phase 4: US2 PSR-7 fidelity (P1)

- [X] T019 [P] [US2] `Http\RequestFactory` using `getRemoteAddress`, `getRemotePort`, `isSecure`, `getCookies`, header values as single entries (the server combines duplicates), no forwarded-header handling
- [X] T020 [P] [US2] `Http\ResponseEmitter`: repeated headers, reason phrase, HEAD, 204, 304, buffered below the stream threshold and chunked above it. Tested through a real server for HEAD, redirect and a streamed body. 204 and 304 and the mid-stream abort are not yet tested
- [X] T021 [US2] `Http\RequestDispatcher` with no `try` of its own: it must not catch `HttpException` or `AsyncCancellation` and must not write a response for a failure (FR-007). It is free of class declarations (FR-022)
- [X] T021a [US2] Integration test: a handler that throws, and one that hits a fatal error, each get a 500 from the extension and the next request is answered (SC-004)
- [X] T022 [US2] Contract tests for scenarios 1 to 6 of US2, changed from interface fakes to a real server: the bridge takes the extension's own request and response objects, so faking them would mean inventing a seam the package does not need. `Process\Psr7RequestContractTest` covers query, cookies, parsed body, uploads, `REMOTE_ADDR`, `REMOTE_PORT` and forwarded headers staying uninterpreted; `Process\Psr7ResponseContractTest` covers repeated `Set-Cookie` values. 204, 304, HEAD and the 500 path are covered by `ResponseEmitterTest` and `HandlerFailureTest`
- [X] T023 [US2] Update README: remove the stale "REMOTE_ADDR not available" and scheme limitations; document that forwarded headers are the application's concern
- [ ] T023a [US2] `Http\ResponseEmitter` must not catch `HttpException` or `AsyncCancellation`; add a test proving cancellation propagates
- [X] T023b [US2] Emit with `abort()` when a streamed body fails mid-write; test both buffered and streamed modes. Pick one body mode per response, because mixing them throws. Covered by `Process\ResponseEmitterTest`, which reads the raw response: the first chunk arrives, the response is not terminated, and the worker keeps serving. The same test covers 204 and 304 carrying no body
- [X] T023c [US2] Implement the `ErrorHandler` delegator (FR-021, clarified option B) and prove it with the real `ErrorHandler` service and a client abort: the listener count seen by an application listener for a 499 disconnect is zero, an ordinary exception is still reported, and the response behaviour is unchanged. If `ErrorHandler` cannot be wrapped without changing the application's listeners, record that and document a filter instead. Done as a service replacement, per owner direction: Stratigility's `ErrorHandler` is `@final` and a delegator would hand an application's own delegator a service it cannot attach to. `ErrorHandler` builds the handler Mezzio builds, forwards `attachListener()`, answers the 499 itself and reports every other throwable. Two integration tests prove both directions, and the README documents the replaced service

## Phase 5: US4 Console (P2)

- [X] T024 [P] [US4] `Process\PidFile`, `Process\PidRecord`, `Process\RunState` and `Process\SignallerInterface` with `PosixSignaller`. The launcher claims the pid file before starting and releases it after, and refuses to start when a live server is recorded. A stale record is replaced
- [X] T025 [US4] `AsyncStartCommand`, `AsyncStopCommand`, `AsyncReloadCommand`, `AsyncStatusCommand` and factories, exit codes per contracts/console.md, including the single-worker refusal for reload (exit 4) and a pid file written as JSON. `async:start` exits 1 when another server is already running
- [X] T026 [US4] Integration test with `webware-console` installed: commands listed with no extra registration. Covered by `test/unit/Console/CommandLoaderTest.php`, which builds the console `CommandLoaderFactory` from the package config alone: all four names are listed, and a collision with `laminas-cli` is reported

## Phase 6: US5 Static and US6 Hot reload (P2)

- [X] T027 [P] [US5] Static mount entries to `StaticHandler` mapping, all policies (`StaticMountValidator`, `StaticMountConfigurator`, `StaticHandlerOptions`). Validation is unit tested. The mapping needs the extension, so it is covered by the integration suite
- [X] T028 [P] [US6] Hot reload settings mapping and the `workers = 1` notice
- [X] T029 [US5] Integration test: asset served with its content type, dotfile refused, missing file falls through to the pipeline 404, at one worker and at a pool of two
- [X] T030 [US6] Integration test: change a watched file, next request serves new code

## Phase 7: US7 Isolation and events (P3), US8 Access log (P3)

- [X] T031 [P] [US7] `Event\ServerStartEvent`, `WorkerStartedEvent`, `ResponseSentEvent` and `ServerStoppedEvent`, dispatched through `webware-event` by `EventDispatch` (package root, because the guard requires `Event\*` to be events). A worker resolves its own dispatcher, so each thread dispatches through the dispatcher of its own container. No listener factories were needed: listeners are registered through `webware-event` own `listeners` key and resolved lazily. The host must register a factory for `Phly\EventDispatcher\EventDispatcher`, which `webware-event` aliases but does not factory
- [ ] T032 [P] [US7] Provisional (owner: revisit when a real service is met). Ship an `Isolation\StateManager` modelled on `Laminas\View\HelperPluginManager::resetState()`: a service opts in by implementing an explicit contract with `resetState(): void`, the same method the Laminas view helpers use, and the manager resets the services it knows about after each response and forgets them. Owner direction 2026-12-10: a plugin manager is a container, so any service whose state must be cleared can be managed the same way, through the contract rather than a configured `service id => method` map. Build it for the first service that actually needs it, and record what that service showed about the seam. The `reset` config key and its `service id => method` fallback are REMOVED as of this decision: a key that is validated and never applied is worse than no key, and keeping services stateless is the documented rule until the manager exists
- [X] T033 [US7] Integration test: concurrent requests, no `Async\request_context()` cross-talk. `Process\ConcurrencyTest` opens sixteen overlapping requests on a two worker pool and asserts each answer carries its own token, with at least two workers answering. `T032` stays open on purpose: the package uses no request context at all, and no stateful service has been met yet, so the interface would be invented rather than derived
- [X] T034 [US8] Map `log` settings to `setLogSinks()` including an `access` category sink (native OpenTelemetry access log, no PSR-3 class), tested with one worker and with a pool: the access log file names the requests and carries OpenTelemetry attributes
- Deferred, not v1: exposing runtime statistics. `getStats()` works only inside the server process, so a separate `async:status` process cannot read it. Needs a mechanism (for example a signal that makes the server write stats to a file) before it becomes a task

## Phase 8: Polish

- [X] T036 Docs in `docs/v1/`, published with commondoc like the rest of Webware's documentation (read how a sibling such as `message-bus` lays out its docs and what commondoc expects before writing): intro, how it works, command line, considerations, static resources, hot reload, events, containers, migration from the exploratory API. Written as `README.md` plus one page per topic, with the README of the package linking to it
- [X] T037 Parity table from research.md section 5 into the docs
- [X] T038 `benchmarks/` script, a `benchmarks/README.md` fixing the scenario, hardware and container limits first, then the SC-003 measurement. The scenario is Laravel's 2026 framework benchmark scenario, so the numbers sit beside its Rust, Go and PHP rows: `benchmarks/app` is the chirps API, the load generator is theirs unchanged, and `benchmarks/RESULTS.md` carries the measurement; the harness, being an application, now lives in github.com/tyrsson/mezzio-async-benchmark and `benchmarks/README.md` points at it (1,957 req/s at the best clean 10 s window, median 54.3 ms, p99 139 ms, 71 MB RSS, 0 HTTP failures over 1.2 M requests)
- [X] T039 Prove zero-change adoption on a real application. Done in `mezzio-true-async` rather than `mezzio-bleeding-edge`: the app takes `webware/webware-async` from Packagist and adds one line to `config/config.php` for the provider, with no other code change. Verified on the TrueAsync image it already ships (`docker/async/Dockerfile`, `compose.async.yml`) with `php vendor/bin/webware async:start` as the command and no `http-server` configuration at all: all four async commands registered, the Mezzio home page 200 and a missing route 404 with templates rendered, the pid file recording pid, workers and listeners, `async:status` reading it, and `SIGTERM` stopping the server with exit 0. The run found a real skew: the app was locked to `1.0.0-alpha.1`, which predates the control commands and the pid file, which is why `1.0.0-alpha.2` was tagged and the app moved to it. The exploratory `App\Http\Runtime\AsyncApplicationBootstrap` still in `mezzio-bleeding-edge` belongs to that repository's own cleanup and is out of scope here
- [ ] T040 Run Mago format, lint, analyze, guard and Infection. Fix findings in source with no baseline additions
- [X] T041 Decision gate, after T017 and T018 pass: show the owner `async:start` working, then decide whether to add the optional `Runner\AsyncRequestHandlerRunner` (CLI-only `RequestHandlerRunnerInterface` alias so `public/index.php` starts a single-worker server) or drop it. Record the outcome in `spec.md` FR-001. If kept, add `laminas/laminas-httphandlerrunner` to `composer.json`, restore the provider ordering rule, and amend constitution principle I again. If dropped, remove the optional-runner wording everywhere. **Outcome 2026-12-10: dropped.** `async:start` is the only entry, recorded in FR-001 and research D1: production starts the server from its supervisor (systemd unit, container `CMD`, Kubernetes `command`), so a runner alias buys nothing operationally and gives `public/index.php` two lifetimes. Wording removed from `spec.md`, `plan.md` and the docs

## Phase 9: US9 Containers (P2)

- [X] T042 [US9] Build the base-image additions (Composer, git, unzip, Mago) on the TrueAsync image and run `php -m`. Done in the `webware-tools` 2.1.0 work (PR #106): built under `wslc`, extensions intact. The Docker-host and CI half is covered by T046 and T047
- [X] T043 [US9] `Dockerfile` copied from the `webware-tools` 2.1.0 preset artifact, unmodified except for the two build argument defaults: `BASE_IMAGE=trueasync/php-true-async:1.1.0-php8.6` and `REQUIRED_EXTENSIONS="intl pcntl zip true_async true_async_server"`. Verified with `git diff --no-index` against `vendor/webware/webware-tools/presets/webware-alignment/artifacts/Dockerfile`: two hunks, both the arguments. `docker/php-dev.ini` is MOUNTED by compose rather than baked in, so that diff stays clean; it targets `/etc/php.d`, which is where this base image scans additional ini files (`/usr/local/etc/php/conf.d` is ignored, verified), and it sets `opcache.validate_timestamps=1` for hot reload
- [X] T044 [US9] `compose.yml` with three services: `tooling` (default), `server` and `integration`, the last two behind profiles, `server` carrying `stop_signal: SIGTERM` and a 20 s grace period. Verified by parsing the file and by running both commands the services run under `wslc`: the fixture app served `/ping` 200 and `/missing` 404 before stopping with exit 0 on SIGTERM, and `composer test-integration` passed 56 tests with the mounted ini. `docker compose config` and a desktop-app import cannot be exercised on this machine, which has no compose command
- [X] T045 [US9] `docs/v1/containers.md`: per-service `docker run` and `wslc run` equivalents, BYO-image requirements, minimal adopter Dockerfile and compose service, root-user and bind-mount notes, hot-reload mount warning (FR-018, FR-020)
- [ ] T046 [US9] CI: build the image and run the integration profile on every pull request (SC-007). Values go in `webware-ci.json` only by a recorded spec decision
- [ ] T047 [US9] Cold-read test: someone with only Docker Compose follows `docs/v1/containers.md` and reaches a served request, then the same with only `wslc`

## Dependencies

```text
T001 -> T043, T044 (the preset Dockerfile, compose.yml and webware-tools ^2.1)
T001 -> T040 (Mago, Infection and baselines need the aligned tooling)
T004, T005, T006 -> T007 onward
T007 -> T008 -> T010 -> T012
T009 -> T012
T012, T013 -> T014 -> T014a, T018, T018a
T013 -> T025 (pid file mode comes from the launcher)
T019, T020 -> T021 -> T017, T021a, T017a
T012, T013, T014 -> T017
T024 -> T025
T017, T018 -> T041 (decision gate)
T002b -> T045 (Dev Container advice in the docs)
```

MVP: Phases 0 to 4 (US1, US2, US3). Phases 5 to 7 are independently deliverable after that.
