<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** One delivery attempt series of an event to a webhook endpoint. Fields not mapped here are in $raw. */
final class WebhookDelivery
{
    /**
     * @readonly
     */
    public string $id;

    /**
     * @readonly
     */
    public string $eventId;

    /**
     * pending, succeeded, failed or dead.
     * @readonly
     */
    public string $status;

    /**
     * @readonly
     */
    public int $attempt;

    /**
     * @readonly
     */
    public ?int $responseCode;

    /**
     * @readonly
     */
    public ?int $responseMs;

    /**
     * @readonly
     */
    public ?string $error;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $nextAttemptAt;

    /**
     * The full decoded object.
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->id = Arr::str($a, 'id');
        $this->eventId = Arr::str($a, 'event_id');
        $this->status = Arr::str($a, 'status');
        $this->attempt = Arr::int($a, 'attempt');
        $this->responseCode = Arr::intOrNull($a, 'response_code');
        $this->responseMs = Arr::intOrNull($a, 'response_ms');
        $this->error = Arr::strOrNull($a, 'error');
        $this->nextAttemptAt = Arr::time($a, 'next_attempt_at');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }
}
