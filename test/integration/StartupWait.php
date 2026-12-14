<?php

declare(strict_types=1);

namespace WebwareTestIntegration\Async;

use RuntimeException;

use function clearstatcache;
use function file_get_contents;
use function is_file;
use function is_resource;
use function proc_get_status;
use function sprintf;
use function usleep;

/**
 * Polls a port until the server answers, and fails at once with the server output when it exited
 * instead of listening. A start that never binds is then a message with a cause rather than a
 * thirty second silence.
 */
final readonly class StartupWait
{
    /** @param resource|null $process */
    public function __construct(
        private int $port,
        private mixed $process,
        private string $logFile,
    ) {}

    /** @throws RuntimeException */
    public function wait(int $attempts = 600): void
    {
        $probe = new HttpProbe($this->port);

        for ($attempt = 0; $attempt < $attempts; ++$attempt) {
            if ($probe->isListening()) {
                return;
            }

            $exitCode = $this->exitCode();
            if (null !== $exitCode) {
                throw new RuntimeException(sprintf(
                    'The server exited %d before it listened. It said:%s',
                    $exitCode,
                    $this->output(),
                ));
            }

            usleep(100_000);
        }

        throw new RuntimeException(sprintf('The server did not start listening. It said:%s', $this->output()));
    }

    private function exitCode(): ?int
    {
        if (! is_resource($this->process)) {
            return null;
        }

        $status = proc_get_status($this->process);

        return $status['running'] ? null : $status['exitcode'];
    }

    private function output(): string
    {
        clearstatcache();

        return is_file($this->logFile) ? "\n" . (string) file_get_contents($this->logFile) : ' nothing';
    }
}
