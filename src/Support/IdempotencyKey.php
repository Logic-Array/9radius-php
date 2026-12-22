<?php

declare(strict_types=1);

namespace NineRadius\Support;

final class IdempotencyKey
{
    private const ALPHABET = '0123456789abcdefghjkmnpqrstvwxyz';

    /** Returns a random key: "idk_" followed by 26 base32 characters (128 bits). */
    public static function generate(): string
    {
        $bytes = random_bytes(17);
        $bits = '';
        foreach (str_split($bytes) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        for ($i = 0; $i < 26; $i++) {
            $out .= self::ALPHABET[(int) bindec((string) substr($bits, $i * 5, 5))];
        }

        return 'idk_' . $out;
    }
}
