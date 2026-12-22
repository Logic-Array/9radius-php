<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** One authentication attempt of a subscriber. Fields not mapped here are in $raw. */
final class AuthLogEntry
{
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $at;

    /**
     * accept, reject or challenge.
     * @readonly
     */
    public string $result;

    /**
     * @readonly
     */
    public ?string $reasonCode;

    /**
     * @readonly
     */
    public string $username;

    /**
     * @readonly
     */
    public ?string $nasId;

    /**
     * @readonly
     */
    public ?string $callingStationId;

    /**
     * @readonly
     */
    public ?int $latencyUs;

    /**
     * @var list<array<string, mixed>>
     * @readonly
     */
    public array $trace;

    /**
     * The full decoded object.
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->at = Arr::time($a, 'at');
        $this->result = Arr::str($a, 'result');
        $this->reasonCode = Arr::strOrNull($a, 'reason_code');
        $this->username = Arr::str($a, 'username');
        $this->nasId = Arr::strOrNull($a, 'nas_id');
        $this->callingStationId = Arr::strOrNull($a, 'calling_station_id');
        $this->latencyUs = Arr::intOrNull($a, 'latency_us');
        $this->trace = Arr::objList($a, 'trace');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }
}
