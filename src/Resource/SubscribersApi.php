<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Exception\ApiException;
use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\AuthLogEntry;
use NineRadius\Model\Boost;
use NineRadius\Model\FramedRoute;
use NineRadius\Model\LineSeen;
use NineRadius\Model\Page;
use NineRadius\Model\Subscriber;
use NineRadius\Model\UsagePoint;
use NineRadius\Paginator;
use NineRadius\Support\Arr;
use NineRadius\Support\Time;

/**
 * Subscriber endpoints. Every $id accepts "sub_…" or RadiusClient::extId($erpId).
 * Request bodies are arrays in the API's snake_case JSON shape.
 */
final class SubscribersApi
{
    public const LINE_LOCK_OFF = 'off';
    public const LINE_LOCK_LEARN = 'learn';
    public const LINE_LOCK_ENFORCE = 'enforce';
    public const LINE_LOCK_NOTIFY = 'notify';

    private const LINE_PARTS = ['circuit_id', 'remote_id', 'nas_port_id', 'nas_id'];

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
     * @param array<string, mixed> $data username, profile_id (required), password, external_id, valid_until, …
     */
    public function create(array $data, ?RequestOptions $options = null): Subscriber
    {
        return $this->one($this->t->send('POST', 'subscribers', [], $data, $options));
    }

    public function get(string $id, ?RequestOptions $options = null): Subscriber
    {
        return $this->one($this->t->send('GET', 'subscribers/' . PathId::encode($id), [], null, $options));
    }

    /**
     * JSON Merge Patch: only the keys given change; null clears a field.
     * Status, profile, validity and bandwidth changes reach live sessions by CoA.
     *
     * @param array<string, mixed> $patch
     */
    public function update(string $id, array $patch, ?RequestOptions $options = null): Subscriber
    {
        if ($patch === []) {
            throw new \InvalidArgumentException('radius: empty patch');
        }

        return $this->one($this->t->send('PATCH', 'subscribers/' . PathId::encode($id), [], $patch, $options, 'application/merge-patch+json'));
    }

    /** Moves the subscriber to another profile ("prf_…" or "ext:…"). */
    public function changeProfile(string $id, string $profileId, ?RequestOptions $options = null): Subscriber
    {
        return $this->update($id, ['profile_id' => $profileId], $options);
    }

    /**
     * Read-modify-write with If-Match: $fn gets the current subscriber and
     * returns a patch; on 412 (changed meanwhile) it re-reads, up to 3 times.
     *
     * @param callable(Subscriber): array<string, mixed> $fn
     */
    public function modify(string $id, callable $fn, ?RequestOptions $options = null): Subscriber
    {
        $options ??= new RequestOptions();
        $last = null;
        for ($i = 0; $i < 3; $i++) {
            $current = $this->get($id);
            $etag = $current->etag ?? '';
            try {
                return $this->update($id, $fn($current), $options->withIfMatch($etag));
            } catch (ApiException $e) {
                if (!$e->isPreconditionFailed()) {
                    throw $e;
                }
                $last = $e;
            }
        }

        throw $last;
    }

    /** @param array<string, mixed> $body */
    public function action(string $id, string $action, array $body = [], ?RequestOptions $options = null): Subscriber
    {
        return $this->one($this->t->send('POST', 'subscribers/' . PathId::encode($id) . '/actions/' . rawurlencode($action), [], $body === [] ? '{}' : $body, $options));
    }

    public function activate(string $id, ?string $reason = null, ?RequestOptions $options = null): Subscriber
    {
        return $this->action($id, 'activate', $this->reason($reason), $options);
    }

    public function suspend(string $id, ?string $reason = null, ?RequestOptions $options = null): Subscriber
    {
        return $this->action($id, 'suspend', $this->reason($reason), $options);
    }

    public function disable(string $id, ?string $reason = null, ?RequestOptions $options = null): Subscriber
    {
        return $this->action($id, 'disable', $this->reason($reason), $options);
    }

    public function renew(string $id, \DateTimeInterface $validUntil, ?string $reason = null, ?RequestOptions $options = null): Subscriber
    {
        $body = $this->reason($reason);
        $body['valid_until'] = Time::rfc3339($validUntil);

        return $this->action($id, 'renew', $body, $options);
    }

