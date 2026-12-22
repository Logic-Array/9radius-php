<?php

declare(strict_types=1);

namespace NineRadius\Exception;

/** Base class of every exception thrown by the SDK. */
class RadiusException extends \RuntimeException
{
    /** Whether repeating the same request later can succeed. */
    public function isTemporary(): bool
    {
        return false;
    }
}
