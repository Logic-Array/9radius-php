<?php

declare(strict_types=1);

namespace NineRadius\Outbox;

/**
 * Persists outbox entries. claimDue() must be safe for several concurrent
 * workers (an entry goes to one worker at a time).
 */
interface OutboxStore
{
    /** Stores the entry as pending and sets $entry->id; an existing idempotency key is not stored twice. */
    public function enqueue(OutboxEntry $entry): void;

    /**
     * Pending entries due at $nowMs, oldest first, respecting ordering keys,
     * leased until $nowMs + $leaseMs (a crashed worker's entries come back).
     *
     * @return list<OutboxEntry>
     *
     * @phpstan-impure
     */
    public function claimDue(int $nowMs, int $limit, int $leaseMs): array;

    public function complete(int $id, Outcome $o): void;

    public function reschedule(int $id, int $nextAttemptAtMs, Outcome $o): void;

    /** Moves the entry to the dead-letter state. */
    public function bury(int $id, Outcome $o): void;

    /** @phpstan-impure */
    public function get(int $id): ?OutboxEntry;

    /**
     * @return list<OutboxEntry>
     *
     * @phpstan-impure
     */
    public function list(string $status, int $afterId = 0, int $limit = 100): array;

    /** Dead → pending, attempts reset, due now. Throws if the entry is not dead. */
    public function replay(int $id, int $nowMs): void;

    /** @phpstan-impure */
    public function count(string $status): int;
}
