<?php

declare(strict_types=1);

namespace Webware\Async;

use Laminas\Stratigility\Middleware\ErrorHandler;
use Webware\Async\Bootstrap\Container\WorkerBootstrapFactory;
use Webware\Async\Bootstrap\WorkerBootstrap;
use Webware\Async\Console\AsyncReloadCommand;
use Webware\Async\Console\AsyncStartCommand;
use Webware\Async\Console\AsyncStatusCommand;
use Webware\Async\Console\AsyncStopCommand;
use Webware\Async\Console\Container\AsyncReloadCommandFactory;
use Webware\Async\Console\Container\AsyncStartCommandFactory;
use Webware\Async\Console\Container\AsyncStatusCommandFactory;
use Webware\Async\Console\Container\AsyncStopCommandFactory;
use Webware\Async\Http\Container\ErrorHandlerFactory;
use Webware\Async\Launcher\Container\ServerLauncherFactory;
use Webware\Async\Launcher\ServerLauncher;
use Webware\Async\Process\Container\PidFileFactory;
use Webware\Async\Process\Container\RunStateFactory;
use Webware\Async\Process\PidFile;
use Webware\Async\Process\PosixSignaller;
use Webware\Async\Process\RunState;
use Webware\Async\Process\SignallerInterface;
use Webware\Async\Server\Container\ServerAdapterFactory;
use Webware\Async\Server\ServerAdapterInterface;
use Webware\ConfigManager\Attribute\LoadBefore;
use Webware\Console\ConsoleInterface;

use const PHP_SAPI;

/**
 * Default configuration for the TrueAsync server integration.
 *
 * The settings live under HTTP_SERVER. Keys that are not TrueAsync\HttpServerConfig setters (STREAM_THRESHOLD,
 * BOOTSTRAP, PID_FILE) are package settings kept in the same array.
 *
 * The config aggregator appends list entries instead of replacing them, so a list default here would be joined by the
 * application's own entries. Lists therefore default to empty, and the code that reads them applies the documented
 * default when the list is empty: one HTTP/1 listener on 0.0.0.0:8080, the watch extension php, and one stderr sink.
 *
 * @mago-expect analysis:non-existent-class-like
 * @mago-expect lint:no-fully-qualified-global-class-like
 */
#[LoadBefore(\App\ConfigProvider::class)]
final class ConfigProvider
{
    public const string HTTP_SERVER            = 'http-server';
    public const string LISTENERS              = 'listeners';
    public const string WORKERS                = 'workers';
    public const string MAX_WORKERS            = 'max_workers';
    public const string KEEP_ALIVE_TIMEOUT     = 'keep_alive_timeout';
    public const string READ_TIMEOUT           = 'read_timeout';
    public const string WRITE_TIMEOUT          = 'write_timeout';
    public const string SHUTDOWN_TIMEOUT       = 'shutdown_timeout';
    public const string MAX_BODY_SIZE          = 'max_body_size';
    public const string MAX_CONNECTIONS        = 'max_connections';
    public const string MAX_INFLIGHT_REQUESTS  = 'max_inflight_requests';
    public const string BACKPRESSURE_TARGET_MS = 'backpressure_target_ms';
    public const string COMPRESSION            = 'compression';
    public const string TRUSTED_PROXIES        = 'trusted_proxies';
    public const string TLS                    = 'tls';
    public const string STATIC_MOUNTS          = 'static';
    public const string HOT_RELOAD             = 'hot_reload';
    public const string STREAM_THRESHOLD       = 'stream_threshold';
    public const string BOOTSTRAP              = 'bootstrap';
    public const string PID_FILE               = 'pid_file';
    public const string LOG                    = 'log';

    public const string WORKERS_AUTO = 'auto';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            self::LISTENERS              => [],
            self::WORKERS                => 1,
            self::MAX_WORKERS            => null,
            self::KEEP_ALIVE_TIMEOUT     => 30,
            self::READ_TIMEOUT           => null,
            self::WRITE_TIMEOUT          => null,
            self::SHUTDOWN_TIMEOUT       => 10,
            self::MAX_BODY_SIZE          => 10_485_760,
            self::MAX_CONNECTIONS        => null,
            self::MAX_INFLIGHT_REQUESTS  => null,
            self::BACKPRESSURE_TARGET_MS => 20,
            self::COMPRESSION            => ['enabled' => true],
            self::TRUSTED_PROXIES        => [],
            self::TLS                    => null,
            self::STATIC_MOUNTS          => [],
            self::HOT_RELOAD             => [
                'enabled'     => false,
                'paths'       => [],
                'extensions'  => [],
                'debounce_ms' => 300,
                'max_hold_ms' => 2000,
            ],
            self::STREAM_THRESHOLD       => 1_048_576,
            self::BOOTSTRAP => ['autoload' => null, 'container' => null, 'pipeline' => null, 'routes' => null],
            self::PID_FILE  => 'data/async/server.pid',
            self::LOG       => [
                'severity' => 'warn',
                'sinks'    => [],
            ],
        ];
    }

    /**
     * Only the command line starts a server, so the services are not registered for web requests.
     *
     * The error handler is replaced rather than delegated to, because a disconnect has to be answered before the
     * application's error listeners see it. A delegator cannot do that: the service an application's own delegator
     * receives must still be the error handler it attaches its listeners to.
     *
     * @return array{
     *     invokables: array<class-string, class-string>,
     *     factories: array<class-string, class-string>,
     * }
     */
    public function dependencies(): array
    {
        return [
            'invokables' => [
                SignallerInterface::class => PosixSignaller::class,
            ],
            'factories'  => [
                ErrorHandler::class           => ErrorHandlerFactory::class,
                ServerAdapterInterface::class => ServerAdapterFactory::class,
                ServerLauncher::class         => ServerLauncherFactory::class,
                WorkerBootstrap::class        => WorkerBootstrapFactory::class,
                AsyncStartCommand::class      => AsyncStartCommandFactory::class,
                AsyncStopCommand::class       => AsyncStopCommandFactory::class,
                AsyncReloadCommand::class     => AsyncReloadCommandFactory::class,
                AsyncStatusCommand::class     => AsyncStatusCommandFactory::class,
                PidFile::class                => PidFileFactory::class,
                RunState::class               => RunStateFactory::class,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function __invoke(): array
    {
        $config = [
            self::HTTP_SERVER       => self::defaults(),
            ConsoleInterface::class => [
                'commands' => [
                    'async:start'  => AsyncStartCommand::class,
                    'async:stop'   => AsyncStopCommand::class,
                    'async:reload' => AsyncReloadCommand::class,
                    'async:status' => AsyncStatusCommand::class,
                ],
            ],
        ];

        if ('cli' === PHP_SAPI) {
            $config['dependencies'] = $this->dependencies();
        }

        return $config;
    }
}
