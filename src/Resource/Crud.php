<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\Page;
use NineRadius\Support\Arr;

/**
 * Shared request helpers of the resource classes. Every call goes through
 * Transport: retries, Idempotency-Key on mutations, If-Match from options.
 *
 * @internal
 */
final class Crud
{
    public const MERGE_PATCH = 'application/merge-patch+json';

    /** @readonly */
    private Transport $t;

    public function __construct(Transport $t)
    {
        $this->t = $t;
    }

    /**
     * @param array<string, scalar|null>          $query
     * @param array<array-key, mixed>|string|null $body
     */
    public function send(string $method, string $path, array $query = [], $body = null, ?RequestOptions $options = null, ?string $contentType = null): ApiResponse
    {
        return $this->t->send($method, $path, $query, $body, $options, $contentType);
    }

    /** @param array<string, mixed> $patch */
    public function patch(string $path, array $patch, ?RequestOptions $options = null): ApiResponse
    {
        if ($patch === []) {
            throw new \InvalidArgumentException('radius: empty patch');
        }

        return $this->t->send('PATCH', $path, [], $patch, $options, self::MERGE_PATCH);
    }

    /**
     * Decodes a paginated list.
     *
     * @template T
     *
     * @param array<string, scalar|null>              $query
     * @param callable(array<string, mixed>): T       $map
     *
     * @return Page<T>
     */
    public function page(string $path, array $query, callable $map, ?RequestOptions $options = null): Page
    {
        return Page::fromArray($this->t->send('GET', $path, $query, null, $options)->json(), $map);
    }

    /**
     * Decodes an unpaginated {"data": [...]} list.
     *
     * @template T
     *
     * @param array<string, scalar|null>        $query
     * @param callable(array<string, mixed>): T $map
     *
     * @return list<T>
     */
    public function items(string $path, array $query, callable $map, ?RequestOptions $options = null): array
    {
        $out = [];
        foreach (Arr::objList($this->t->send('GET', $path, $query, null, $options)->json(), 'data') as $a) {
            $out[] = $map($a);
        }

        return $out;
    }

    /** "profiles/ext:P1" from ("profiles", "ext:P1"), with the id encoded. */
    public static function path(string $base, string $id, string $suffix = ''): string
    {
        return $base . '/' . PathId::encode($id) . ($suffix !== '' ? '/' . $suffix : '');
    }
}
