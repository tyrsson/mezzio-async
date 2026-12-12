<?php

declare(strict_types=1);

namespace WebwareTest\Async;

use App\ConfigProvider as AppConfigProvider;
use Laminas\Stratigility\Middleware\ErrorHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Webware\Async\Bootstrap\Container\WorkerBootstrapFactory;
use Webware\Async\Bootstrap\WorkerBootstrap;
use Webware\Async\ConfigProvider;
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

#[CoversClass(ConfigProvider::class)]
final class ConfigProviderTest extends TestCase
{
    #[Test]
    public function defaultsAreExactlyTheDocumentedValues(): void
    {
        static::assertSame(
            [
                'listeners'              => [],
                'workers'                => 1,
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
                'trusted_proxies'        => [],
                'tls'                    => null,
                'static'                 => [],
                'hot_reload'             => [
                    'enabled'     => false,
                    'paths'       => [],
                    'extensions'  => [],
                    'debounce_ms' => 300,
                    'max_hold_ms' => 2000,
                ],
                'stream_threshold'       => 1_048_576,
                'bootstrap' => ['autoload' => null, 'container' => null, 'pipeline' => null, 'routes' => null],
                'pid_file'  => 'data/async/server.pid',
                'log'       => ['severity' => 'warn', 'sinks' => []],
            ],
            ConfigProvider::defaults(),
        );
    }

    #[Test]
    public function defaultsAreSafeForProduction(): void
    {
        $defaults = ConfigProvider::defaults();

        static::assertSame(1, $defaults[ConfigProvider::WORKERS], 'A pool is opt-in.');
        static::assertFalse($defaults[ConfigProvider::HOT_RELOAD]['enabled']);
        static::assertSame('warn', $defaults[ConfigProvider::LOG]['severity']);
        static::assertSame(
            [],
            $defaults[ConfigProvider::LISTENERS],
            'List defaults are applied by the consuming code.',
        );
    }

    #[Test]
    public function loadsBeforeTheApplicationProvider(): void
    {
        $attributes = new ReflectionClass(ConfigProvider::class)->getAttributes(LoadBefore::class);

        static::assertCount(1, $attributes);
        static::assertSame([AppConfigProvider::class], $attributes[0]->getArguments());
    }

    #[Test]
    public function registersTheServicesOnTheCommandLine(): void
    {
        $provider = new ConfigProvider();
        $config   = $provider();

        static::assertSame($provider->dependencies(), $config['dependencies']);
        static::assertSame(
            [SignallerInterface::class => PosixSignaller::class],
            $config['dependencies']['invokables'],
        );
        static::assertSame(
            [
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
            $config['dependencies']['factories'],
        );
    }

    #[Test]
    public function registersTheStartCommandWithTheConsole(): void
    {
        $config = new ConfigProvider()();

        static::assertSame(
            [
                'commands' => [
                    'async:start'  => AsyncStartCommand::class,
                    'async:stop'   => AsyncStopCommand::class,
                    'async:reload' => AsyncReloadCommand::class,
                    'async:status' => AsyncStatusCommand::class,
                ],
            ],
            $config[ConsoleInterface::class],
        );
    }

    #[Test]
    public function returnsTheDefaultsUnderTheHttpServerKey(): void
    {
        $config = new ConfigProvider()();

        static::assertSame(ConfigProvider::defaults(), $config[ConfigProvider::HTTP_SERVER]);
    }
}
