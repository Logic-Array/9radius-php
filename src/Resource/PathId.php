<?php

declare(strict_types=1);

namespace NineRadius\Resource;

/** @internal */
final class PathId
{
    /** Encodes an id path segment, keeping the "ext:" colon readable. */
    public static function encode(string $id): string
    {
        return str_replace('%3A', ':', rawurlencode($id));
    }
}
