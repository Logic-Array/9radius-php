<?php

declare(strict_types=1);

namespace NineRadius\Exception;

use NineRadius\Http\ApiResponse;
use NineRadius\Support\Arr;

/**
 * A non-2xx answer, with the RFC 9457 problem fields when the body was
 * problem+json. Decide on $problemCode, never on the title or detail text.
 */
final class ApiException extends RadiusException
{
    /**
     * @readonly
     */
    public int $status;
    /**
     * @readonly
     */
    public string $type;
    /**
     * @readonly
     */
    public string $title;
    /**
     * @readonly
     */
    public string $problemCode;
    /**
     * @readonly
     */
    public ?string $detail;
    /**
     * @readonly
     */
    public ?string $requestId;
    /**
     * @var list<array{field: string, code: string, message: ?string}>
     * @readonly
     */
    public array $errors;
    /**
     * @readonly
     */
    public ?float $retryAfterSeconds;
    /**
     * @readonly
     */
    public string $body;
    public const BAD_REQUEST = 'bad_request';
    public const INVALID_CURSOR = 'invalid_cursor';
    public const UNAUTHENTICATED = 'unauthenticated';
    public const FORBIDDEN = 'forbidden';
    public const INSUFFICIENT_SCOPE = 'insufficient_scope';
    public const TENANT_SUSPENDED = 'tenant_suspended';
    public const NOT_FOUND = 'not_found';
    public const CONFLICT = 'conflict';
    public const IDEMPOTENCY_KEY_REUSED = 'idempotency_key_reused';
    public const IDEMPOTENCY_IN_PROGRESS = 'idempotency_in_progress';
    public const PRECONDITION_FAILED = 'precondition_failed';
    public const VALIDATION_FAILED = 'validation_failed';
    public const PRECONDITION_REQUIRED = 'precondition_required';
    public const RATE_LIMITED = 'rate_limited';
    public const INTERNAL = 'internal';
    public const UNAVAILABLE = 'unavailable';
    public const REAUTH_REQUIRED = 'reauth_required';

    /**
     * @param list<array{field: string, code: string, message: ?string}> $errors
     */
    public function __construct(
        int $status,
        string $type,
        string $title,
        string $problemCode,
        ?string $detail,
        ?string $requestId,
        array $errors,
        ?float $retryAfterSeconds,
        string $body
    ) {
        $this->status = $status;
        $this->type = $type;
        $this->title = $title;
        $this->problemCode = $problemCode;
        $this->detail = $detail;
        $this->requestId = $requestId;
        $this->errors = $errors;
        $this->retryAfterSeconds = $retryAfterSeconds;
        $this->body = $body;
        $msg = sprintf('radius: HTTP %d', $status);
        if ($problemCode !== '') {
            $msg .= ' ' . $problemCode;
        }
        $text = $detail ?? $title;
        if ($text !== '') {
            $msg .= ': ' . $text;
        }
        foreach ($errors as $e) {
            $msg .= sprintf(' [%s: %s]', $e['field'], $e['code']);
        }
        if ($requestId !== null && $requestId !== '') {
            $msg .= sprintf(' (request_id %s)', $requestId);
        }
        parent::__construct($msg, $status);
    }

    public static function fromResponse(ApiResponse $r): self
    {
        $p = [];
        if ($r->isJson() && $r->body !== '') {
            $decoded = json_decode($r->body, true);
            if (is_array($decoded)) {
                /** @var array<string, mixed> $decoded */
                $p = $decoded;
            }
        }
        $errors = [];
        foreach (Arr::objList($p, 'errors') as $e) {
            $errors[] = ['field' => Arr::str($e, 'field'), 'code' => Arr::str($e, 'code'), 'message' => Arr::strOrNull($e, 'message')];
        }
        $title = Arr::str($p, 'title');
        if ($title === '') {
            $title = ApiResponse::reasonPhrase($r->status);
        }
        $rid = Arr::strOrNull($p, 'request_id') ?? $r->header('X-Request-Id');

        return new self(
            $r->status,
            Arr::str($p, 'type'),
            $title,
            Arr::str($p, 'code'),
            Arr::strOrNull($p, 'detail'),
            $rid,
            $errors,
            $r->retryAfterSeconds(),
            substr($r->body, 0, 65536),
        );
    }

    public function isTemporary(): bool
    {
        return self::isRetryableStatus($this->status, $this->problemCode);
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }

    public function isPreconditionFailed(): bool
    {
        return $this->status === 412;
    }

    /** 408, 429, 5xx except 501, and 409 idempotency_in_progress. */
    public static function isRetryableStatus(int $status, string $code = ''): bool
    {
        return $status === 408
            || $status === 429
            || ($status === 409 && $code === self::IDEMPOTENCY_IN_PROGRESS)
            || ($status >= 500 && $status !== 501);
    }
}
