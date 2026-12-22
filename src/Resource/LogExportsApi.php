<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\LogExportTarget;
use NineRadius\Support\Arr;

/**
 * Log export targets: syslog (udp, tcp, tls) or http receivers that get
 * login, session and admin events as RFC 5424, CEF or JSON.
 */
final class LogExportsApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /** @return list<LogExportTarget> */
    public function list(?RequestOptions $options = null): array
    {
        return $this->c->items('log-exports', [], static fn (array $a): LogExportTarget => LogExportTarget::fromArray($a), $options);
    }

    public function get(string $id, ?RequestOptions $options = null): LogExportTarget
    {
        $r = $this->c->send('GET', Crud::path('log-exports', $id), [], null, $options);

        return LogExportTarget::fromArray($r->json(), $r->etag());
    }

    /** @param array<string, mixed> $data name, transport, format, events (required), host, port, url, facility, enabled, … */
    public function create(array $data, ?RequestOptions $options = null): LogExportTarget
    {
        $r = $this->c->send('POST', 'log-exports', [], $data, $options);

        return LogExportTarget::fromArray($r->json(), $r->etag());
    }

    /**
     * Replaces a target (PUT). Guard it with RequestOptions::ifMatch($target->etag).
     *
     * @param array<string, mixed> $data
     */
    public function replace(string $id, array $data, ?RequestOptions $options = null): LogExportTarget
    {
        $r = $this->c->send('PUT', Crud::path('log-exports', $id), [], $data, $options);

        return LogExportTarget::fromArray($r->json(), $r->etag());
    }

    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('log-exports', $id), [], null, $options);
    }

    /**
     * Sends one test message.
     *
     * @return array{ok: bool, latency_ms: int, error: ?string}
     */
    public function test(string $id, ?RequestOptions $options = null): array
    {
        $j = $this->c->send('POST', Crud::path('log-exports', $id, 'test'), [], null, $options)->json();

        return ['ok' => Arr::bool($j, 'ok'), 'latency_ms' => Arr::int($j, 'latency_ms'), 'error' => Arr::strOrNull($j, 'error')];
    }

    /**
     * Events the target gave up on.
     *
     * @return list<array<string, mixed>> id, event_type, event_at, username, attempts, last_error, dead_at
     */
    public function deadLetters(string $id, ?int $limit = null, ?RequestOptions $options = null): array
    {
        return $this->c->items(Crud::path('log-exports', $id, 'dead-letters'), ['limit' => $limit], static fn (array $a): array => $a, $options);
    }

    /** Queues every dead letter again; returns how many. */
    public function retryDeadLetters(string $id, ?RequestOptions $options = null): int
    {
        return Arr::int($this->c->send('POST', Crud::path('log-exports', $id, 'dead-letters/retry'), [], null, $options)->json(), 'count');
    }

    /** Drops every dead letter; returns how many. */
    public function purgeDeadLetters(string $id, ?RequestOptions $options = null): int
    {
        return Arr::int($this->c->send('DELETE', Crud::path('log-exports', $id, 'dead-letters'), [], null, $options)->json(), 'count');
    }
}
