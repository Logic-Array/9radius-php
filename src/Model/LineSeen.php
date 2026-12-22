<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** The line (circuit id, remote id, port, NAS) of a subscriber's latest accepted login that carried one. */
final class LineSeen
{
    /** @readonly */
    public ?string $circuitId;
    /** @readonly */
    public ?string $remoteId;
    /** @readonly */
    public ?string $nasPortId;
    /** @readonly */
    public ?string $nasId;
    /** @readonly */
    public ?\DateTimeImmutable $at;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->circuitId = Arr::strOrNull($a, 'circuit_id');
        $this->remoteId = Arr::strOrNull($a, 'remote_id');
        $this->nasPortId = Arr::strOrNull($a, 'nas_port_id');
        $this->nasId = Arr::strOrNull($a, 'nas_id');
        $this->at = Arr::time($a, 'at');
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }
}
