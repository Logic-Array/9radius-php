<?php

declare(strict_types=1);

namespace NineRadius\Outbox;

/** The result of one attempt, recorded on the entry. */
final class Outcome
{
    /**
     * @readonly
     */
    public int $attempts;
    /**
     * @readonly
     */
    public int $atMs;
    /**
     * @readonly
     */
    public string $error;
    /**
     * @readonly
     */
    public int $httpStatus;
    /**
     * @readonly
     */
    public string $requestId;
    public function __construct(int $attempts, int $atMs, string $error = '', int $httpStatus = 0, string $requestId = '')
    {
        $this->attempts = $attempts;
        $this->atMs = $atMs;
        $this->error = $error;
        $this->httpStatus = $httpStatus;
        $this->requestId = $requestId;
    }
}
