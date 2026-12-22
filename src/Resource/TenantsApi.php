<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\Tenant;

/** Tenant endpoints (platform API keys only). */
final class TenantsApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /** @return list<Tenant> */
    public function list(?RequestOptions $options = null): array
    {
        return $this->c->items('tenants', [], static fn (array $a): Tenant => Tenant::fromArray($a), $options);
    }

    public function get(string $id, ?RequestOptions $options = null): Tenant
    {
        return $this->one($this->c->send('GET', Crud::path('tenants', $id), [], null, $options));
    }

    /** @param array<string, mixed> $data slug, name (required), timezone, realms, limits, external_id, … */
    public function create(array $data, ?RequestOptions $options = null): Tenant
    {
        return $this->one($this->c->send('POST', 'tenants', [], $data, $options));
    }

    /** @param array<string, mixed> $patch JSON Merge Patch, e.g. ['status' => 'suspended'] */
    public function update(string $id, array $patch, ?RequestOptions $options = null): Tenant
    {
        return $this->one($this->c->patch(Crud::path('tenants', $id), $patch, $options));
    }

    private function one(ApiResponse $r): Tenant
    {
        return Tenant::fromArray($r->json(), $r->etag());
    }
}
