<?php

declare(strict_types=1);

namespace WebwareTest\Async\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Async\Process\PidRecord;
use Webware\Async\Process\ProcessStart;

#[CoversClass(PidRecord::class)]
#[CoversClass(ProcessStart::class)]
final class PidRecordTest extends TestCase
{
    #[Test]
    public function aStartNeedsBothParts(): void
    {
        $bootOnly = new PidRecord(
            pid      : 42,
            workers  : 1,
            listeners: [],
            boot     : 'boot',
        );
        $ticksOnly = new PidRecord(
            pid      : 42,
            workers  : 1,
            listeners: [],
            ticks    : 900,
        );

        static::assertFalse($bootOnly->hasStart());
        static::assertFalse($ticksOnly->hasStart());
    }

    #[Test]
    public function matchesComparesTheBootAndTheStartTicks(): void
    {
        $record = new PidRecord(
            pid      : 42,
            workers  : 1,
            listeners: [],
            boot     : 'boot',
            ticks    : 900,
        );

        static::assertTrue($record->matches(new ProcessStart(
            boot     : 'boot',
            ticks    : 900,
            startedAt: 1_700_000_000,
        )));
        static::assertFalse($record->matches(new ProcessStart(
            boot     : 'boot',
            ticks    : 901,
            startedAt: 1_700_000_000,
        )));
        static::assertFalse($record->matches(new ProcessStart(
            boot     : 'other-boot',
            ticks    : 900,
            startedAt: 1_700_000_000,
        )));
    }

    #[Test]
    public function withStartReturnsACopyThatKeepsTheRest(): void
    {
        $record = new PidRecord(
            pid      : 42,
            workers  : 3,
            listeners: ['0.0.0.0:8080'],
        );

        $stamped = $record->withStart(new ProcessStart(
            boot     : 'boot',
            ticks    : 900,
            startedAt: 1_700_000_000,
        ));

        static::assertFalse($record->hasStart());
        static::assertTrue($stamped->hasStart());
        static::assertSame('boot', $stamped->boot);
        static::assertSame(900, $stamped->ticks);
        static::assertSame(42, $stamped->pid);
        static::assertSame(3, $stamped->workers);
        static::assertSame(['0.0.0.0:8080'], $stamped->listeners);
    }

    #[Test]
    public function withStartToleratesAProcessThatCouldNotBeRead(): void
    {
        $record = new PidRecord(
            pid      : 42,
            workers  : 1,
            listeners: [],
        )->withStart(null);

        static::assertFalse($record->hasStart());
        static::assertNull($record->boot);
        static::assertNull($record->ticks);
    }
}
