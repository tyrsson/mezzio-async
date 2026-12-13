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

use Override;
use Psl\Async\Exception\CancelledException;
use Psl\File;
use Psl\File\Exception\ExceptionInterface as FileException;
use Psl\Filesystem\Exception\ExceptionInterface as FilesystemException;

use function explode;
use function is_readable;
use function posix_sysconf;
use function preg_split;
use function strrpos;
use function substr;
use function time;
use function trim;

use const POSIX_SC_CLK_TCK;

/**
 * Reads a process' start from procfs.
 *
 * The start is the tick count in `/proc/<pid>/stat`, which only means something next to the boot it
 * was counted on, so the kernel's boot id travels with it. The wall clock timestamp is derived for
 * the one caller that has only a file timestamp to compare against: the tick count is divided by the
 * tick rate the host reports and subtracted from the uptime the host reports, so no tick rate is
 * assumed.
 */
final readonly class ProcfsProcessStart implements ProcessStartInterface
{
    /**
     * Field 22 of `/proc/<pid>/stat`, counted from the state field because the command name
     * may itself contain spaces and parentheses.
     */
    private const int STARTTIME_OFFSET = 19;

    private const string DEFAULT_ROOT = '/proc';

    /**
     * @param non-empty-string $root where procfs is mounted
     * @param int|null $hertz the host's clock tick rate, read from the host when not given
     */
    public function __construct(
        private string $root = self::DEFAULT_ROOT,
        private ?int $hertz = null,
    ) {}

    #[Override]
    public function of(int $pid): ?ProcessStart
    {
        $ticks  = $this->startTicks($pid);
        $uptime = $this->uptime();
        $boot   = $this->boot();

        if (null === $ticks || null === $uptime || null === $boot) {
            return null;
        }

        return ProcessStart::fromProcfs(
            boot  : $boot,
            ticks : $ticks,
            uptime: $uptime,
            hertz : $this->hertz ?? posix_sysconf(POSIX_SC_CLK_TCK),
            now   : time(),
        );
    }

    private function boot(): ?string
    {
        $boot = $this->read("{$this->root}/sys/kernel/random/boot_id");
        if (null === $boot) {
            return null;
        }

        $boot = trim($boot);

        return '' === $boot ? null : $boot;
    }

    private function read(string $path): ?string
    {
        if (! is_readable($path)) {
            return null;
        }

        try {
            $contents = File\read($path);
        } catch (CancelledException|FileException|FilesystemException) {
            return null;
        }

        return $contents;
    }

    private function startTicks(int $pid): ?int
    {
        $stat = $this->read("{$this->root}/{$pid}/stat");
        if (null === $stat) {
            return null;
        }

        $name = strrpos(
            haystack: $stat,
            needle  : ')',
        );
        if (false === $name) {
            return null;
        }

        $fields = preg_split(
            pattern: '/\s+/',
            subject: trim(substr($stat, $name + 1)),
        );
        $ticks = $fields[self::STARTTIME_OFFSET] ?? null;

        return null === $ticks ? null : (int) $ticks;
    }

    private function uptime(): ?float
    {
        $line = $this->read("{$this->root}/uptime");
        if (null === $line) {
            return null;
        }

        $seconds = explode(
            separator: ' ',
            string   : trim($line),
        )[0];

        return '' === $seconds ? null : (float) $seconds;
    }
}
