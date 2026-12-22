<?php

declare(strict_types=1);

namespace NineRadius\Outbox;

use NineRadius\Support\IdempotencyKey;
use NineRadius\Support\Json;

/** One queued API mutation. Times are Unix milliseconds. */
final class OutboxEntry
{
    public string $method;
    public string $path;
    public ?string $body = null;
    public string $idempotencyKey = '';
    public string $contentType = '';
    public string $ifMatch = '';
    public string $orderingKey = '';
    public string $label = '';
    public int $id = 0;
    public string $status = self::PENDING;
    public int $attempts = 0;
    public int $nextAttemptAt = 0;
    public string $lastError = '';
    public int $lastHttpStatus = 0;
    public string $lastRequestId = '';
    public int $createdAt = 0;
    public int $updatedAt = 0;
    public const PENDING = 'pending';
    public const DONE = 'done';
    public const DEAD = 'dead';

    public function __construct(
        string $method,
        string $path,
        ?string $body = null,
        string $idempotencyKey = '',
        string $contentType = '',
        string $ifMatch = '',
        string $orderingKey = '',
        string $label = '',
        int $id = 0,
        string $status = self::PENDING,
        int $attempts = 0,
        int $nextAttemptAt = 0,
        string $lastError = '',
        int $lastHttpStatus = 0,
        string $lastRequestId = '',
        int $createdAt = 0,
        int $updatedAt = 0
    ) {
        $this->method = $method;
        $this->path = $path;
        $this->body = $body;
        $this->idempotencyKey = $idempotencyKey;
        $this->contentType = $contentType;
        $this->ifMatch = $ifMatch;
        $this->orderingKey = $orderingKey;
        $this->label = $label;
        $this->id = $id;
        $this->status = $status;
        $this->attempts = $attempts;
        $this->nextAttemptAt = $nextAttemptAt;
        $this->lastError = $lastError;
        $this->lastHttpStatus = $lastHttpStatus;
        $this->lastRequestId = $lastRequestId;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
        if ($this->idempotencyKey === '') {
            $this->idempotencyKey = IdempotencyKey::generate();
        }
    }

    /**
     * Builds an entry with a JSON body (array, JSON string or null). PATCH
     * bodies get the merge-patch content type.
     *
     * @param array<array-key, mixed>|string|null $body
     */
    public static function create(string $method, string $path, $body = null, ?string $idempotencyKey = null): self
    {
        $method = strtoupper($method);

        return new self(
            $method,
            ltrim($path, '/'),
            is_array($body) ? Json::encode($body === [] ? new \stdClass() : $body) : $body,
            $idempotencyKey ?? '',
            $method === 'PATCH' ? 'application/merge-patch+json' : '',
        );
    }

    public function withOrderingKey(string $key): self
    {
        $this->orderingKey = $key;

        return $this;
    }

    public function withLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }
}
