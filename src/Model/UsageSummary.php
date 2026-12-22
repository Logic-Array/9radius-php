<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** Usage in a date range grouped by profile or NAS, with ungrouped totals. */
final class UsageSummary
{
    /**
     * One row per group: key (profile or NAS id), subscribers, bytes_in, bytes_out.
     *
     * @var list<array{key: string, subscribers: int, bytes_in: int, bytes_out: int}>
     * @readonly
     */
    public array $groups;
    /** @readonly */
    public int $totalBytesIn;
    /** @readonly */
    public int $totalBytesOut;
    /**
     * Subscribers with traffic in the range, each counted once.
     *
     * @readonly
     */
    public int $activeSubscribers;

    /**
     * @param list<array{key: string, subscribers: int, bytes_in: int, bytes_out: int}> $groups
     */
    private function __construct(array $groups, int $totalBytesIn, int $totalBytesOut, int $activeSubscribers)
    {
        $this->groups = $groups;
        $this->totalBytesIn = $totalBytesIn;
        $this->totalBytesOut = $totalBytesOut;
        $this->activeSubscribers = $activeSubscribers;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $groups = [];
        foreach (Arr::objList($a, 'data') as $g) {
            $groups[] = ['key' => Arr::str($g, 'key'), 'subscribers' => Arr::int($g, 'subscribers'), 'bytes_in' => Arr::int($g, 'bytes_in'), 'bytes_out' => Arr::int($g, 'bytes_out')];
        }
        $t = Arr::obj($a, 'totals');

        return new self($groups, Arr::int($t, 'bytes_in'), Arr::int($t, 'bytes_out'), Arr::int($t, 'active_subscribers'));
    }
}
