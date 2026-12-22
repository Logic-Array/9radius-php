<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use NineRadius\Support\Clock;

final class FakeClock implements Clock
{
    public int $ms;
    public function __construct(int $ms)
    {
        $this->ms = $ms;
    }

    public static function realNowPlus(int $ms = 1000): self
    {
        return new self((int) floor(microtime(true) * 1000) + $ms);
    }

    public function nowMs(): int
    {
        return $this->ms;
    }

    public function advance(int $ms): void
    {
        $this->ms += $ms;
    }
}
