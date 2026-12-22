<?php

declare(strict_types=1);

namespace NineRadius\Http;

/**
 * Automatic retries of one logical call: exponential backoff with full
 * jitter. Before retry n the client sleeps random(0, min(maxDelay,
 * baseDelay * 2^(n-1))) seconds; a Retry-After header replaces that.
 */
final class RetryPolicy
{
    /**
     * @readonly
     */
    public int $maxAttempts;
    /**
     * @readonly
     */
    public float $baseDelay;
    /**
     * @readonly
     */
    public float $maxDelay;
    /**
     * Seconds for the whole call including sleeps; <= 0 = unbounded.
     * @readonly
     */
    public float $maxElapsed;
    public function __construct(int $maxAttempts = 5, float $baseDelay = 0.5, float $maxDelay = 30.0, float $maxElapsed = 120.0)
    {
        $this->maxAttempts = $maxAttempts;
        $this->baseDelay = $baseDelay;
        $this->maxDelay = $maxDelay;
        $this->maxElapsed = $maxElapsed;
    }

    public static function none(): self
    {
        return new self(1);
    }

    /**
     * Full-jitter delay in seconds before retry number $n (>= 1).
     *
     * @param ?callable(int): int $rand returns an integer in [0, $max]
     */
    public function backoff(int $n, ?callable $rand = null): float
    {
        $ceil = min($this->maxDelay, $this->baseDelay * (2 ** max(0, $n - 1)));
        $max = (int) round($ceil * 1000);
        $ms = $rand !== null ? $rand($max) : random_int(0, max(0, $max));

        return max(0, min($ms, $max)) / 1000;
    }
}
