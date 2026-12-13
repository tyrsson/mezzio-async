<?php

declare(strict_types=1);

namespace WebwareTest\Async\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Async\Exception\ProcessControlException;
use Webware\Async\Process\PidFile;
use Webware\Async\Process\PidRecord;
use Webware\Async\Process\ProcessStart;
use Webware\Async\Process\RunState;

use function is_dir;
use function is_file;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const SIGHUP;

#[CoversClass(RunState::class)]
final class RunStateTest extends TestCase
{
    private string $dir;

    private PidFile $pidFile;

    private static function start(
        string $boot = 'boot',
        int $ticks = 1_000,
        int $startedAt = 1_700_000_000,
    ): ProcessStart {
        return new ProcessStart(
            boot     : $boot,
            ticks    : $ticks,
            startedAt: $startedAt,
        );
    }

    #[Test]
    public function aLegacyRecordWhoseProcessBeganAtTheEdgeOfTheSlackIsKept(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
        ));
        $writtenAt = $this->pidFile->modifiedAt();
        static::assertNotNull($writtenAt);

        $record = new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [1],
            ),
            new FakeProcessStart([
                1 => self::start(
                    startedAt: $writtenAt + 2,
                ),
            ]),
        )->current();

        static::assertSame(1, $record?->pid);
    }

    #[Test]
    public function aLegacyRecordWhoseProcessBeganWithinTheSlackIsKept(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
        ));
        $writtenAt = $this->pidFile->modifiedAt();
        static::assertNotNull($writtenAt);

        $record = new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [1],
            ),
            new FakeProcessStart([
                1 => self::start(
                    startedAt: $writtenAt + 1,
                ),
            ]),
        )->current();

        static::assertSame(1, $record?->pid);
    }

    #[Test]
    public function claimRecordsAPidWhoseStartCannotBeRead(): void
    {
        new RunState($this->pidFile, new FakeSignaller(), new FakeProcessStart())->claim(new PidRecord(
            pid      : 20,
            workers  : 1,
            listeners: [],
        ));

        $record = $this->pidFile->read();

        static::assertSame(20, $record?->pid);
        static::assertFalse((bool) $record?->hasStart());
    }

    #[Test]
    public function claimRefusesWhenAnotherServerIsRunning(): void
    {
        $start = self::start(
            ticks: 5_000,
        );
        $this->pidFile->write(new PidRecord(
            pid      : 30,
            workers  : 1,
            listeners: [],
            boot     : $start->boot,
            ticks    : $start->ticks,
        ));
        $state = new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [30],
            ),
            new FakeProcessStart([
                30 => $start,
                31 => self::start(
                    ticks: 6_000,
                ),
            ]),
        );

        $this->expectException(ProcessControlException::class);
        $this->expectExceptionMessage('already running with pid 30');

        $state->claim(new PidRecord(
            pid      : 31,
            workers  : 1,
            listeners: [],
        ));
    }

    #[Test]
    public function claimReplacesAStaleRecord(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 30,
            workers  : 1,
            listeners: [],
        ));

        new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [],
            ),
            new FakeProcessStart(),
        )->claim(new PidRecord(
            pid      : 31,
            workers  : 1,
            listeners: [],
        ));

        static::assertSame(31, $this->pidFile->read()?->pid);
    }

    #[Test]
    public function claimStampsTheRecordWithTheStartOfTheProcess(): void
    {
        $start = self::start(
            ticks: 7_777,
        );

        new RunState(
            $this->pidFile,
            new FakeSignaller(),
            new FakeProcessStart([
                20 => $start,
            ]),
        )->claim(new PidRecord(
            pid      : 20,
            workers  : 1,
            listeners: [],
        ));

        $record = $this->pidFile->read();

        static::assertSame($start->boot, $record?->boot);
        static::assertSame(7_777, $record?->ticks);
    }

    #[Test]
    public function claimWritesTheRecordAndReleaseRemovesIt(): void
    {
        $state = new RunState($this->pidFile, new FakeSignaller(), new FakeProcessStart());

        $state->claim(new PidRecord(
            pid      : 20,
            workers  : 1,
            listeners: ['0.0.0.0:8080'],
        ));
        static::assertSame(20, $this->pidFile->read()?->pid);

        $state->release();
        static::assertNull($this->pidFile->read());
    }

    #[Test]
    public function keepsALegacyRecordWrittenByTheRunningProcess(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
        ));
        $writtenAt = $this->pidFile->modifiedAt();
        static::assertNotNull($writtenAt);

        $record = new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [1],
            ),
            new FakeProcessStart([
                1 => self::start(
                    startedAt: $writtenAt - 60,
                ),
            ]),
        )->current();

        static::assertSame(1, $record?->pid);
    }

    #[Test]
    public function keepsARecordWhoseStartMatchesTheRunningProcess(): void
    {
        $start = self::start(
            ticks: 5_000,
        );
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
            boot     : $start->boot,
            ticks    : $start->ticks,
        ));

        $record = new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [1],
            ),
            new FakeProcessStart([
                1 => $start,
            ]),
        )->current();

        static::assertSame(1, $record?->pid);
    }

    #[Test]
    public function removesALegacyRecordWrittenBeforeTheRunningProcessBegan(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
        ));
        $writtenAt = $this->pidFile->modifiedAt();
        static::assertNotNull($writtenAt);

        static::assertNull(
            new RunState(
                $this->pidFile,
                new FakeSignaller(
                    running: [1],
                ),
                new FakeProcessStart([
                    1 => self::start(
                        startedAt: $writtenAt + 60,
                    ),
                ]),
            )->current(),
        );
        static::assertNull($this->pidFile->read());
    }

    #[Test]
    public function removesARecordWhosePidNowBelongsToAYoungerProcess(): void
    {
        $recorded = self::start(
            ticks: 5_000,
        );
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
            boot     : $recorded->boot,
            ticks    : $recorded->ticks,
        ));

        static::assertNull(
            new RunState(
                $this->pidFile,
                new FakeSignaller(
                    running: [1],
                ),
                new FakeProcessStart([
                    1 => self::start(
                        ticks: 9_000,
                    ),
                ]),
            )->current(),
        );
        static::assertNull($this->pidFile->read());
    }

    #[Test]
    public function removesARecordWrittenOnAnEarlierBoot(): void
    {
        $recorded = self::start(
            boot : 'earlier-boot',
            ticks: 5_000,
        );
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
            boot     : $recorded->boot,
            ticks    : $recorded->ticks,
        ));

        static::assertNull(
            new RunState(
                $this->pidFile,
                new FakeSignaller(
                    running: [1],
                ),
                new FakeProcessStart([
                    1 => self::start(
                        boot : 'this-boot',
                        ticks: 5_000,
                    ),
                ]),
            )->current(),
        );
    }

    #[Test]
    public function removesAStaleRecordWhoseProcessIsGone(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 10,
            workers  : 1,
            listeners: [],
        ));

        static::assertNull(
            new RunState(
                $this->pidFile,
                new FakeSignaller(
                    running: [],
                ),
            )->current(),
        );
        static::assertNull($this->pidFile->read());
    }

    #[Test]
    public function reportsNothingWhenThereIsNoPidFile(): void
    {
        static::assertNull(new RunState($this->pidFile, new FakeSignaller())->current());
    }

    #[Test]
    public function returnsTheRecordOfAProcessThatIsRunning(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 10,
            workers  : 2,
            listeners: ['0.0.0.0:8080'],
        ));

        $record = new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [10],
            ),
        )->current();

        static::assertSame(10, $record?->pid);
    }

    #[Test]
    public function signalsTheRecordedProcess(): void
    {
        $signaller = new FakeSignaller(
            running: [40],
        );

        $sent = new RunState($this->pidFile, $signaller)->signal(new PidRecord(
            pid      : 40,
            workers  : 1,
            listeners: [],
        ), SIGHUP);

        static::assertTrue($sent);
        static::assertSame([[40, SIGHUP]], $signaller->signals);
    }

    #[Test]
    public function trustsThePidWhenTheStartCannotBeRead(): void
    {
        $this->pidFile->write(new PidRecord(
            pid      : 1,
            workers  : 2,
            listeners: [],
        ));

        $record = new RunState(
            $this->pidFile,
            new FakeSignaller(
                running: [1],
            ),
            new FakeProcessStart(),
        )->current();

        static::assertSame(1, $record?->pid);
    }

    protected function setUp(): void
    {
        $this->dir     = sys_get_temp_dir() . '/webware-async-run-' . uniqid();
        $this->pidFile = new PidFile("{$this->dir}/server.pid");
    }

    protected function tearDown(): void
    {
        if (is_file("{$this->dir}/server.pid")) {
            unlink("{$this->dir}/server.pid");
        }

        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }
}
