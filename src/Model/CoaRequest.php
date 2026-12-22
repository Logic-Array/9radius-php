<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** Outcome of an asynchronous CoA or Disconnect request. */
final class CoaRequest
{
    /**
     * @readonly
     */
    public string $id;
    /**
     * @readonly
     */
    public string $kind;
    /**
     * @readonly
     */
    public string $sessionId;
    /**
     * pending, acked or failed
     * @readonly
     */
    public string $status;
    /**
     * @readonly
     */
    public int $attempts;
    /**
     * @readonly
     */
    public ?string $via;
    /**
     * @readonly
     */
    public ?string $errorCause;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $createdAt;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $completedAt;
    public function __construct(string $id, string $kind, string $sessionId, string $status, int $attempts, ?string $via, ?string $errorCause, ?\DateTimeImmutable $createdAt, ?\DateTimeImmutable $completedAt)
    {
        $this->id = $id;
        $this->kind = $kind;
        $this->sessionId = $sessionId;
        $this->status = $status;
        $this->attempts = $attempts;
        $this->via = $via;
        $this->errorCause = $errorCause;
        $this->createdAt = $createdAt;
        $this->completedAt = $completedAt;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            Arr::str($a, 'id'),
            Arr::str($a, 'kind'),
            Arr::str($a, 'session_id'),
            Arr::str($a, 'status'),
            Arr::int($a, 'attempts'),
            Arr::strOrNull($a, 'via'),
            Arr::strOrNull($a, 'error_cause'),
            Arr::time($a, 'created_at'),
            Arr::time($a, 'completed_at'),
        );
    }
}
