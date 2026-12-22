<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\Nas;
use NineRadius\Model\Page;
use NineRadius\Paginator;

/** NAS (router) endpoints. Every $id accepts "nas_…" or RadiusClient::extId($erpId). */
final class NasApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /**
     * One page. Filters: status (up, down, unknown), nas_group_id, limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<Nas>
     */
    public function list(array $query = [], ?RequestOptions $options = null): Page
    {
        return $this->c->page('nas', $query, static fn (array $a): Nas => Nas::fromArray($a), $options);
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, Nas>
     */
    public function all(array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->list(['cursor' => $cursor] + $query));
    }

    public function get(string $id, ?RequestOptions $options = null): Nas
    {
        return $this->one($this->c->send('GET', Crud::path('nas', $id), [], null, $options));
    }

    /** @param array<string, mixed> $data name, vendor, source, secret (required), external_id, coa_port, … */
    public function create(array $data, ?RequestOptions $options = null): Nas
    {
        return $this->one($this->c->send('POST', 'nas', [], $data, $options));
    }

    /** @param array<string, mixed> $patch JSON Merge Patch */
    public function update(string $id, array $patch, ?RequestOptions $options = null): Nas
    {
        return $this->one($this->c->patch(Crud::path('nas', $id), $patch, $options));
    }

    /** Live sessions of the NAS are closed by the server. */
    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('nas', $id), [], null, $options);
    }

    /**
     * Probes the NAS. Each key holds ['ok' => bool, 'latency_ms' => int, 'error' => string] when checked.
     *
     * @return array<string, mixed> status_server, coa_port, driver
     */
    public function test(string $id, ?RequestOptions $options = null): array
    {
        return $this->c->send('POST', Crud::path('nas', $id, 'actions/test'), [], null, $options)->json();
    }

    /**
     * The vendor config to paste on the NAS.
     *
     * @param ?string $version routeros6 or routeros7 (MikroTik)
     *
     * @return array<string, mixed> vendor, version, text, placeholders (list of name + description)
     */
    public function configSnippet(string $id, ?string $vendor = null, ?string $version = null, ?RequestOptions $options = null): array
    {
        return $this->c->send('GET', Crud::path('nas', $id, 'config-snippet'), ['vendor' => $vendor, 'version' => $version], null, $options)->json();
    }

    private function one(ApiResponse $r): Nas
    {
        return Nas::fromArray($r->json(), $r->etag());
    }
}
