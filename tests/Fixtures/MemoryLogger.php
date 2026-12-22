<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use Psr\Log\AbstractLogger;

final class MemoryLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<array-key, mixed>}> */
    public array $records = [];

    /**
     * @param array<array-key, mixed> $context
     * @param mixed                   $message string or Stringable
     */
    public function log($level, $message, array $context = []): void
    {
        $this->records[] = ['level' => is_scalar($level) ? (string) $level : 'unknown', 'message' => is_scalar($message) || (is_object($message) && method_exists($message, '__toString')) ? (string) $message : '', 'context' => $context];
    }

    /** @return list<string> */
    public function messages(string $level): array
    {
        return array_values(array_map(
            static fn (array $r) => $r['message'],
            array_filter($this->records, static fn (array $r) => $r['level'] === $level),
        ));
    }
}
