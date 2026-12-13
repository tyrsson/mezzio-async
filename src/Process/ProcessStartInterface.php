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

/**
 * Reads the start of a process, so a recorded pid can be matched to the incarnation that wrote it.
 *
 * A pid is recycled. Inside a container the server usually holds pid 1, which exists again in
 * every new container, so "the pid is alive" cannot distinguish the running server from a
 * record left behind by the container that has gone.
 *
 * @api
 */
interface ProcessStartInterface
{
    /**
     * The process' start, or null when it cannot be read: the process is gone, or the host
     * reports process start times nowhere.
     */
    public function of(int $pid): ?ProcessStart;
}
