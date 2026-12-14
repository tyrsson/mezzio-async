<?php

declare(strict_types=1);

namespace WebwareTestIntegration\Async;

use RuntimeException;

use function clearstatcache;
use function fclose;
use function getenv;
use function is_file;
use function is_resource;
use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function random_int;
use function stream_get_contents;
use function sys_get_temp_dir;
use function unlink;
use function usleep;

/**
 * A server started as a child process for the integration suite.
 */
final class ServerProcess
{
    public const int SIGINT = 2;

    public const int SIGQUIT = 3;

    public const int SIGTERM = 15;

    public readonly int $port;

    public readonly string $pidFile;

    public readonly string $logFile;

    /** @var resource|null */
    private mixed $process = null;

    public function __construct()
    {
        $this->port = random_int(
            min: 20_000,
            max: 40_000,
        );
        $this->pidFile = sys_get_temp_dir() . "/webware-async-it-{$this->port}.pid";
        $this->logFile = sys_get_temp_dir() . "/webware-async-it-{$this->port}.log";
    }

    public function kill(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, self::SIGTERM);
            proc_close($this->process);
            $this->process = null;
        }

        clearstatcache();
        if (is_file($this->pidFile)) {
            unlink($this->pidFile);
        }

        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
    }

    /**
     * @return array{status: int, body: string, headers: list<string>, json: array<string, mixed>}
     * @throws RuntimeException
     */
    public function request(string $path, string $method = 'GET', ?string $content = null, string $headers = ''): array
    {
        return new HttpProbe($this->port)->request($path, $method, $content, $headers);
    }

    /**
     * Runs a command to completion with the same environment as the server, and returns its exit code and output.
     *
     * @param list<string> $command
     * @param array<string, string> $extra environment entries for this run
     * @return array{exit: int, output: string}
     * @throws RuntimeException
     */
    public function run(array $command, ?string $cwd = null, array $extra = []): array
    {
        $process = proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $cwd,
            $this->environment() + $extra,
        );
        if (! is_resource($process)) {
            throw new RuntimeException('The command could not be started.');
        }

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['exit' => proc_close($process), 'output' => $output];
    }

    /**
     * @throws RuntimeException
     */
    public function signal(int $signal): void
    {
        if (! is_resource($this->process)) {
            throw new RuntimeException('The server process is not running.');
        }

        proc_terminate($this->process, $signal);
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $extra
     * @param ?string $outputFile keeps the server output in this file instead of the log file
     * @throws RuntimeException
     */
    public function start(array $command, ?string $cwd = null, array $extra = [], ?string $outputFile = null): void
    {
        $output  = $outputFile ?? $this->logFile;
        $process = proc_open(
            $command,
            [1 => ['file', $output, 'a'], 2 => ['file', $output, 'a']],
            $pipes,
            $cwd,
            $this->environment() + $extra,
        );

        if (! is_resource($process)) {
            throw new RuntimeException('The server process could not be started.');
        }

        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        $this->process = $process;
    }

    /**
     * Sends SIGTERM and returns the exit code.
     *
     * @throws RuntimeException
     */
    public function stop(): int
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, self::SIGTERM);
        }

        return $this->waitForExit();
    }

    /**
     * @throws RuntimeException
     */
    public function waitForExit(): int
    {
        for ($attempt = 0; $attempt < 150; ++$attempt) {
            if (! is_resource($this->process)) {
                throw new RuntimeException('The server process is not running.');
            }

            $status = proc_get_status($this->process);
            if (! $status['running']) {
                proc_close($this->process);
                $this->process = null;

                return $status['exitcode'];
            }

            usleep(100_000);
        }

        throw new RuntimeException('The server did not exit.');
    }

    /** @throws RuntimeException */
    public function waitUntilListening(): void
    {
        new StartupWait($this->port, $this->process, $this->logFile)->wait();
    }

    /**
     * @return array<string, string>
     */
    private function environment(): array
    {
        /** @var array<string, string> $environment */
        $environment = getenv();

        return ['ASYNC_PID_FILE' => $this->pidFile] + $environment;
    }
}
