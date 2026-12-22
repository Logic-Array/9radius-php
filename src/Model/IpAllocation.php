<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** One leased, static or reserved address (or IPv6 prefix) of an IP pool. Fields not mapped here are in $raw. */
final class IpAllocation
{
    /**
     * Address or prefix in CIDR notation.
     * @readonly
     */
    public string $ip;
    /**
     * leased, static or reserved.
     * @readonly
     */
    public string $state;
    /** @readonly */
    public ?string $subscriberId;
    /** @readonly */
    public ?string $username;
    /** @readonly */
    public ?string $sessionId;
    /** @readonly */
    public ?\DateTimeImmutable $since;
    /** @readonly */
    public ?\DateTimeImmutable $leasedUntil;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $sub = Arr::obj($a, 'subscriber');
        $this->ip = Arr::str($a, 'ip');
        $this->state = Arr::str($a, 'state');
        $this->subscriberId = Arr::strOrNull($sub, 'id');
        $this->username = Arr::strOrNull($sub, 'username');
        $this->sessionId = Arr::strOrNull($a, 'session_id');
        $this->since = Arr::time($a, 'since');
        $this->leasedUntil = Arr::time($a, 'leased_until');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }
}
