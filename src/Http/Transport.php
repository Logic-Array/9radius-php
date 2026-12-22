<?php

declare(strict_types=1);

namespace NineRadius\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use NineRadius\Exception\ApiException;
use NineRadius\Exception\TransportException;
use NineRadius\Support\IdempotencyKey;
use NineRadius\Support\Json;
use NineRadius\Support\Sleeper;
use NineRadius\Support\SystemSleeper;

/**
 * Sends one logical API call with authentication, an Idempotency-Key on
 * mutations (generated once, reused on every attempt) and retries.
 *
 * @internal use RadiusClient
 */
final class Transport
{
    /**
     * @readonly
     */
    private string $apiKey;
    /**
     * @readonly
     */
    private ClientInterface $http;
    /**
     * @readonly
     */
    private RequestFactoryInterface $requests;
    /**
     * @readonly
     */
    private StreamFactoryInterface $streams;
    /**
     * @readonly
     */
    private RetryPolicy $policy;
    /**
     * @readonly
     */
    private ?string $tenantId;
    /**
     * @readonly
     */
    private string $userAgent;
    /**
     * @readonly
     */
    private bool $autoIdempotencyKey;
    private const MUTATING = ['POST', 'PATCH', 'PUT', 'DELETE'];
    private const IDEMPOTENT = ['GET', 'HEAD', 'OPTIONS', 'PUT', 'DELETE'];

    /**
     * @readonly
     */
    private string $baseUrl;
    /**
     * @readonly
     */
    private LoggerInterface $logger;
    /**
     * @readonly
     */
    private Sleeper $sleeper;

    /**
     * @var ?\Closure(RetryEvent): void
     * @readonly
     */
    private ?\Closure $onRetry;

    /**
     * @var ?\Closure(int): int
     * @readonly
     */
    private ?\Closure $rand;

    /**
     * @param ?callable(RetryEvent): void $onRetry
     * @param ?callable(int): int         $rand    test hook for the jitter
     */
    public function __construct(
        string $baseUrl,
        string $apiKey,
        ClientInterface $http,
        RequestFactoryInterface $requests,
        StreamFactoryInterface $streams,
        RetryPolicy $policy,
        ?LoggerInterface $logger,
        ?string $tenantId,
        string $userAgent,
        bool $autoIdempotencyKey,
        ?Sleeper $sleeper,
        ?callable $onRetry,
        ?callable $rand = null
    ) {
        $this->apiKey = $apiKey;
        $this->http = $http;
        $this->requests = $requests;
        $this->streams = $streams;
        $this->policy = $policy;
        $this->tenantId = $tenantId;
        $this->userAgent = $userAgent;
        $this->autoIdempotencyKey = $autoIdempotencyKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->logger = $logger ?? new NullLogger();
        $this->sleeper = $sleeper ?? new SystemSleeper();
        $this->onRetry = $onRetry !== null ? \Closure::fromCallable($onRetry) : null;
        $this->rand = $rand !== null ? \Closure::fromCallable($rand) : null;
    }

