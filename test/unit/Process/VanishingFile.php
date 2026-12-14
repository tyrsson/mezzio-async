<?php

declare(strict_types=1);

namespace WebwareTest\Async\Process;

use function array_fill_keys;
use function clearstatcache;
use function in_array;
use function stream_get_wrappers;
use function stream_wrapper_register;
use function stream_wrapper_unregister;

/**
 * A file that exists for one stat call and is gone for the next.
 *
 * `/proc` cannot be asked to delete a file between two syscalls on demand, so the race
 * `PidFile::read()` has to survive is reproduced at the stream layer instead: the existence check
 * sees the file, the read fails because it is not there, and the recheck confirms it went.
 */
final class VanishingFile
{
    public const string SCHEME = 'webware-bench';

    /** @var resource|null */
    public $context;

    private static bool $existsForOneMoreStat = false;

    public static function register(): void
    {
        stream_wrapper_register(self::SCHEME, self::class);
    }

    public static function unregister(): void
    {
        if (! in_array(self::SCHEME, stream_get_wrappers(), strict: true)) {
            return;
        }

        stream_wrapper_unregister(self::SCHEME);
        clearstatcache();
    }

    /** The next existence check finds the file, and every read after it fails. */
    public static function vanishAfterTheNextStat(): void
    {
        self::$existsForOneMoreStat = true;
        clearstatcache();
    }

    // @mago-expect lint:method-name
    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return false;
    }

    /** @return array<string, int>|false */
    // @mago-expect lint:method-name
    public function url_stat(string $path, int $flags): array|false
    {
        if (! self::$existsForOneMoreStat) {
            return false;
        }

        self::$existsForOneMoreStat = false;

        $stat = array_fill_keys(
            [
                'dev',
                'ino',
                'mode',
                'nlink',
                'uid',
                'gid',
                'rdev',
                'size',
                'atime',
                'mtime',
                'ctime',
                'blksize',
                'blocks',
            ],
            value: 0,
        );
        $stat['mode'] = 0o100_644;
        $stat['size'] = 32;

        return $stat;
    }
}
