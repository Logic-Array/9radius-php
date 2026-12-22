<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** One row of the top-usage report. */
final class TopUser
{
    /** @readonly */
    public string $subscriberId;
    /** @readonly */
    public string $username;
    /** @readonly */
    public ?string $externalId;
    /** @readonly */
    public int $bytesIn;
    /** @readonly */
    public int $bytesOut;

    private function __construct(string $subscriberId, string $username, ?string $externalId, int $bytesIn, int $bytesOut)
    {
        $this->subscriberId = $subscriberId;
        $this->username = $username;
        $this->externalId = $externalId;
        $this->bytesIn = $bytesIn;
        $this->bytesOut = $bytesOut;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $s = Arr::obj($a, 'subscriber');

        return new self(Arr::str($s, 'id'), Arr::str($s, 'username'), Arr::strOrNull($s, 'external_id'), Arr::int($a, 'bytes_in'), Arr::int($a, 'bytes_out'));
    }
}
