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

use function round;

/**
 * One process incarnation: the boot it began in and its start time on that boot.
 *
 * Two processes that share a pid do not share this, which is what makes a stale pid file
 * recognisable. The start is held in clock ticks rather than as a timestamp so that two
 * readers of the same process agree exactly instead of to the second.
 *
 * @api
 */
final readonly class ProcessStart
{
    public function __construct(
        public string $boot,
        public int $ticks,
        public int $startedAt,
    ) {}

    /**
     * The start that a procfs reading describes.
     *
     * The tick count is divided by the tick rate and subtracted from the uptime, both of which the
     * caller supplies, so this is a function of its inputs rather than of when it runs.
     *
     * @param int $now the wall clock, so the conversion can be tested without waiting for one
     */
    public static function fromProcfs(
        string $boot,
        int $ticks,
        float $uptime,
        int $hertz,
        int $now,
    ): ?self {
        if ($hertz <= 0) {
            return null;
        }

        return new self(
            boot     : $boot,
            ticks    : $ticks,
            startedAt: (int) round($now - ($uptime - ($ticks / $hertz))),
        );
    }

    public function isSameProcess(self $other): bool
    {
        return $this->boot === $other->boot && $this->ticks === $other->ticks;
    }
}
