<?php

declare(strict_types=1);

namespace NineRadius\Support;

/**
 * Typed readers for decoded JSON objects.
 *
 * @internal
 */
final class Arr
{
    /** @param array<string, mixed> $a */
    public static function str(array $a, string $k, string $default = ''): string
    {
        $v = $a[$k] ?? null;

        return is_scalar($v) ? (string) $v : $default;
    }

    /** @param array<string, mixed> $a */
    public static function strOrNull(array $a, string $k): ?string
    {
        $v = $a[$k] ?? null;

        return is_scalar($v) ? (string) $v : null;
    }

    /** @param array<string, mixed> $a */
    public static function int(array $a, string $k, int $default = 0): int
    {
        $v = $a[$k] ?? null;

        return is_numeric($v) ? (int) $v : $default;
    }

    /** @param array<string, mixed> $a */
    public static function intOrNull(array $a, string $k): ?int
    {
        $v = $a[$k] ?? null;

        return is_numeric($v) ? (int) $v : null;
    }

    /** @param array<string, mixed> $a */
    public static function bool(array $a, string $k, bool $default = false): bool
    {
        $v = $a[$k] ?? null;

        return is_bool($v) ? $v : $default;
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return array<string, mixed>
     */
    public static function obj(array $a, string $k): array
    {
        $v = $a[$k] ?? null;
        if (!is_array($v)) {
            return [];
        }

        /** @var array<string, mixed> $v */
        return $v;
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return list<array<string, mixed>>
     */
    public static function objList(array $a, string $k): array
    {
        $v = $a[$k] ?? null;
        if (!is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return list<string>
     */
    public static function strList(array $a, string $k): array
    {
        $v = $a[$k] ?? null;
        if (!is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $item) {
            if (is_scalar($item)) {
                $out[] = (string) $item;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $a */
    public static function time(array $a, string $k): ?\DateTimeImmutable
    {
        $v = $a[$k] ?? null;
        if (!is_string($v) || $v === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($v);
        } catch (\Exception $exception) {
            return null;
        }
    }
}
