<?php

declare(strict_types=1);

namespace NineRadius\Support;

/** @internal */
final class Time
{
    /** An immutable copy of $t in UTC (DateTimeImmutable::createFromInterface is PHP 8+). */
    public static function utc(\DateTimeInterface $t): \DateTimeImmutable
    {
        $i = $t instanceof \DateTime ? \DateTimeImmutable::createFromMutable($t) : new \DateTimeImmutable('@' . $t->getTimestamp());
        if ($t instanceof \DateTimeImmutable) {
            $i = $t;
        }

        return $i->setTimezone(new \DateTimeZone('UTC'));
    }

    /** RFC 3339 in UTC with a Z suffix, e.g. 2026-12-18T10:00:00Z. */
    public static function rfc3339(\DateTimeInterface $t): string
    {
        return self::utc($t)->format('Y-m-d\TH:i:s\Z');
    }

    /** A calendar date (Y-m-d) as given, without timezone conversion. */
    public static function date(\DateTimeInterface $t): string
    {
        return $t->format('Y-m-d');
    }
}
