<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** Usage of one day or month. Byte counters are int (64-bit PHP). */
final class UsagePoint
{
    /**
     * @readonly
     */
    public string $period;
    /**
     * @readonly
     */
    public int $bytesIn;
    /**
     * @readonly
     */
    public int $bytesOut;
    /**
     * @readonly
     */
    public int $seconds;
    /**
     * @readonly
     */
    public int $sessions;
    public function __construct(string $period, int $bytesIn, int $bytesOut, int $seconds, int $sessions)
    {
        $this->period = $period;
        $this->bytesIn = $bytesIn;
        $this->bytesOut = $bytesOut;
        $this->seconds = $seconds;
        $this->sessions = $sessions;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(Arr::str($a, 'period'), Arr::int($a, 'bytes_in'), Arr::int($a, 'bytes_out'), Arr::int($a, 'seconds'), Arr::int($a, 'sessions'));
    }
}
