<?php

declare(strict_types=1);

namespace NineRadius\Http;

use Psr\Http\Message\ResponseInterface;
use NineRadius\Support\Json;

/** A fully read HTTP response. */
final class ApiResponse
{
    /**
     * @readonly
     */
    public int $status;
    /**
     * @var array<string, list<string>>
     * @readonly
     */
    public array $headers;
    /**
     * @readonly
     */
    public string $body;
    /**
     * @param array<string, list<string>> $headers lower-cased names
     */
    public function __construct(int $status, array $headers, string $body)
    {
        $this->status = $status;
        $this->headers = $headers;
        $this->body = $body;
    }

    public static function fromPsr(ResponseInterface $r): self
    {
        $h = [];
        foreach ($r->getHeaders() as $name => $values) {
            $h[strtolower((string) $name)] = array_values(array_map('strval', $values));
        }

        return new self($r->getStatusCode(), $h, (string) $r->getBody());
    }

    public function header(string $name): ?string
    {
        $v = $this->headers[strtolower($name)] ?? [];

        return $v === [] ? null : implode(', ', $v);
    }

    public function etag(): ?string
    {
        return $this->header('ETag');
    }

    public function requestId(): ?string
    {
        return $this->header('X-Request-Id');
    }

    /** True when the server answered from its idempotency store (already applied). */
    public function replayed(): bool
    {
        return strtolower($this->header('Idempotent-Replayed') ?? '') === 'true';
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function isJson(): bool
    {
        $ct = strtolower(trim(explode(';', $this->header('Content-Type') ?? '')[0]));

        return $ct === 'application/json' || substr($ct, -5) === '+json';
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        return Json::decodeObject($this->body);
    }

    /** Retry-After in seconds (delta-seconds or HTTP date), null when absent. */
    public function retryAfterSeconds(?float $now = null): ?float
    {
        $v = trim($this->header('Retry-After') ?? '');
        if ($v === '') {
            return null;
        }
        if (ctype_digit($v)) {
            return (float) $v;
        }
        $t = strtotime($v);
        if ($t === false) {
            return null;
        }

        return max(0.0, $t - ($now ?? microtime(true)));
    }

    public static function reasonPhrase(int $status): string
    {
        return [
            400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
            408 => 'Request Timeout', 409 => 'Conflict', 412 => 'Precondition Failed', 422 => 'Unprocessable Content',
            428 => 'Precondition Required', 429 => 'Too Many Requests', 500 => 'Internal Server Error',
            501 => 'Not Implemented', 502 => 'Bad Gateway', 503 => 'Service Unavailable', 504 => 'Gateway Timeout',
        ][$status] ?? 'HTTP ' . $status;
    }
}
