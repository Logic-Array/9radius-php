<?php

declare(strict_types=1);

namespace NineRadius\Outbox;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use NineRadius\Exception\ApiException;
use NineRadius\Exception\RadiusException;
use NineRadius\Http\RetryPolicy;
use NineRadius\Support\Clock;
use NineRadius\Support\Options;
use NineRadius\Support\Sleeper;
use NineRadius\Support\SystemClock;
use NineRadius\Support\SystemSleeper;

/**
 * Drains an OutboxStore. Temporary failures are retried with backoff from 1 s
 * up to 1 h (full jitter, Retry-After respected); after $maxAttempts or
 * $maxAgeSeconds, or at once on a permanent error, the entry becomes dead
 * (kept, replayable). Run it from a scheduler/queue job (runOnce) or as a
 * long-running process (run).
 */
final class OutboxWorker
{
    /**
     * @readonly
     */
    private OutboxStore $store;
    /**
     * @readonly
     */
    private Executor $executor;
    /**
     * @readonly
     */
    private int $maxAttempts;
    /**
     * @readonly
     */
    private int $maxAgeSeconds;
    /**
     * @readonly
     */
    private int $batchSize;
    /**
     * @readonly
     */
    private int $leaseSeconds;
    /**
     * @readonly
     */
    private float $pollIntervalSeconds;
    /**
     * @readonly
     */
    private LoggerInterface $logger;
    /**
     * @readonly
     */
    private Clock $clock;
    /**
     * @readonly
     */
    private Sleeper $sleeper;
    /**
     * @readonly
     */
    private RetryPolicy $backoff;

    /**
     * @var ?\Closure(OutboxEntry): void
     * @readonly
     */
    private ?\Closure $onSuccess;
    /**
     * @var ?\Closure(OutboxEntry, \Throwable, int): void
     * @readonly
     */
    private ?\Closure $onRetry;
    /**
     * @var ?\Closure(OutboxEntry, \Throwable): void
     * @readonly
     */
    private ?\Closure $onDead;
    /**
     * @var ?\Closure(int): int
     * @readonly
     */
    private ?\Closure $jitter;

    /**
     * @param ?callable(OutboxEntry): void                  $onSuccess
     * @param ?callable(OutboxEntry, \Throwable, int): void $onRetry   (entry, error, next attempt at in ms)
     * @param ?callable(OutboxEntry, \Throwable): void      $onDead    alert here: the entry needs a human
     * @param ?callable(int): int                           $jitter    test hook
     */
    public function __construct(
        OutboxStore $store,
        Executor $executor,
        ?LoggerInterface $logger = null,
        int $maxAttempts = 25,
        int $maxAgeSeconds = 86400,
        float $baseDelaySeconds = 1.0,
        float $maxDelaySeconds = 3600.0,
        int $batchSize = 50,
        int $leaseSeconds = 120,
        float $pollIntervalSeconds = 1.0,
        ?callable $onSuccess = null,
        ?callable $onRetry = null,
        ?callable $onDead = null,
        ?Clock $clock = null,
        ?Sleeper $sleeper = null,
        ?callable $jitter = null
    ) {
        $this->store = $store;
        $this->executor = $executor;
        $this->maxAttempts = $maxAttempts;
        $this->maxAgeSeconds = $maxAgeSeconds;
        $this->batchSize = $batchSize;
        $this->leaseSeconds = $leaseSeconds;
        $this->pollIntervalSeconds = $pollIntervalSeconds;
        $this->logger = $logger ?? new NullLogger();
        $this->clock = $clock ?? new SystemClock();
        $this->sleeper = $sleeper ?? new SystemSleeper();
        $this->backoff = new RetryPolicy(5, $baseDelaySeconds, $maxDelaySeconds);
        $this->onSuccess = $onSuccess !== null ? \Closure::fromCallable($onSuccess) : null;
        $this->onRetry = $onRetry !== null ? \Closure::fromCallable($onRetry) : null;
        $this->onDead = $onDead !== null ? \Closure::fromCallable($onDead) : null;
        $this->jitter = $jitter !== null ? \Closure::fromCallable($jitter) : null;
    }

