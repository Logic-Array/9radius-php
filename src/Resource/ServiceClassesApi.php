<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\ServiceClass;

/** Service class endpoints (traffic classes such as BDIX that get their own rate in a profile). */
final class ServiceClassesApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /** @return list<ServiceClass> */
    public function list(?RequestOptions $options = null): array
    {
        return $this->c->items('service-classes', [], static fn (array $a): ServiceClass => ServiceClass::fromArray($a), $options);
    }

    public function get(string $id, ?RequestOptions $options = null): ServiceClass
    {
        return $this->one($this->c->send('GET', Crud::path('service-classes', $id), [], null, $options));
    }

    /** @param array<string, mixed> $data code, name (required), match */
    public function create(array $data, ?RequestOptions $options = null): ServiceClass
    {
        return $this->one($this->c->send('POST', 'service-classes', [], $data, $options));
    }

    /** @param array<string, mixed> $patch JSON Merge Patch */
    public function update(string $id, array $patch, ?RequestOptions $options = null): ServiceClass
    {
        return $this->one($this->c->patch(Crud::path('service-classes', $id), $patch, $options));
    }

    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('service-classes', $id), [], null, $options);
    }

    private function one(ApiResponse $r): ServiceClass
    {
        return ServiceClass::fromArray($r->json(), $r->etag());
    }
}
