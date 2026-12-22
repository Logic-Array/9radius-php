<?php

declare(strict_types=1);

namespace NineRadius\Exception;

/**
 * The request did not get an HTTP response (connection refused or reset,
 * DNS, TLS, timeout) after all retries. Always temporary.
 */
final class TransportException extends RadiusException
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
    public ?string $idempotencyKey;
    public function __construct(
        string $message,
        string $method = '',
        string $url = '',
        ?string $idempotencyKey = null,
        ?\Throwable $previous = null
    ) {
        $this->method = $method;
        $this->url = $url;
        $this->idempotencyKey = $idempotencyKey;
        parent::__construct($message, 0, $previous);
    }

    public function isTemporary(): bool
    {
        return true;
    }
}
