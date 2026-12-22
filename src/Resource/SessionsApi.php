<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\BandwidthSpec;
use NineRadius\Model\CoaRequest;
use NineRadius\Model\Page;
use NineRadius\Model\Session;
use NineRadius\Paginator;
use NineRadius\Support\Arr;

/** Live sessions and CoA. */
final class SessionsApi
{
    /**
     * @readonly
     */
    private Transport $t;
    /** @internal */
    public function __construct(Transport $t)
    {
        $this->t = $t;
    }

    /**
     * Filters: subscriber_id, nas_id, ip, mac, edge_id, count, limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<Session>
     */
    public function list(array $query = [], ?RequestOptions $options = null): Page
    {
        return Page::fromArray($this->t->send('GET', 'sessions', $query, null, $options)->json(), static fn (array $a): Session => Session::fromArray($a));
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, Session>
     */
    public function all(array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor) => $this->list(['cursor' => $cursor] + $query));
    }

    public function get(string $sessionId, ?RequestOptions $options = null): Session
    {
        return Session::fromArray($this->t->send('GET', 'sessions/' . PathId::encode($sessionId), [], null, $options)->json());
    }

    /** @return list<string> CoA request ids */
    public function disconnect(string $sessionId, ?RequestOptions $options = null): array
    {
        return Arr::strList($this->t->send('POST', 'sessions/' . PathId::encode($sessionId) . '/disconnect', [], null, $options)->json(), 'request_ids');
    }

    /**
     * Change a live session's rate and/or attributes (asynchronous).
     *
     * @param list<array{attr: string, value: string}> $attributes
     *
     * @return list<string> CoA request ids
     */
    public function coa(string $sessionId, ?BandwidthSpec $bandwidth = null, array $attributes = [], ?RequestOptions $options = null): array
    {
        $body = [];
        if ($bandwidth !== null) {
            $body['bandwidth'] = $bandwidth->toArray();
        }
        if ($attributes !== []) {
            $body['attributes'] = $attributes;
        }
        if ($body === []) {
            throw new \InvalidArgumentException('radius: CoA needs bandwidth or attributes');
        }

        return Arr::strList($this->t->send('POST', 'sessions/' . PathId::encode($sessionId) . '/coa', [], $body, $options)->json(), 'request_ids');
    }

    public function coaRequest(string $coaRequestId, ?RequestOptions $options = null): CoaRequest
    {
        return CoaRequest::fromArray($this->t->send('GET', 'coa-requests/' . PathId::encode($coaRequestId), [], null, $options)->json());
    }

    /**
     * Closed and live sessions. Filters: subscriber_id, nas_id, ip, at (who
     * had this IP at that moment), from, to (RFC 3339), limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<Session>
     */
    public function history(array $query = [], ?RequestOptions $options = null): Page
    {
        return Page::fromArray($this->t->send('GET', 'session-history', $query, null, $options)->json(), static fn (array $a): Session => Session::fromArray($a));
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, Session>
     */
    public function allHistory(array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->history(['cursor' => $cursor] + $query));
    }
}
