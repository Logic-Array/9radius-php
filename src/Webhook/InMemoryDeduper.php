<?php

declare(strict_types=1);

namespace NineRadius\Webhook;

/** Per-process deduper (tests, long-running workers). Use PdoDeduper for PHP-FPM. */
final class InMemoryDeduper implements Deduper
{
    /**
     * @readonly
     */
    private int $maxEntries;
    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(int $maxEntries = 100000)
    {
        $this->maxEntries = $maxEntries;
    }

    public function seen(string $eventId): bool
    {
        return isset($this->seen[$eventId]);
    }

    public function markSeen(string $eventId): void
    {
        $this->seen[$eventId] = true;
        while (count($this->seen) > $this->maxEntries) {
            unset($this->seen[array_key_first($this->seen)]);
        }
    }
}
