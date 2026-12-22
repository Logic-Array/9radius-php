<?php

declare(strict_types=1);

namespace NineRadius\Webhook;

use NineRadius\Exception\RadiusException;

final class WebhookException extends RadiusException
{
    public const MISSING_HEADERS = 1;
    public const INVALID_TIMESTAMP = 2;
    public const TIMESTAMP_OUT_OF_TOLERANCE = 3;
    public const NO_MATCHING_SIGNATURE = 4;
    public const BAD_EVENT = 5;
    public const BAD_SECRET = 6;
}
