<?php

declare(strict_types=1);

namespace NineRadius\Http;

/** Per-call options. */
final class RequestOptions
{
    /**
     * @var ?string
     * @readonly
     */
    public ?string $idempotencyKey;
    /**
     * @var ?string
     * @readonly
     */
    public ?string $ifMatch;
    /**
     * @var ?float
     * @readonly
     */
    public ?float $timeBudget;
    /**
     * @var ?int
     * @readonly
     */
    public ?int $maxAttempts;
    /**
     * @var array<string, string>
     * @readonly
     */
    public array $headers;
    /**
     * @param ?string              $idempotencyKey key of this mutation, e.g. derived from the ERP operation ("pay-88231")
     * @param ?string              $ifMatch        ETag the resource must still have (else 412)
     * @param ?float               $timeBudget     seconds for the whole call including retries (overrides RetryPolicy::$maxElapsed)
     * @param ?int                 $maxAttempts    overrides RetryPolicy::$maxAttempts
     * @param array<string,string> $headers        extra headers
     */
    public function __construct(?string $idempotencyKey = null, ?string $ifMatch = null, ?float $timeBudget = null, ?int $maxAttempts = null, array $headers = [])
    {
        $this->idempotencyKey = $idempotencyKey;
        $this->ifMatch = $ifMatch;
        $this->timeBudget = $timeBudget;
        $this->maxAttempts = $maxAttempts;
        $this->headers = $headers;
    }

    public static function idempotencyKey(string $key): self
    {
        return new self($key);
    }

    public static function ifMatch(string $etag): self
    {
        return new self(null, $etag);
    }

    public function withIfMatch(string $etag): self
    {
        return new self($this->idempotencyKey, $etag, $this->timeBudget, $this->maxAttempts, $this->headers);
    }

    public function withIdempotencyKey(string $key): self
    {
        return new self($key, $this->ifMatch, $this->timeBudget, $this->maxAttempts, $this->headers);
    }

    /** Seconds for the whole call including retries. */
    public function withTimeBudget(float $seconds): self
    {
        return new self($this->idempotencyKey, $this->ifMatch, $seconds, $this->maxAttempts, $this->headers);
    }

    public function withMaxAttempts(int $attempts): self
    {
        return new self($this->idempotencyKey, $this->ifMatch, $this->timeBudget, $attempts, $this->headers);
    }

    /** @param array<string, string> $headers */
    public function withHeaders(array $headers): self
    {
        return new self($this->idempotencyKey, $this->ifMatch, $this->timeBudget, $this->maxAttempts, $headers + $this->headers);
    }
}
