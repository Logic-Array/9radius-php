<?php

declare(strict_types=1);

namespace NineRadius\Support;

/**
 * Typed readers for option arrays (the PHP 7.4 stand-in for named arguments).
 *
 * @internal
 */
final class Options
{
    /**
     * @param array<string, mixed> $options
     * @param list<string>         $known
     */
    public static function assertKnown(array $options, array $known, string $what): void
    {
        $unknown = array_diff(array_keys($options), $known);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(sprintf('radius: unknown %s option(s): %s', $what, implode(', ', $unknown)));
        }
    }

    /** @param array<string, mixed> $o */
    public static function int(array $o, string $k, int $default): int
    {
        if (!isset($o[$k])) {
            return $default;
        }
        if (!is_int($o[$k])) {
            throw new \InvalidArgumentException(sprintf('radius: option %s must be an int', $k));
        }

        return $o[$k];
    }

    /** @param array<string, mixed> $o */
    public static function float(array $o, string $k, float $default): float
    {
        if (!isset($o[$k])) {
            return $default;
        }
        if (!is_int($o[$k]) && !is_float($o[$k])) {
            throw new \InvalidArgumentException(sprintf('radius: option %s must be a number', $k));
        }

        return (float) $o[$k];
    }

    /** @param array<string, mixed> $o */
    public static function bool(array $o, string $k, bool $default): bool
    {
        if (!isset($o[$k])) {
            return $default;
        }
        if (!is_bool($o[$k])) {
            throw new \InvalidArgumentException(sprintf('radius: option %s must be a bool', $k));
        }

        return $o[$k];
    }

    /** @param array<string, mixed> $o */
    public static function stringOrNull(array $o, string $k): ?string
    {
        if (!isset($o[$k])) {
            return null;
        }
        if (!is_string($o[$k])) {
            throw new \InvalidArgumentException(sprintf('radius: option %s must be a string', $k));
        }

        return $o[$k];
    }

    /** @param array<string, mixed> $o */
    public static function callableOrNull(array $o, string $k): ?callable
    {
        if (!isset($o[$k])) {
            return null;
        }
        if (!is_callable($o[$k])) {
            throw new \InvalidArgumentException(sprintf('radius: option %s must be callable', $k));
        }

        return $o[$k];
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $o
     * @param class-string<T>      $class
     *
     * @return ?T
     */
    public static function instanceOrNull(array $o, string $k, string $class): ?object
    {
        if (!isset($o[$k])) {
            return null;
        }
        if (!$o[$k] instanceof $class) {
            throw new \InvalidArgumentException(sprintf('radius: option %s must be a %s', $k, $class));
        }

        return $o[$k];
    }
}
