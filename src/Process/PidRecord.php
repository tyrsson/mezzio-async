<?php

declare(strict_types=1);

namespace Webware\Async\Process;

/**
 * What the running server recorded about itself in the pid file.
 */
final readonly class PidRecord
{
    /**
     * @param list<string> $listeners host:port, or unix:path
     * @param string|null $boot the boot the recorded process began on
     * @param int|null $ticks the recorded process' start, in clock ticks since that boot
     */
    public function __construct(
        public int $pid,
        public int $workers,
        public array $listeners,
        public ?string $boot = null,
        public ?int $ticks = null,
    ) {}

    public function hasStart(): bool
    {
        return null !== $this->boot && null !== $this->ticks;
    }

    public function matches(ProcessStart $start): bool
    {
        return $this->boot === $start->boot && $this->ticks === $start->ticks;
    }

    public function withStart(?ProcessStart $start): self
    {
        return new self(
            $this->pid,
            $this->workers,
            $this->listeners,
            $start?->boot,
            $start?->ticks,
        );
    }
}
