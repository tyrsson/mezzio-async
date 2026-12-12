# Contract: Configuration

Provider output, merged by the application's config aggregator.

```php
return [
    'dependencies' => [
        'factories' => [/* runner, adapter, settings, commands, listeners, bootstrap */],
        // Optional, undecided (T041): CLI-only alias of
        // \Laminas\HttpHandlerRunner\RequestHandlerRunnerInterface::class => \Webware\Async\Runner\AsyncRequestHandlerRunner::class
    ],
    \Webware\Async\ConfigProvider::HTTP_SERVER => [/* see below */],
    // PSR-14 listener registration follows webware-event's own config key, read in T031.
    \Webware\Console\ConsoleInterface::class => [
        'commands' => [
            'async:start'  => \Webware\Async\Console\AsyncStartCommand::class,
            'async:stop'   => \Webware\Async\Console\AsyncStopCommand::class,
            'async:reload' => \Webware\Async\Console\AsyncReloadCommand::class,
            'async:status' => \Webware\Async\Console\AsyncStatusCommand::class,
        ],
    ],
];
```

The `dependencies` block is returned only when `PHP_SAPI === 'cli'`. The console key and the `HttpServerConfig` defaults are always returned.

Provider ordering: declared on the provider itself with `#[Webware\ConfigManager\Attribute\LoadBefore(App\ConfigProvider::class)]`,
not by hand-editing `config/config.php`. `Webware\ConfigManager\ConfigAggregator` orders the provider list from that
attribute before merging. Laminas' aggregator does not read attributes, so there the provider is listed first instead.
`webware/webware-configmanager-provider-ordering` supplies the attribute class in `require`, because an attribute whose
class is not installed is never matched.

## `ConfigProvider::HTTP_SERVER`

The key is the string `'http-server'`, held as a constant (plain strings are forbidden by the coding standards). The
package-only keys (`bootstrap`, `pid_file`, `stream_threshold`, `reset`) are constants on `ConfigProvider` too, and may
later move under their own interfaces. The settings sit directly under the key with no nested level, and the package has
no config object of its own.

```php
\Webware\Async\ConfigProvider::HTTP_SERVER => [
    'listeners'              => [],       // empty means one HTTP/1 listener on 0.0.0.0:8080
    'workers'                => 1,        // 1 runs coroutines in one process (no pool). An int > 1 or 'auto' (the CPU count) opts into a worker pool
    'max_workers'            => null,
    'keep_alive_timeout'     => 30,
    'read_timeout'           => null,
    'write_timeout'          => null,
    'shutdown_timeout'       => 10,
    'max_body_size'          => 10_485_760,
    'max_connections'        => null,
    'max_inflight_requests'  => null,
    'backpressure_target_ms' => 20,
    'compression'            => ['enabled' => true],
    'trusted_proxies'        => [],       // extension rate limiter only, not REMOTE_ADDR
    'tls'                    => null,     // ['certificate' => path, 'private_key' => path]
    'static'                 => [],       // list of static mount arrays
    'hot_reload'             => ['enabled' => false, 'paths' => [], 'extensions' => [], 'debounce_ms' => 300, 'max_hold_ms' => 2000],   // no extensions means php
    'stream_threshold'       => 1_048_576,   // known-size bodies at or below use buffered mode, others stream
    'bootstrap'              => ['autoload' => null, 'container' => null, 'pipeline' => null, 'routes' => null],   // standard Mezzio files only; routes is optional because route providers are applied by the container
    'pid_file'               => 'data/async/server.pid',
    'log'                    => ['severity' => 'warn', 'sinks' => []],  // no sinks means one stderr sink with the pretty format. Severity is off, debug, info, warn or error (the extension's LogSeverity). Sinks are stderr, stdout or file only: no streams under a pool
],
```

Compatibility with the exploratory code: none. The old `webware-async` key with its nested `http-server` level is
replaced, so the existing `mezzio-bleeding-edge` `async.global.php` must move to the interface key (T039). The old
`hot-reload` alias and the implicit flat form are dropped.

Merging is the config aggregator's job. The package does not merge: the provider supplies scalar and map defaults, and
the aggregator appends list entries instead of replacing them, so list settings (`listeners`, `hot_reload.extensions`,
`log.sinks`) default to empty and the code that reads them applies the default above. An application replaces a list
default by setting it, since an empty list is the only default there is. The one thing the package applies itself is the
`async:start` command line options, which the aggregator cannot see because it runs first.

Environment variables are the application's concern (as in `async.global.php`). The package reads none.
