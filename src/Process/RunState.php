<?php

declare(strict_types=1);

/*
 * This file is part of the Webware Async package.
 *
 * Copyright (c) 2025-2026 Joey Smith <jsmith@webinertia.net>
 * and contributors.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Webware\Async\Process;

use Webware\Async\Exception\ProcessControlException;

use function sprintf;

/**
 * Whether a server is running on this host, according to its pid file and a liveness check.
 *
 * A pid on its own is not enough. Inside a container the server holds pid 1, which exists again
 * in every new container, so a record left by the container that has gone would look live and the
 * next start would refuse to run. The record therefore carries the boot and the start ticks of the
 * process that wrote it, and a pid whose start differs is a different process.
 */
final readonly class RunState
{
    /**
     * A record written without a start is placed by its own file timestamp, and a file timestamp can
     * be up to a second behind the write.
     */
    private const int START_SLACK = 2;

    public function __construct(
        private PidFile $pidFile,
        private SignallerInterface $signaller,
        private ProcessStartInterface $processStart = new ProcfsProcessStart(),
    ) {}

    /**
     * Records this process as the running server.
     *
     * @throws ProcessControlException when another server is already running
     */
    public function claim(PidRecord $record): void
    {
        $existing = $this->current();
        if (null !== $existing) {
            throw new ProcessControlException(sprintf(
                'A server is already running with pid %d (%s). Stop it with async:stop.',
                $existing->pid,
                $this->pidFile->path,
            ));
        }

        $this->pidFile->write($record->withStart($this->processStart->of($record->pid)));
    }

    /**
     * The recorded server, or null when none is running. A record whose process is gone is stale and is removed.
     *
     * @throws ProcessControlException
     */
    public function current(): ?PidRecord
    {
        $record = $this->pidFile->read();
        if (null === $record) {
            return null;
        }

        if ($this->isRunning($record)) {
            return $record;
        }

        $this->pidFile->remove();

        return null;
    }

    /**
     * @throws ProcessControlException
     */
    public function release(): void
    {
        $this->pidFile->remove();
    }

    public function signal(PidRecord $record, int $signal): bool
    {
        return $this->signaller->signal($record->pid, $signal);
    }

    /** @throws ProcessControlException */
    private function isRunning(PidRecord $record): bool
    {
        if (! $this->signaller->isRunning($record->pid)) {
            return false;
        }

        $start = $this->processStart->of($record->pid);
        if (null === $start) {
            return true;
        }

        if ($record->hasStart()) {
            return $record->matches($start);
        }

        $writtenAt = $this->pidFile->modifiedAt();

        return null === $writtenAt || $start->startedAt <= ($writtenAt + self::START_SLACK);
    }
}