    /**
     * Builds a worker from an options array, for PHP 7.4 callers who cannot
     * use named arguments. Keys are the constructor's parameter names:
     * logger, maxAttempts, maxAgeSeconds, baseDelaySeconds, maxDelaySeconds,
     * batchSize, leaseSeconds, pollIntervalSeconds, onSuccess, onRetry,
     * onDead, clock, sleeper, jitter. Unknown keys are rejected.
     *
     * @param array<string, mixed> $options
     */
    public static function create(OutboxStore $store, Executor $executor, array $options = []): self
    {
        $known = ['logger', 'maxAttempts', 'maxAgeSeconds', 'baseDelaySeconds', 'maxDelaySeconds', 'batchSize',
            'leaseSeconds', 'pollIntervalSeconds', 'onSuccess', 'onRetry', 'onDead', 'clock', 'sleeper', 'jitter'];
        Options::assertKnown($options, $known, 'OutboxWorker');

        return new self(
            $store,
            $executor,
            Options::instanceOrNull($options, 'logger', LoggerInterface::class),
            Options::int($options, 'maxAttempts', 25),
            Options::int($options, 'maxAgeSeconds', 86400),
            Options::float($options, 'baseDelaySeconds', 1.0),
            Options::float($options, 'maxDelaySeconds', 3600.0),
            Options::int($options, 'batchSize', 50),
            Options::int($options, 'leaseSeconds', 120),
            Options::float($options, 'pollIntervalSeconds', 1.0),
            Options::callableOrNull($options, 'onSuccess'),
            Options::callableOrNull($options, 'onRetry'),
            Options::callableOrNull($options, 'onDead'),
            Options::instanceOrNull($options, 'clock', Clock::class),
            Options::instanceOrNull($options, 'sleeper', Sleeper::class),
            Options::callableOrNull($options, 'jitter')
        );
    }

    /** Processes one batch of due entries; returns how many. */
    public function runOnce(): int
    {
        $batch = $this->store->claimDue($this->clock->nowMs(), $this->batchSize, $this->leaseSeconds * 1000);
        foreach ($batch as $entry) {
            $this->process($entry);
        }

        return count($batch);
    }

    /**
     * Drains until $shouldStop returns true (checked between batches), or
     * for $maxSeconds when given. Store errors are logged and retried.
     *
     * @param ?callable(): bool $shouldStop
     */
    public function run(?callable $shouldStop = null, ?float $maxSeconds = null): void
    {
        $until = $maxSeconds !== null ? microtime(true) + $maxSeconds : null;
        while (true) {
            if (($shouldStop !== null && $shouldStop()) || ($until !== null && microtime(true) >= $until)) {
                return;
            }
            try {
                $n = $this->runOnce();
            } catch (\Throwable $e) {
                $this->logger->error('outbox: drain failed', ['error' => $e->getMessage()]);
                $n = 0;
            }
            if ($n < $this->batchSize) {
                $this->sleeper->sleep($this->pollIntervalSeconds);
            }
        }
    }

    private function process(OutboxEntry $e): void
    {
        $error = null;
        try {
            $this->executor->execute($e);
        } catch (\Throwable $t) {
            $error = $t;
        }
        $now = $this->clock->nowMs();
        $attempts = $e->attempts + 1;
        $status = $error instanceof ApiException ? $error->status : 0;
        $rid = $error instanceof ApiException ? (string) $error->requestId : '';
        $ctx = [
            'entry_id' => $e->id, 'method' => $e->method, 'path' => $e->path, 'label' => $e->label,
            'idempotency_key' => $e->idempotencyKey, 'attempt' => $attempts, 'http_status' => $status, 'request_id' => $rid,
        ];

        if ($error === null) {
            $this->store->complete($e->id, new Outcome($attempts, $now, '', $status, $rid));
            $e->attempts = $attempts;
            $e->status = OutboxEntry::DONE;
            $this->logger->debug('outbox: entry sent', $ctx);
            if ($this->onSuccess !== null) {
                ($this->onSuccess)($e);
            }

            return;
        }

        $o = new Outcome($attempts, $now, $error->getMessage(), $status, $rid);
        $ctx['error'] = $error->getMessage();
        $temporary = $error instanceof RadiusException && $error->isTemporary();
        $tooOld = $this->maxAgeSeconds > 0 && $e->createdAt > 0 && ($now - $e->createdAt) >= $this->maxAgeSeconds * 1000;
        if (!$temporary || $attempts >= $this->maxAttempts || $tooOld) {
            $this->store->bury($e->id, $o);
            $e->attempts = $attempts;
            $e->status = OutboxEntry::DEAD;
            $e->lastError = $o->error;
            $this->logger->error('outbox: entry moved to dead-letter', $ctx);
            if ($this->onDead !== null) {
                ($this->onDead)($e, $error);
            }

            return;
        }

        $delay = $this->backoff->backoff($attempts, $this->jitter);
        if ($error instanceof ApiException && $error->retryAfterSeconds !== null && $error->retryAfterSeconds > $delay) {
            $delay = min($error->retryAfterSeconds, $this->backoff->maxDelay);
        }
        $next = $now + (int) round($delay * 1000);
        $this->store->reschedule($e->id, $next, $o);
        $e->attempts = $attempts;
        $e->lastError = $o->error;
        $this->logger->warning('outbox: entry failed, will retry', $ctx + ['next_attempt_at_ms' => $next]);
        if ($this->onRetry !== null) {
            ($this->onRetry)($e, $error, $next);
        }
    }
}
