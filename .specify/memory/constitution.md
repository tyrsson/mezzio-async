# Webware Async Constitution

## Shared Principles

`webware/webware-tools` is the binding provider of every shared Webware principle: CI alignment, PHPUnit strict
mode, code quality gates, naming, boundary rules, the container environment and line endings. They are defined by its
preset constitution template (`vendor/webware/webware-tools/presets/webware-alignment/templates/constitution-template.md`)
and enforced by its central `mago.toml`. This package follows them as they stand and does not restate them.

Departures, and nothing else:

- PHP is `^8.6` only, because `ext-true_async` and `ext-true_async_server` exist only for PHP 8.6. This ends when the
  extensions support an earlier version.
- The same image and commands work under Docker, Docker Compose and `wslc`, the Windows runtime that has no compose
  command, and `docs/v1/containers.md` says how.

## Package Principles

### I. Mezzio-Idiomatic Transparency (NON-NEGOTIABLE)

Installing this package into a Mezzio application changes the runtime, not the way the application is
written. A developer keeps `config/container.php`, `config/pipeline.php`, PSR-15 middleware, PSR-7 messages,
route providers (or `config/routes.php` where the application has one) and the service container exactly as
they are. No application class is required to extend, implement, or import a type from this package. Optional
opt-in interfaces (for example `StatefulServiceInterface`) are allowed because an application that never uses
them is unaffected.

The package integrates through a `ConfigProvider` and starts the server with `async:start`, which also appears
in the `webware-console` menu. The server runs the application in worker threads that share no PHP state, so the
package builds the container and application itself, once per worker at startup and on reload, from the standard
Mezzio files. Anything the host application must wire by hand is a defect in this package.

Replacing the `Laminas\HttpHandlerRunner\RequestHandlerRunnerInterface` service, so that `Application::run()` and
`public/index.php` start the server as `mezzio/mezzio-swoole` does, is an OPTIONAL convenience for a single worker.
It is not part of the baseline and is decided after `async:start` works (spec FR-001, task T041).

### II. The Extension Owns the Network

`TrueAsync\HttpServer` (`ext-true_async_server`) owns listeners, TLS, HTTP/1.1, HTTP/2, HTTP/3,
keep-alive, compression, backpressure, static files, worker threads, hot reload and the access log. This package
maps configuration onto extension objects and maps messages between the extension and PSR-7. It does not
reimplement any of those concerns in PHP.

Code that touches extension types sits behind interfaces, so the unit suite runs without the extension. Integration
tests assert the extension is loaded, so an absent extension never reads as a pass.

### III. Console Surfaces Through webware-console

Every command this package ships is a Symfony Console command in `Webware\Async\Console\`, registered
through the `commands` map under `Webware\Console\ConsoleInterface::class` in `ConfigProvider`, so
`webware-console` lists it beside every other Webware, Laminas and Mezzio command. This package registers
no `laminas-cli` entry and builds no menu of its own. A command stays runnable directly
(`php vendor/bin/webware async:start`) as well as from the menu.

### IV. Per-Request Isolation

Workers are threads, and many coroutines share one worker. State that belongs to one request MUST NOT
live in a service shared across requests. The package MUST provide the means to reset or scope
request-affine state, and MUST document which Mezzio idioms are unsafe under a long-running runtime
(for example `TemplateRendererInterface::addDefaultParam()` fed from the request). The mechanism is provisional
(spec FR-012) and is revisited when a real service shows what the right seam is.

### V. Dependency Floor

`php` is `^8.6`. `ext-true_async` and `ext-true_async_server` are required. The package depends on PSR interfaces,
`laminas/laminas-diactoros`, `symfony/console`, `php-standard-library/psl` and two Webware components at runtime:
`webware/webware-event` (the PSR-14 provider, owner decision 2026-12-08), and
`webware/webware-configmanager-provider-ordering`, which supplies the `#[LoadBefore(...)]` attribute class. The second
is a runtime dependency because an attribute whose class is not installed is never matched: the declaration is inert
unless the class is present, so `require-dev` silently did nothing.
`laminas/laminas-httphandlerrunner` is added only if the optional runner is kept.
`webware/webware-console` is development-only and suggested: composition belongs to the skeleton. Exceptions mirror
the `Webware\Core\Exception` split (configuration failures are never reported as container failures) without
depending on `webware-core`.

## Development Workflow

- Spec-driven: constitution, specify, plan, tasks and implement each land as their own branch and pull request.
- Work happens in a branch of the primary clone, never a worktree.
- Commits use Conventional Commits and carry the maintainer's identity.

## Governance

- A change to a shared principle is made in `webware-tools`, not here. A change to a package principle is made by
  pull request with a version bump.
- Where this constitution and `webware-tools` disagree, `webware-tools` wins, unless the disagreement is listed as a
  departure above.

**Version**: 1.0.0 | **Ratified**: 2026-12-08 | **Last Amended**: 2026-12-08
