<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Support;

/**
 * Часы, отделённые от системного времени: позволяют тестировать
 * кэш и rate limit без sleep().
 */
final class Clock
{
    private ?\DateTimeImmutable $fixed = null;

    public function now(): int
    {
        return ($this->fixed ?? new \DateTimeImmutable())->getTimestamp();
    }

    public function freezeAt(int $timestamp): void
    {
        $this->fixed = (new \DateTimeImmutable())->setTimestamp($timestamp);
    }

    public function unfreeze(): void
    {
        $this->fixed = null;
    }
}
