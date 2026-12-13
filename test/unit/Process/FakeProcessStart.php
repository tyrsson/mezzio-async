<?php

declare(strict_types=1);

namespace WebwareTest\Async\Process;

use Override;
use Webware\Async\Process\ProcessStart;
use Webware\Async\Process\ProcessStartInterface;

/**
 * Process starts a test decides, so a recycled pid can be reproduced without one.
 */
final class FakeProcessStart implements ProcessStartInterface
{
    /** @var list<int> */
    public array $asked = [];

    /** @param array<int, ProcessStart> $starts pid => start */
    public function __construct(
        private readonly array $starts = [],
    ) {}

    #[Override]
    public function of(int $pid): ?ProcessStart
    {
        $this->asked[] = $pid;

        return $this->starts[$pid] ?? null;
    }
}
