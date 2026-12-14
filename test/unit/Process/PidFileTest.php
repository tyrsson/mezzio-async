<?php

declare(strict_types=1);

namespace WebwareTest\Async\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Async\Exception\ProcessControlException;
use Webware\Async\Process\PidFile;
use Webware\Async\Process\PidRecord;

use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_file;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

#[CoversClass(PidFile::class)]
#[CoversClass(PidRecord::class)]
final class PidFileTest extends TestCase
{
    private string $dir;

    #[Test]
    public function aFileThatDisappearsWhileBeingReadReadsAsNoRecord(): void
    {
        // async:stop polls while the server removes its own record, so a read that loses the race
        // must answer "no server", not "corrupt file".
        $file = new PidFile("{$this->dir}/server.pid");
        $file->write(new PidRecord(
            pid      : 21,
            workers  : 1,
            listeners: [],
        ));
        $file->remove();

        static::assertNull($file->read());
    }

    #[Test]
    public function aFileThatIsNotJsonIsReportedAsCorrupt(): void
    {
        $this->writeRaw('not json');

        $this->expectException(ProcessControlException::class);
        $this->expectExceptionMessage('cannot be read');

        new PidFile("{$this->dir}/server.pid")->read();
    }

    #[Test]
    public function aFileThatVanishesBetweenTheCheckAndTheReadReadsAsNoRecord(): void
    {
        VanishingFile::register();

        try {
            VanishingFile::vanishAfterTheNextStat();
            $file = new PidFile(VanishingFile::SCHEME . '://gone.pid');

            static::assertNull($file->read());
        } finally {
            VanishingFile::unregister();
        }
    }

    #[Test]
    public function aFileWithTheWrongShapeIsReportedAsCorrupt(): void
    {
        $this->writeRaw('{"pid": 0, "workers": 1, "listeners": []}');

        $this->expectException(ProcessControlException::class);

        new PidFile("{$this->dir}/server.pid")->read();
    }

    #[Test]
    public function aMissingFileReadsAsNoRecord(): void
    {
        static::assertNull(new PidFile("{$this->dir}/server.pid")->read());
    }

    #[Test]
    public function aPathThatIsADirectoryIsReportedAsUnreadable(): void
    {
        mkdir($this->dir, permissions: 0o777, recursive: true);

        $this->expectException(ProcessControlException::class);
        $this->expectExceptionMessage('cannot be read');

        new PidFile($this->dir)->read();
    }

    #[Test]
    public function aRecordWithoutAStartWritesNeitherPart(): void
    {
        $file = new PidFile("{$this->dir}/server.pid");
        $file->write(new PidRecord(
            pid      : 5,
            workers  : 1,
            listeners: [],
            boot     : 'boot',
        ));

        static::assertSame(
            '{"pid":5,"workers":1,"listeners":[]}',
            (string) file_get_contents("{$this->dir}/server.pid"),
        );
    }

    #[Test]
    public function aWriteThatCannotReplaceTheTargetIsReported(): void
    {
        mkdir($this->dir, permissions: 0o777, recursive: true);

        $this->expectException(ProcessControlException::class);
        $this->expectExceptionMessage('cannot be written');

        new PidFile($this->dir)->write(new PidRecord(
            pid      : 1,
            workers  : 1,
            listeners: [],
        ));
    }

    #[Test]
    public function overwritesAShorterRecordCompletely(): void
    {
        $file = new PidFile("{$this->dir}/server.pid");
        $file->write(new PidRecord(
            pid      : 1,
            workers  : 1,
            listeners: ['a very long listener name for the first record'],
        ));
        $file->write(new PidRecord(
            pid      : 2,
            workers  : 1,
            listeners: [],
        ));

        static::assertSame(2, $file->read()?->pid);
    }

    #[Test]
    public function readsARecordWrittenBeforeTheStartWasRecorded(): void
    {
        $this->writeRaw('{"pid": 4242, "workers": 1, "listeners": []}');

        $record = new PidFile("{$this->dir}/server.pid")->read();

        static::assertSame(4242, $record?->pid);
        static::assertNull($record?->boot);
        static::assertFalse((bool) $record?->hasStart());
    }

    #[Test]
    public function readsTheTimeARecordWasWritten(): void
    {
        $file = new PidFile("{$this->dir}/server.pid");

        static::assertNull($file->modifiedAt());

        $file->write(new PidRecord(
            pid      : 11,
            workers  : 1,
            listeners: [],
        ));

        static::assertNotNull($file->modifiedAt());
    }

    #[Test]
    public function removesTheFileAndToleratesItBeingGone(): void
    {
        $file = new PidFile("{$this->dir}/server.pid");
        $file->write(new PidRecord(
            pid      : 7,
            workers  : 1,
            listeners: [],
        ));

        $file->remove();
        $file->remove();

        static::assertNull($file->read());
    }

    #[Test]
    public function startTicksThatAreNotPositiveAreReportedAsCorrupt(): void
    {
        $this->writeRaw('{"pid": 4242, "workers": 1, "listeners": [], "boot": "b", "ticks": 0}');

        $this->expectException(ProcessControlException::class);

        new PidFile("{$this->dir}/server.pid")->read();
    }

    #[Test]
    public function writesAndReadsTheRecordCreatingTheDirectory(): void
    {
        $file = new PidFile("{$this->dir}/nested/server.pid");

        $file->write(new PidRecord(
            pid      : 4242,
            workers  : 3,
            listeners: ['0.0.0.0:8080', 'unix:/tmp/a.sock'],
        ));
        $record = $file->read();

        static::assertNotNull($record);
        static::assertSame(4242, $record->pid);
        static::assertSame(3, $record->workers);
        static::assertSame(['0.0.0.0:8080', 'unix:/tmp/a.sock'], $record->listeners);
    }

    #[Test]
    public function writesAndReadsTheStartOfTheRecordedProcess(): void
    {
        $file = new PidFile("{$this->dir}/server.pid");

        $file->write(new PidRecord(
            pid      : 4242,
            workers  : 1,
            listeners: [],
            boot     : 'boot-id',
            ticks    : 9_000,
        ));

        $record = $file->read();

        static::assertSame('boot-id', $record?->boot);
        static::assertSame(9_000, $record?->ticks);
        static::assertTrue((bool) $record?->hasStart());
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/webware-async-pid-' . uniqid();
    }

    protected function tearDown(): void
    {
        if (is_file("{$this->dir}/nested/server.pid")) {
            unlink("{$this->dir}/nested/server.pid");
        }

        if (is_dir("{$this->dir}/nested")) {
            rmdir("{$this->dir}/nested");
        }

        if (is_file("{$this->dir}/server.pid")) {
            unlink("{$this->dir}/server.pid");
        }

        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    private function writeRaw(string $contents): void
    {
        mkdir($this->dir, permissions: 0o777, recursive: true);
        static::assertNotFalse(file_put_contents("{$this->dir}/server.pid", $contents));
    }
}
