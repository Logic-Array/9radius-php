<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/**
 * One page of a cursor-paginated list.
 *
 * @template T
 */
final class Page
{
    /**
     * @var list<T>
     * @readonly
     */
    public array $data;
    /**
     * @readonly
     */
    public ?string $nextCursor;
    /**
     * Matching rows of the whole list; only when asked with count=true.
     * @readonly
     */
    public ?int $total;
    /**
     * false: $total is an estimate (above 10000 rows); only with count=true.
     * @readonly
     */
    public ?bool $totalExact;
    /**
     * @param list<T> $data
     */
    public function __construct(array $data, ?string $nextCursor, ?int $total = null, ?bool $totalExact = null)
    {
        $this->data = $data;
        $this->nextCursor = $nextCursor;
        $this->total = $total;
        $this->totalExact = $totalExact;
    }

    /**
     * Builds a page from a decoded list body.
     *
     * @template U
     *
     * @param array<string, mixed>              $j
     * @param callable(array<string, mixed>): U $map
     *
     * @return Page<U>
     */
    public static function fromArray(array $j, callable $map): self
    {
        $items = [];
        foreach (Arr::objList($j, 'data') as $a) {
            $items[] = $map($a);
        }
        $exact = $j['total_exact'] ?? null;

        return new self($items, Arr::strOrNull($j, 'next_cursor'), Arr::intOrNull($j, 'total'), is_bool($exact) ? $exact : null);
    }

    public function hasMore(): bool
    {
        return $this->nextCursor !== null && $this->nextCursor !== '';
    }
}
