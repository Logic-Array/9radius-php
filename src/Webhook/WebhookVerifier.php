<?php

declare(strict_types=1);

namespace NineRadius\Webhook;

/**
 * Verifies Standard Webhooks signatures:
 * webhook-signature = "v1," . base64(HMAC-SHA256(key, "{id}.{timestamp}.{body}")),
 * several space-separated during a secret rotation. Constant-time compare and
 * a timestamp tolerance (default ±5 minutes) against replays.
 */
final class WebhookVerifier
{
    /**
     * @readonly
     */
    private int $toleranceSeconds;
    public const HEADER_ID = 'webhook-id';
    public const HEADER_TIMESTAMP = 'webhook-timestamp';
    public const HEADER_SIGNATURE = 'webhook-signature';
    public const SECRET_PREFIX = 'whsec_';

    /**
     * @var list<string>
     * @readonly
     */
    private array $keys;

    /**
     * @var \Closure(): int
     * @readonly
     */
    private \Closure $now;

    /**
     * @param string|list<string> $secrets "whsec_<base64>"; give two while switching to a rotated secret
     * @param ?callable(): int    $now     Unix seconds (test hook)
     */
    public function __construct($secrets, int $toleranceSeconds = 300, ?callable $now = null)
    {
        $this->toleranceSeconds = $toleranceSeconds;
        $secrets = is_array($secrets) ? $secrets : [$secrets];
        if ($secrets === []) {
            throw new WebhookException('webhook: no secret', WebhookException::BAD_SECRET);
        }
        $keys = [];
        foreach ($secrets as $s) {
            $keys[] = self::parseSecret($s);
        }
        $this->keys = $keys;
        $this->now = $now !== null ? \Closure::fromCallable($now) : static fn (): int => time();
    }

    public static function parseSecret(string $secret): string
    {
        $secret = trim($secret);
        if (strncmp($secret, self::SECRET_PREFIX, strlen(self::SECRET_PREFIX)) !== 0) {
            throw new WebhookException('webhook: secret must start with ' . self::SECRET_PREFIX, WebhookException::BAD_SECRET);
        }
        $key = base64_decode((string) substr($secret, strlen(self::SECRET_PREFIX)), true);
        if ($key === false || $key === '') {
            throw new WebhookException('webhook: secret is not valid base64', WebhookException::BAD_SECRET);
        }

        return $key;
    }

    public static function sign(string $key, string $id, int $timestamp, string $body): string
    {
        return 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true));
    }

    /**
     * @param array<string, string|list<string>> $headers request headers (any case)
     * @param string                             $body    the raw body exactly as received
     *
     * @throws WebhookException
     */
    public function verify(array $headers, string $body): void
    {
        $h = [];
        foreach ($headers as $k => $v) {
            $h[strtolower((string) $k)] = is_array($v) ? implode(' ', $v) : $v;
        }
        $id = $h[self::HEADER_ID] ?? '';
        $ts = $h[self::HEADER_TIMESTAMP] ?? '';
        $sigs = $h[self::HEADER_SIGNATURE] ?? '';
        if ($id === '' || $ts === '' || $sigs === '') {
            throw new WebhookException('webhook: missing webhook-id, webhook-timestamp or webhook-signature header', WebhookException::MISSING_HEADERS);
        }
        if (!preg_match('/^\d{1,15}$/', $ts)) {
            throw new WebhookException('webhook: invalid timestamp', WebhookException::INVALID_TIMESTAMP);
        }
        $timestamp = (int) $ts;
        if (abs(($this->now)() - $timestamp) > $this->toleranceSeconds) {
            throw new WebhookException('webhook: timestamp outside tolerance', WebhookException::TIMESTAMP_OUT_OF_TOLERANCE);
        }
        $given = preg_split('/\s+/', trim($sigs)) ?: [];
        foreach ($this->keys as $key) {
            $expected = self::sign($key, $id, $timestamp, $body);
            foreach ($given as $sig) {
                if (hash_equals($expected, $sig)) {
                    return;
                }
            }
        }

        throw new WebhookException('webhook: no matching signature', WebhookException::NO_MATCHING_SIGNATURE);
    }
}
