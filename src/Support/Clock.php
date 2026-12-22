<?php

declare(strict_types=1);

namespace NineRadius\Support;

/** Current time in Unix milliseconds (injectable for tests). */
interface Clock
{
    public function nowMs(): int;
}
