<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A hotspot voucher. Fields not mapped here (e.g. usage on a single voucher) are in $raw. */
final class Voucher
{
    /** @readonly */
    public string $id;
    /** @readonly */
    public string $code;
    /** @readonly */
    public string $batchId;
    /** @readonly */
    public int $serial;
    /**
     * unused, active, expired, used_up or disabled.
     * @readonly
     */
    public string $state;
    /** @readonly */
    public string $subscriberId;
    /** @readonly */
    public ?\DateTimeImmutable $activatedAt;
    /** @readonly */
    public ?\DateTimeImmutable $expiresAt;
    /** @readonly */
    public ?\DateTimeImmutable $lastAuthAt;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->id = Arr::str($a, 'id');
        $this->code = Arr::str($a, 'code');
        $this->batchId = Arr::str($a, 'batch_id');
        $this->serial = Arr::int($a, 'serial');
        $this->state = Arr::str($a, 'state');
        $this->subscriberId = Arr::str($a, 'subscriber_id');
        $this->activatedAt = Arr::time($a, 'activated_at');
        $this->expiresAt = Arr::time($a, 'expires_at');
        $this->lastAuthAt = Arr::time($a, 'last_auth_at');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }
}
