<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use NineRadius\Support\Sleeper;

final class RecordingSleeper implements Sleeper
{
    /** @var list<float> */
    public array $sleeps = [];

    public function sleep(float $seconds): void
    {
        $this->sleeps[] = $seconds;
    }
}
