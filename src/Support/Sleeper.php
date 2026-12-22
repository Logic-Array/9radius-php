<?php

declare(strict_types=1);

namespace NineRadius\Support;

/** Waits between retries. Replace it in tests or in async runtimes. */
interface Sleeper
{
    public function sleep(float $seconds): void;
}