    /** Soft delete; live sessions are disconnected. */
    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->t->send('DELETE', 'subscribers/' . PathId::encode($id), [], null, $options);
    }

    /**
     * Disconnect every live session (CoA Disconnect-Request, asynchronous).
     *
     * @return list<string> CoA request ids (coa_…): follow them with SessionsApi::coaRequest() or coa.* events
     */
    public function disconnect(string $id, ?RequestOptions $options = null): array
    {
        return Arr::strList($this->t->send('POST', 'subscribers/' . PathId::encode($id) . '/disconnect', [], null, $options)->json(), 'request_ids');
    }

    /**
     * @param 'day'|'month' $granularity
     * @param ?string       $tz          IANA time zone of the day boundaries (default: the tenant's)
     *
     * @return list<UsagePoint>
     */
    public function usage(string $id, \DateTimeInterface $from, \DateTimeInterface $to, string $granularity = 'day', ?RequestOptions $options = null, ?string $tz = null): array
    {
        $r = $this->t->send('GET', 'subscribers/' . PathId::encode($id) . '/usage', [
            'granularity' => $granularity, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'tz' => $tz,
        ], null, $options);

        return array_map(\Closure::fromCallable([UsagePoint::class, 'fromArray']), Arr::objList($r->json(), 'data'));
    }

    /**
     * Effective profile, bandwidth (with source layer) and quota state.
     *
     * @return array<string, mixed>
     */
    public function effective(string $id, ?RequestOptions $options = null): array
    {
        return $this->t->send('GET', 'subscribers/' . PathId::encode($id) . '/effective', [], null, $options)->json();
    }

    /**
     * One page. Filters: status, profile_id, external_id, q, updated_since, include_deleted, sort, limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<Subscriber>
     */
    public function list(array $query = [], ?RequestOptions $options = null): Page
    {
        return Page::fromArray($this->t->send('GET', 'subscribers', $query, null, $options)->json(), static fn (array $a): Subscriber => Subscriber::fromArray($a));
    }

    /**
     * Every subscriber matching $query, page by page (use updated_since + include_deleted for reconciliation).
     *
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, Subscriber>
     */
    public function all(array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor) => $this->list(['cursor' => $cursor] + $query));
    }

    /**
     * Temporary bandwidth boost; give ends_at or duration_s (>= 60).
     *
     * @param array<string, mixed> $data bandwidth (required), ends_at|duration_s, starts_at, reset_fup, reason, external_id
     */
    public function createBoost(string $id, array $data, ?RequestOptions $options = null): Boost
    {
        return Boost::fromArray($this->t->send('POST', 'subscribers/' . PathId::encode($id) . '/boosts', [], $data, $options)->json());
    }

    /**
     * One page of the subscriber's boosts. Filters: state (scheduled, active, ended), limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<Boost>
     */
    public function boosts(string $id, array $query = [], ?RequestOptions $options = null): Page
    {
        return Page::fromArray($this->t->send('GET', 'subscribers/' . PathId::encode($id) . '/boosts', $query, null, $options)->json(), static fn (array $a): Boost => Boost::fromArray($a));
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, Boost>
     */
    public function allBoosts(string $id, array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->boosts($id, ['cursor' => $cursor] + $query));
    }

    /** Ends a boost early. Pass RequestOptions::ifMatch(RadiusClient::versionEtag($boost->version)) to guard it. */
    public function endBoost(string $id, string $boostId, ?RequestOptions $options = null): void
    {
        $this->t->send('DELETE', 'subscribers/' . PathId::encode($id) . '/boosts/' . PathId::encode($boostId), [], null, $options);
    }

    /**
     * Authentication attempts. Filters: from, to (RFC 3339), result (accept, reject, challenge), limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<AuthLogEntry>
     */
    public function authLog(string $id, array $query = [], ?RequestOptions $options = null): Page
    {
        return Page::fromArray($this->t->send('GET', 'subscribers/' . PathId::encode($id) . '/auth-log', $query, null, $options)->json(), static fn (array $a): AuthLogEntry => AuthLogEntry::fromArray($a));
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, AuthLogEntry>
     */
    public function allAuthLog(string $id, array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->authLog($id, ['cursor' => $cursor] + $query));
    }

    /**
     * Binds the login to a line or port. $line keys: circuit_id, remote_id,
     * nas_port_id, nas_id; a key that is absent stays unchanged, null or ''
     * clears that part (it is then not compared).
     *
     * @param 'off'|'learn'|'enforce'|'notify' $mode
     * @param array<string, ?string>           $line
     */
    public function setLineBinding(string $id, string $mode, array $line = [], ?bool $lockNas = null, ?RequestOptions $options = null): Subscriber
    {
        $patch = ['line_lock_mode' => $mode];
        foreach ($line as $k => $v) {
            if (!in_array($k, self::LINE_PARTS, true)) {
                throw new \InvalidArgumentException(sprintf('radius: unknown line part "%s"', $k));
            }
            $patch['line_' . $k] = $v === '' ? null : $v;
        }
        if ($lockNas !== null) {
            $patch['line_lock_nas'] = $lockNas;
        }

        return $this->update($id, $patch, $options);
    }

    /** Forgets the bound line and learns the line of the next accepted login, which is then enforced. */
    public function learnLine(string $id, bool $lockNas = false, ?RequestOptions $options = null): Subscriber
    {
        return $this->update($id, ['line_lock_mode' => self::LINE_LOCK_LEARN, 'line_lock_nas' => $lockNas] + $this->noLine(), $options);
    }

    /** Turns the line lock off and forgets the bound line. */
    public function clearLineBinding(string $id, ?RequestOptions $options = null): Subscriber
    {
        return $this->update($id, ['line_lock_mode' => self::LINE_LOCK_OFF] + $this->noLine(), $options);
    }

    /** The line of the latest accepted login that carried one (null: none seen yet). */
    public function lastSeenLine(string $id, ?RequestOptions $options = null): ?LineSeen
    {
        return $this->get($id, $options)->lineLastSeen;
    }

    /**
     * Binds the line of the latest accepted login, guarded by If-Match.
     *
     * @param 'enforce'|'notify' $mode
     *
     * @throws \RuntimeException when no login carried a line yet
     */
    public function bindLastSeenLine(string $id, string $mode = self::LINE_LOCK_ENFORCE, ?RequestOptions $options = null): Subscriber
    {
        return $this->modify($id, static function (Subscriber $s) use ($mode): array {
            $seen = $s->lineLastSeen;
            if ($seen === null) {
                throw new \RuntimeException('radius: no line seen for this subscriber yet');
            }

            return [
                'line_lock_mode' => $mode,
                'line_circuit_id' => $seen->circuitId,
                'line_remote_id' => $seen->remoteId,
                'line_nas_port_id' => $seen->nasPortId,
                'line_nas_id' => $seen->nasId,
            ];
        }, $options);
    }

    /**
     * Replaces the routed subnets (at most 32), sent as Framed-Route /
     * Framed-IPv6-Route from the next login on. [] removes them. An overlap
     * with another subscriber or a pool is a 409 (ApiException).
     *
     * @param list<FramedRoute|array{prefix: string, gateway?: ?string, metric?: ?int}> $routes
     */
    public function setFramedRoutes(string $id, array $routes, ?RequestOptions $options = null): Subscriber
    {
        $items = [];
        foreach ($routes as $r) {
            $items[] = $r instanceof FramedRoute ? $r->toArray() : $r;
        }

        return $this->one($this->t->send('PUT', 'subscribers/' . PathId::encode($id) . '/framed-routes', [], ['items' => $items], $options));
    }

    public function clearFramedRoutes(string $id, ?RequestOptions $options = null): Subscriber
    {
        return $this->setFramedRoutes($id, [], $options);
    }

    /** @return list<FramedRoute> */
    public function framedRoutes(string $id, ?RequestOptions $options = null): array
    {
        return $this->get($id, $options)->framedRoutes;
    }

    /** @return array<string, null> */
    private function noLine(): array
    {
        return ['line_circuit_id' => null, 'line_remote_id' => null, 'line_nas_port_id' => null, 'line_nas_id' => null];
    }

    private function one(ApiResponse $r): Subscriber
    {
        return Subscriber::fromArray($r->json(), $r->etag());
    }

    /** @return array<string, mixed> */
    private function reason(?string $reason): array
    {
        return $reason !== null && $reason !== '' ? ['reason' => $reason] : [];
    }
}
