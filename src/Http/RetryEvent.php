<?php

declare(strict_types=1);

namespace NineRadius\Http;

/** One failed attempt, passed to the onRetry hook and logged. */
final class RetryEvent
{
    /**
     * @readonly
     */
    public string $method;
    /**
     * @readonly
     */
    public string $url;
    /**
     * @readonly
     */
    public int $attempt;
    /**
     * @readonly
     */
    public ?int $status;
    /**
     * @readonly
     */
    public ?string $error;
    /**
     * @readonly
     */
    public ?string $requestId;
    /**
     * @readonly
     */
    public ?string $idempotencyKey;
    /**
     * Seconds until the next attempt (0 when final).
     * @readonly
     */
    public float $delay;
    /**
     * No further attempt will be made.
     * @readonly
     */
    public bool $final;
    public function __construct(string $method, string $url, int $attempt, ?int $status, ?string $error, ?string $requestId, ?string $idempotencyKey, float $delay, bool $final)
    {
        $this->method = $method;
        $this->url = $url;
        $this->attempt = $attempt;
        $this->status = $status;
        $this->error = $error;
        $this->requestId = $requestId;
        $this->idempotencyKey = $idempotencyKey;
        $this->delay = $delay;
        $this->final = $final;
    }
}
