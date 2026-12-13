<?php

declare(strict_types=1);

namespace WebwareTest\Async\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Async\Process\ProcessStart;

#[CoversClass(ProcessStart::class)]
final class ProcessStartTest extends TestCase
{
    #[Test]
    public function aFractionAboveAHalfRoundsUp(): void
    {
        static::assertSame(
            1_699_999_549,
            ProcessStart::fromProcfs(
                boot  : 'boot',
                ticks : 100,
                uptime: 500.6,
                hertz : 2,
                now   : 1_700_000_000,
            )?->startedAt,
        );
    }

    #[Test]
    public function aFractionBelowAHalfRoundsDown(): void
    {
        static::assertSame(
            1_699_999_550,
            ProcessStart::fromProcfs(
                boot  : 'boot',
                ticks : 100,
                uptime: 500.4,
                hertz : 2,
                now   : 1_700_000_000,
            )?->startedAt,
        );
    }

    #[Test]
    public function aTickRateOfZeroReadsAsNoStart(): void
    {
        static::assertNull(ProcessStart::fromProcfs(
            boot  : 'boot',
            ticks : 100,
            uptime: 500.4,
            hertz : 0,
            now   : 1_700_000_000,
        ));
    }

    #[Test]
    public function itComparesTheBootAndTheTicksOnly(): void
    {
        $start = new ProcessStart(
            boot     : 'boot',
            ticks    : 900,
            startedAt: 1_700_000_000,
        );

        static::assertTrue($start->isSameProcess(new ProcessStart(
            boot     : 'boot',
            ticks    : 900,
            startedAt: 1_699_000_000,
        )));
        static::assertFalse($start->isSameProcess(new ProcessStart(
            boot     : 'boot',
            ticks    : 901,
            startedAt: 1_700_000_000,
        )));
        static::assertFalse($start->isSameProcess(new ProcessStart(
            boot     : 'other',
            ticks    : 900,
            startedAt: 1_700_000_000,
        )));
    }

    #[Test]
    public function itConvertsTicksIntoATimestamp(): void
    {
        $start = ProcessStart::fromProcfs(
            boot  : 'boot',
            ticks : 1_000,
            uptime: 500.0,
            hertz : 100,
            now   : 1_700_000_000,
        );

        static::assertSame('boot', $start?->boot);
        static::assertSame(1_000, $start?->ticks);
        static::assertSame(1_699_999_510, $start?->startedAt);
    }
}
