<?php

declare(strict_types=1);

namespace WebwareTest\Async\Process;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Async\Process\ProcfsProcessStart;

use function file_put_contents;
use function implode;
use function is_dir;
use function is_file;
use function mkdir;
use function posix_sysconf;
use function rmdir;
use function sys_get_temp_dir;
use function time;
use function uniqid;
use function unlink;

use const POSIX_SC_CLK_TCK;

#[CoversClass(ProcfsProcessStart::class)]
final class ProcfsProcessStartTest extends TestCase
{
    private string $root;

    #[Test]
    public function aCommandNameWithSpacesAndParenthesesDoesNotShiftTheField(): void
    {
        $this->proc(
            pid   : 7,
            stat  : $this->stat(
                name      : 'php (weird) name',
                startTicks: 500,
            ),
            uptime: '901.00 1.00',
        );

        static::assertSame(
            500,
            new ProcfsProcessStart($this->root)->of(
                pid: 7,
            )?->ticks,
        );
    }

    #[Test]
    public function aHostThatReportsNoBootIdReadsAsNoStart(): void
    {
        $this->proc(
            pid   : 11,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: '100.00 1.00',
        );
        unlink(
            filename: "{$this->root}/sys/kernel/random/boot_id",
        );

        static::assertNull(new ProcfsProcessStart($this->root)->of(
            pid: 11,
        ));
    }

    #[Test]
    public function aHostThatReportsNoTickRateReadsAsNoStart(): void
    {
        $this->proc(
            pid   : 23,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: '100.00 1.00',
        );

        static::assertNull(new ProcfsProcessStart($this->root, hertz: 0)->of(
            pid: 23,
        ));
    }

    #[Test]
    public function aHostThatReportsNoUptimeReadsAsNoStart(): void
    {
        $this->proc(
            pid   : 9,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: '100.00 1.00',
        );
        unlink(
            filename: "{$this->root}/uptime",
        );

        static::assertNull(new ProcfsProcessStart($this->root)->of(
            pid: 9,
        ));
    }

    #[Test]
    public function aHostWithoutProcfsReadsAsNoStart(): void
    {
        mkdir($this->root, permissions: 0o777, recursive: true);

        static::assertNull(new ProcfsProcessStart($this->root)->of(
            pid: 1,
        ));
    }

    #[Test]
    public function anEmptyBootIdReadsAsNoStart(): void
    {
        $this->proc(
            pid   : 13,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: '100.00 1.00',
        );
        file_put_contents(
            filename: "{$this->root}/sys/kernel/random/boot_id",
            data    : "\n",
        );

        static::assertNull(new ProcfsProcessStart($this->root)->of(
            pid: 13,
        ));
    }

    #[Test]
    public function anUptimeFileThatCannotBeReadReadsAsNoStart(): void
    {
        $this->proc(
            pid   : 17,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: '100.00 1.00',
        );
        unlink(
            filename: "{$this->root}/uptime",
        );
        mkdir(
            directory  : "{$this->root}/uptime",
            permissions: 0o777,
        );

        static::assertNull(new ProcfsProcessStart($this->root)->of(
            pid: 17,
        ));
    }

    #[Test]
    public function anUptimeLineWithLeadingWhitespaceIsStillRead(): void
    {
        $this->proc(
            pid   : 29,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: ' 100.00 1.00',
        );

        static::assertNotNull(new ProcfsProcessStart($this->root)->of(
            pid: 29,
        ));
    }

    #[Test]
    public function aProcessThatIsNotThereReadsAsNoStart(): void
    {
        $this->proc(
            pid   : 1,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: '100.00 1.00',
        );

        static::assertNull(new ProcfsProcessStart($this->root)->of(
            pid: 9999,
        ));
    }

    #[Test]
    public function aStatWithoutACommandNameReadsAsNoStart(): void
    {
        $this->proc(
            pid   : 5,
            stat  : 'not a stat line',
            uptime: '100.00 1.00',
        );

        static::assertNull(new ProcfsProcessStart($this->root)->of(
            pid: 5,
        ));
    }

    #[Test]
    public function itReadsTheBootAndTheStartTicks(): void
    {
        $this->proc(
            pid   : 4242,
            stat  : $this->stat(
                name      : 'webware',
                startTicks: 1_000,
            ),
            uptime: '1901.00 4000.00',
        );

        $start = new ProcfsProcessStart($this->root)->of(
            pid: 4242,
        );

        static::assertNotNull($start);
        static::assertSame('a-boot-id', $start->boot);
        static::assertSame(1_000, $start->ticks);
        static::assertEqualsWithDelta(
            time() - (1901.0 - (1_000 / posix_sysconf(POSIX_SC_CLK_TCK))),
            $start->startedAt,
            delta: 2.0,
        );
    }

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/webware-async-proc-' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach ([29, 23, 17, 13, 11, 9, 7, 5, 1, 4242] as $pid) {
            if (is_file("{$this->root}/{$pid}/stat")) {
                unlink("{$this->root}/{$pid}/stat");
            }

            if (is_dir("{$this->root}/{$pid}")) {
                rmdir("{$this->root}/{$pid}");
            }
        }

        if (is_file("{$this->root}/uptime")) {
            unlink("{$this->root}/uptime");
        }

        if (is_dir("{$this->root}/uptime")) {
            rmdir("{$this->root}/uptime");
        }

        if (is_file("{$this->root}/sys/kernel/random/boot_id")) {
            unlink("{$this->root}/sys/kernel/random/boot_id");
        }

        foreach (['sys/kernel/random', 'sys/kernel', 'sys'] as $dir) {
            if (! is_dir("{$this->root}/{$dir}")) {
                continue;
            }

            rmdir("{$this->root}/{$dir}");
        }

        if (is_dir($this->root)) {
            rmdir($this->root);
        }
    }

    private function proc(int $pid, string $stat, string $uptime): void
    {
        mkdir(
            directory  : "{$this->root}/{$pid}",
            permissions: 0o777,
            recursive  : true,
        );
        file_put_contents(
            filename: "{$this->root}/{$pid}/stat",
            data    : $stat,
        );
        file_put_contents(
            filename: "{$this->root}/uptime",
            data    : $uptime,
        );

        if (! is_dir("{$this->root}/sys/kernel/random")) {
            mkdir(
                directory  : "{$this->root}/sys/kernel/random",
                permissions: 0o777,
                recursive  : true,
            );
        }

        file_put_contents(
            filename: "{$this->root}/sys/kernel/random/boot_id",
            data    : "a-boot-id\n",
        );
    }

    /**
     * Field 22 of `/proc/<pid>/stat` is the start time in clock ticks since boot. Everything
     * before it is filler of the right arity.
     */
    private function stat(string $name, int $startTicks): string
    {
        $fields = [
            'S',
            '0',
            '1',
            '1',
            '0',
            '-1',
            '4194560',
            '0',
            '0',
            '0',
            '0',
            '0',
            '0',
            '0',
            '20',
            '0',
            '1',
            '0',
            '0',
        ];
        $fields[] = (string) $startTicks;

        return '4242 (' . $name . ') ' . implode(' ', $fields);
    }
}
