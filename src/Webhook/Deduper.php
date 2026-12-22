<?php

declare(strict_types=1);

namespace NineRadius\Webhook;

/** Remembers processed event ids (delivery is at-least-once). */
interface Deduper
{
    public function seen(string $eventId): bool;

    /** Called after the handler succeeded. */
    public function markSeen(string $eventId): void;
}
