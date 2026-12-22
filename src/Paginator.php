<?php

declare(strict_types=1);

namespace NineRadius;

use NineRadius\Model\Page;

final class Paginator
{
    /**
     * Iterates over every item of a cursor-paginated list, loading pages
     * lazily. Stops when next_cursor is null (or repeats, defensively).
     *
     * @template T
     *
     * @param callable(?string): Page<T> $fetch loads the page for a cursor (null = first)
     *
     * @return \Generator<int, T>
     */
    public static function iterate(callable $fetch): \Generator
    {
        $cursor = null;
        do {
            $page = $fetch($cursor);
            foreach ($page->data as $item) {
                yield $item;
            }
            if (!$page->hasMore() || $page->nextCursor === $cursor) {
                return;
            }
            $cursor = $page->nextCursor;
        } while (true);
    }
}
