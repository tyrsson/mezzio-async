<?php

declare(strict_types=1);

namespace WebwareTestIntegration\Async\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Webware\Async\Console\AsyncReloadCommand;
use Webware\Async\Console\AsyncStatusCommand;
use Webware\Async\Console\AsyncStopCommand;
use Webware\Async\Launcher\ServerLauncher;
use Webware\Async\Process\PidFile;
use Webware\Async\Process\PidRecord;
use Webware\Async\Process\PosixSignaller;
use Webware\Async\Process\RunState;
use WebwareTestIntegration\Async\ServerProcess;

use function clearstatcache;
use function extension_loaded;
use function file_get_contents;
use function is_file;
use function posix_getpid;
use function sys_get_temp_dir;
use function unlink;
use function usleep;

use const PHP_BINARY;

/**
 * async:status, async:reload and async:stop against a real server, through the pid file and signals.
 */
#[CoversClass(AsyncStopCommand::class)]
#[CoversClass(AsyncReloadCommand::class)]
#[CoversClass(AsyncStatusCommand::class)]
#[CoversClass(ServerLauncher::class)]
#[CoversClass(RunState::class)]
#[CoversClass(PidFile::class)]
#[CoversClass(PosixSignaller::class)]
final class ServerControlTest extends TestCase
{
    private ServerProcess $server;

    #[Test]
    public function aPidThatBelongsToAnotherProcessIsReplacedAtStartup(): void
    {
        $stale = new PidFile($this->server->pidFile);
        $stale->write(new PidRecord(
            pid      : posix_getpid(),
            workers  : 1,
            listeners: [],
            boot     : 'an-earlier-boot',
            ticks    : 4_242,
        ));

        $this->start(
            workers: 1,
        );

        static::assertSame(200, $this->requestWithRetry('/ping'));
        static::assertSame(0, $this->server->stop());
    }

    #[Test]
    public function aPoolIsReportedReloadedAndStopped(): void
    {
        $this->start(
            workers: 2,
        );

        $status = $this->console('async:status');
        static::assertSame(0, $status['exit']);
        static::assertStringContainsString('Workers:   2', $status['output']);
        static::assertStringContainsString(":{$this->server->port}", $status['output']);

        static::assertTrue(is_file($this->server->pidFile));

        $reload = $this->console('async:reload');
        static::assertSame(0, $reload['exit'], $reload['output']);
        static::assertSame(200, $this->requestWithRetry('/ping'), 'The server must keep answering after a reload.');

        $stop = $this->console('async:stop');
        static::assertSame(0, $stop['exit'], $stop['output']);
        static::assertSame(0, $this->server->waitForExit());
        clearstatcache();
        clearstatcache();
        static::assertFalse(is_file($this->server->pidFile));

        static::assertSame(AsyncStatusCommand::EXIT_NOT_RUNNING, $this->console('async:status')['exit']);
        static::assertSame(AsyncStopCommand::EXIT_NOT_RUNNING, $this->console('async:stop')['exit']);
    }

    #[Test]
    public function aSecondServerCannotClaimARunningServersPidFile(): void
    {
        $this->start(
            workers: 1,
        );

        $second = $this->console('async:start', '--port=' . ($this->server->port + 1), '--workers=1');

        static::assertSame(1, $second['exit']);
        static::assertStringContainsString('already running', $second['output']);
        static::assertSame(200, $this->requestWithRetry('/ping'));
        static::assertSame(0, $this->server->stop());
    }

    #[Test]
    public function aSingleWorkerCannotBeReloadedButCanBeStopped(): void
    {
        $this->start(
            workers: 1,
        );

        $status = $this->console('async:status');
        static::assertStringContainsString('(coroutines in one process)', $status['output']);

        static::assertSame(AsyncReloadCommand::EXIT_SINGLE_WORKER, $this->console('async:reload')['exit']);
        static::assertSame(200, $this->requestWithRetry('/ping'));

        static::assertSame(0, $this->console('async:stop')['exit']);
        static::assertSame(0, $this->server->waitForExit());
    }

    #[Test]
    public function aSingleWorkerIsToldHotReloadNeedsAWorkerPool(): void
    {
        $this->start(
            workers: 1,
            extra  : ['--hot-reload'],
            output : $this->outputFile(),
        );

        static::assertSame(200, $this->requestWithRetry('/ping'));
        static::assertStringContainsString(
            'Hot reload needs a worker pool',
            (string) file_get_contents($this->outputFile()),
        );

        static::assertSame(0, $this->server->stop());
    }

    #[Test]
    public function aStalePidFileIsReplacedAtStartup(): void
    {
        $stale = new PidFile($this->server->pidFile);
        $stale->write(new PidRecord(
            pid      : 2_147_483_000,
            workers  : 1,
            listeners: [],
        ));

        $this->start(
            workers: 1,
        );

        static::assertSame(200, $this->requestWithRetry('/ping'));
        static::assertSame(0, $this->server->stop());
    }

    protected function setUp(): void
    {
        if (! extension_loaded('true_async_server')) {
            static::markTestSkipped('The true_async_server extension is required for the integration suite.');
        }

        $this->server = new ServerProcess();
    }

    protected function tearDown(): void
    {
        $this->server->kill();

        if (is_file($this->outputFile())) {
            unlink($this->outputFile());
        }
    }

    /**
     * @param list<string> $arguments
     * @return list<string>
     */
    private function command(array $arguments): array
    {
        return [PHP_BINARY, __DIR__ . '/../fixtures/Mezzio/async.php', ...$arguments];
    }

    /**
     * @return array{exit: int, output: string}
     */
    private function console(string ...$arguments): array
    {
        return $this->server->run($this->command($arguments), $this->cwd());
    }

    private function cwd(): string
    {
        return __DIR__ . '/../fixtures/skeleton';
    }

    /**
     * Where a test keeps the server output, which is discarded unless a test asks for it.
     */
    private function outputFile(): string
    {
        return sys_get_temp_dir() . "/webware-async-it-{$this->server->port}.out";
    }

    private function requestWithRetry(string $path): int
    {
        for ($attempt = 0; $attempt < 20; ++$attempt) {
            try {
                return $this->server->request($path)['status'];
            } catch (RuntimeException) {
                usleep(200_000);
            }
        }

        return 0;
    }

    private function start(int $workers, array $extra = [], ?string $output = null): void
    {
        $command = ['async:start', "--port={$this->server->port}", "--workers={$workers}", ...$extra];

        $this->server->start($this->command($command), $this->cwd(), [], $output);
        $this->server->waitUntilListening();
    }
}