    /**
     * @param array<string, scalar|null>           $query
     * @param array<array-key, mixed>|string|null  $body  array = JSON-encoded; string = sent as is
     *
     * @throws ApiException       non-2xx after retries
     * @throws TransportException no response after retries
     */
    public function send(string $method, string $path, array $query = [], $body = null, ?RequestOptions $opts = null, ?string $contentType = null): ApiResponse
    {
        $opts ??= new RequestOptions();
        $method = strtoupper($method);
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $query = array_filter($query, static fn ($v) => $v !== null);
        if ($query !== []) {
            $url .= '?' . http_build_query(array_map(static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v, $query), '', '&', PHP_QUERY_RFC3986);
        }
        $payload = is_array($body) ? Json::encode($body) : $body;

        $key = $opts->idempotencyKey;
        if ($key === null && $this->autoIdempotencyKey && in_array($method, self::MUTATING, true)) {
            $key = IdempotencyKey::generate();
        }
        $canRetry = in_array($method, self::IDEMPOTENT, true) || $key !== null;
        $maxAttempts = max(1, $opts->maxAttempts ?? $this->policy->maxAttempts);
        $budget = $opts->timeBudget ?? $this->policy->maxElapsed;
        $start = microtime(true);

        for ($attempt = 1; ; $attempt++) {
            $request = $this->requests->createRequest($method, $url)
                ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
                ->withHeader('Accept', 'application/json, application/problem+json')
                ->withHeader('User-Agent', $this->userAgent);
            if ($this->tenantId !== null) {
                $request = $request->withHeader('Tenant-Id', $this->tenantId);
            }
            if ($key !== null) {
                $request = $request->withHeader('Idempotency-Key', $key);
            }
            if ($opts->ifMatch !== null) {
                $request = $request->withHeader('If-Match', $opts->ifMatch);
            }
            foreach ($opts->headers as $h => $v) {
                $request = $request->withHeader($h, $v);
            }
            if ($payload !== null) {
                $request = $request
                    ->withHeader('Content-Type', $contentType ?? 'application/json')
                    ->withBody($this->streams->createStream($payload));
            }

            $response = null;
            $error = null;
            try {
                $response = ApiResponse::fromPsr($this->http->sendRequest($request));
            } catch (RequestExceptionInterface $e) {
                // The request itself is invalid: repeating it cannot help.
                throw new TransportException('radius: invalid request: ' . $e->getMessage(), $method, $url, $key, $e);
            } catch (ClientExceptionInterface $e) {
                $error = $e;
            }

            $retryAfter = null;
            if ($response !== null) {
                if ($response->isSuccess()) {
                    return $response;
                }
                $code = $response->status === 409 ? $this->problemCode($response) : '';
                if (!ApiException::isRetryableStatus($response->status, $code)) {
                    $ex = ApiException::fromResponse($response);
                    $this->logger->warning('radius: request rejected', [
                        'method' => $method, 'url' => $url, 'status' => $ex->status, 'code' => $ex->problemCode,
                        'request_id' => $ex->requestId, 'idempotency_key' => $key,
                    ]);
                    throw $ex;
                }
                $retryAfter = $response->retryAfterSeconds();
            }

            $delay = $retryAfter ?? $this->policy->backoff($attempt, $this->rand);
            $giveUp = !$canRetry || $attempt >= $maxAttempts
                || ($budget > 0 && (microtime(true) - $start) + $delay > $budget);
            $event = new RetryEvent(
                $method,
                $url,
                $attempt,
                ($response !== null ? $response->status : null),
                ($error !== null ? $error->getMessage() : null),
                ($response !== null ? $response->requestId() : null),
                $key,
                $giveUp ? 0.0 : $delay,
                $giveUp,
            );
            $this->report($event);
            if ($giveUp) {
                if ($response !== null) {
                    throw ApiException::fromResponse($response);
                }
                throw new TransportException('radius: ' . $method . ' ' . $url . ' failed: ' . $error->getMessage(), $method, $url, $key, $error);
            }
            $this->sleeper->sleep($delay);
        }
    }

    private function problemCode(ApiResponse $r): string
    {
        $p = json_decode($r->body, true);

        return is_array($p) && is_string($p['code'] ?? null) ? $p['code'] : '';
    }

    private function report(RetryEvent $e): void
    {
        if ($this->onRetry !== null) {
            ($this->onRetry)($e);
        }
        $ctx = [
            'method' => $e->method, 'url' => $e->url, 'attempt' => $e->attempt, 'status' => $e->status,
            'error' => $e->error, 'request_id' => $e->requestId, 'idempotency_key' => $e->idempotencyKey,
        ];
        if ($e->final) {
            $this->logger->error('radius: request failed, giving up', $ctx);
        } else {
            $this->logger->warning('radius: request failed, retrying', $ctx + ['retry_in' => $e->delay]);
        }
    }
}
