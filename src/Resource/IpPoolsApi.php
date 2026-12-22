<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\IpAllocation;
use NineRadius\Model\IpPool;
use NineRadius\Model\Page;
use NineRadius\Paginator;
use NineRadius\Support\Arr;

/** IP pool endpoints. */
final class IpPoolsApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /**
     * Every pool, following the pages. The list's per-pool usage is in $pool->raw['usage'].
     *
     * @return list<IpPool>
     */
    public function list(?RequestOptions $options = null): array
    {
        $out = [];
        foreach (Paginator::iterate(fn (?string $cursor): Page => $this->page(['cursor' => $cursor], $options)) as $pool) {
            $out[] = $pool;
        }

        return $out;
    }

    /**
     * One page of pools. Query: limit, cursor, count.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<IpPool>
     */
    public function page(array $query = [], ?RequestOptions $options = null): Page
    {
        return $this->c->page('ip-pools', $query, static fn (array $a): IpPool => IpPool::fromArray($a), $options);
    }

    /**
     * One page of the pool's leased, static and reserved addresses. Filters: state, q, limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<IpAllocation>
     */
    public function allocations(string $id, array $query = [], ?RequestOptions $options = null): Page
    {
        return $this->c->page(Crud::path('ip-pools', $id, 'allocations'), $query, static fn (array $a): IpAllocation => IpAllocation::fromArray($a), $options);
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, IpAllocation>
     */
    public function allAllocations(string $id, array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->allocations($id, ['cursor' => $cursor] + $query));
    }

    public function get(string $id, ?RequestOptions $options = null): IpPool
    {
        return $this->one($this->c->send('GET', Crud::path('ip-pools', $id), [], null, $options));
    }

    /** @param array<string, mixed> $data name, family (4|6), cidr (required), exclude, kind, nas_group_id */
    public function create(array $data, ?RequestOptions $options = null): IpPool
    {
        return $this->one($this->c->send('POST', 'ip-pools', [], $data, $options));
    }

    /** @param array<string, mixed> $patch JSON Merge Patch */
    public function update(string $id, array $patch, ?RequestOptions $options = null): IpPool
    {
        return $this->one($this->c->patch(Crud::path('ip-pools', $id), $patch, $options));
    }

    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('ip-pools', $id), [], null, $options);
    }

    /** @return array{size: int, used: int, static: int} */
    public function usage(string $id, ?RequestOptions $options = null): array
    {
        $j = $this->c->send('GET', Crud::path('ip-pools', $id, 'usage'), [], null, $options)->json();

        return ['size' => Arr::int($j, 'size'), 'used' => Arr::int($j, 'used'), 'static' => Arr::int($j, 'static')];
    }

    private function one(ApiResponse $r): IpPool
    {
        return IpPool::fromArray($r->json(), $r->etag());
    }
}
