<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** PSR-18 client answering from a callback; records every request. */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<string> request bodies, read at send time */
    public array $bodies = [];

    /** @var \Closure(RequestInterface, int): ResponseInterface */
    private \Closure $handler;

    /** @param callable(RequestInterface, int): ResponseInterface $handler receives the request and its 1-based number */
    public function __construct(callable $handler)
    {
        $this->handler = \Closure::fromCallable($handler);
    }

    /** Answers with the given responses in order (the last one repeats). */
    public static function sequence(ResponseInterface ...$responses): self
    {
        return new self(static fn (RequestInterface $r, int $n) => $responses[min($n, count($responses)) - 1]);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $this->bodies[] = (string) $request->getBody();

        return ($this->handler)($request, count($this->requests));
    }

    public function count(): int
    {
        return count($this->requests);
    }

    /**
     * @param array<string, string> $headers
     * @param mixed $body
     */
    public static function json(int $status, $body, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, string> $headers */
    public static function problem(int $status, string $code, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/problem+json', 'X-Request-Id' => 'req_test'] + $headers, json_encode([
            'type' => 'https://docs.nineradius.dev/errors/' . $code, 'title' => $code, 'status' => $status,
            'code' => $code, 'detail' => 'detail of ' . $code, 'request_id' => 'req_test',
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, string> $headers */
    public static function subscriber(int $status = 200, array $headers = []): Response
    {
        return self::json($status, [
            'id' => 'sub_01jfq2a000000000000000000a', 'username' => 'u1', 'status' => 'active',
            'profile_id' => 'prf_01jfq2a000000000000000000a', 'external_id' => 'CUST-1042', 'version' => 3,
            'valid_until' => '2027-01-31T00:00:00Z', 'bandwidth_override' => ['down_kbps' => 20000, 'up_kbps' => 10000],
            'metadata' => ['plan' => 'home'],
        ], ['ETag' => '"v3"'] + $headers);
    }
}
