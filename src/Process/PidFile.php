<?php

declare(strict_types=1);

namespace Webware\Async\Process;

use Psl\Async\Exception\CancelledException;
use Psl\Exception\InvariantViolationException;
use Psl\File;
use Psl\File\Exception\ExceptionInterface as FileException;
use Psl\Filesystem;
use Psl\Filesystem\Exception\ExceptionInterface as FilesystemException;
use Psl\Json;
use Psl\Json\Exception\ExceptionInterface as JsonException;
use Psl\Type;
use Psl\Type\Exception\Exception as TypeException;
use Webware\Async\Exception\ProcessControlException;
use Webware\FileWriter\Exception\ExceptionInterface as FileWriterException;
use Webware\FileWriter\FileWriter;

use function sprintf;

/**
 * The server's pid file: a JSON record of the process id, the worker count and the listeners.
 *
 * Written through webware-filewriter, so a reader sees either the previous record or the new one.
 */
final readonly class PidFile
{
    /**
     * @param non-empty-string $path
     */
    public function __construct(
        public string $path,
    ) {}

    /**
     * When the record was written, as a unix timestamp. A record written by an earlier version
     * carries no start time, so its own age is what places it.
     *
     * @throws ProcessControlException
     */
    public function modifiedAt(): ?int
    {
        try {
            return Filesystem\get_modification_time($this->path);
        } catch (FilesystemException) {
            return null;
        }
    }

    /**
     * @throws ProcessControlException
     */
    public function read(): ?PidRecord
    {
        try {
            if (! Filesystem\exists($this->path)) {
                return null;
            }

            $data = Type\shape([
                'pid'       => Type\positive_int(),
                'workers'   => Type\positive_int(),
                'listeners' => Type\vec(Type\string()),
                'boot'      => Type\optional(Type\non_empty_string()),
                'ticks'     => Type\optional(Type\positive_int()),
            ])->assert(Json\decode(File\read($this->path)));
        } catch (
            CancelledException|FileException|FilesystemException|JsonException|TypeException|InvariantViolationException $exception
        ) {
            // A server removes its record on shutdown, and async:stop polls for exactly that. A file
            // that is gone by the time we open it is the answer, not a corrupt file.
            if (! Filesystem\exists($this->path)) {
                return null;
            }

            throw new ProcessControlException(
                sprintf('The pid file "%s" cannot be read: %s', $this->path, $exception->getMessage()),
                previous: $exception,
            );
        }

        return new PidRecord(
            $data['pid'],
            $data['workers'],
            $data['listeners'],
            $data['boot'] ?? null,
            $data['ticks'] ?? null,
        );
    }

    /**
     * @throws ProcessControlException
     */
    public function remove(): void
    {
        try {
            if (Filesystem\exists($this->path)) {
                Filesystem\delete_file($this->path);
            }
        } catch (FilesystemException $exception) {
            throw new ProcessControlException(
                sprintf('The pid file "%s" cannot be removed: %s', $this->path, $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * @throws ProcessControlException
     */
    public function write(PidRecord $record): void
    {
        $data = [
            'pid'       => $record->pid,
            'workers'   => $record->workers,
            'listeners' => $record->listeners,
        ];

        $boot  = $record->boot;
        $ticks = $record->ticks;

        if (null !== $boot && null !== $ticks) {
            $data['boot']  = $boot;
            $data['ticks'] = $ticks;
        }

        try {
            FileWriter::writeTree($this->path, Json\encode($data));
        } catch (FileException|FileWriterException|FilesystemException|JsonException $exception) {
            throw new ProcessControlException(
                sprintf('The pid file "%s" cannot be written: %s', $this->path, $exception->getMessage()),
                previous: $exception,
            );
        }
    }
}
