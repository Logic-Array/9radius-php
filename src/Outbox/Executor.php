<?php

declare(strict_types=1);

namespace NineRadius\Outbox;

/**
 * Sends one entry. Return normally = done; throw a RadiusException whose
 * isTemporary() is true = retry later; any other throwable = dead-letter.
 */
interface Executor
{
    public function execute(OutboxEntry $entry): void;
}
