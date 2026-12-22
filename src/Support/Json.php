<?php

declare(strict_types=1);

namespace NineRadius\Support;

use NineRadius\Exception\RadiusException;

/** @internal */
final class Json
{
    /**
     * @param mixed $value
     */
    public static function encode($value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        } catch (\JsonException $e) {
            throw new RadiusException('radius: cannot encode JSON: ' . $e->getMessage(), 0, $e);
        }
    }

    /** @return array<string, mixed> */
    public static function decodeObject(string $json): array
    {
        if ($json === '') {
            return [];
        }
        try {
            $v = json_decode($json, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new RadiusException('radius: invalid JSON response: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($v)) {
            throw new RadiusException('radius: expected a JSON object');
        }

        /** @var array<string, mixed> $v */
        return $v;
    }
}
