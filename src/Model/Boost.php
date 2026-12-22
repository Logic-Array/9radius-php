<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A temporary bandwidth boost. Fields not mapped here are in $raw. */
final class Boost
{
    /**
     * @readonly
     */
    public string $id;

    /**
     * @readonly
     */
    public ?BandwidthSpec $bandwidth;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $startsAt;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $endsAt;

    /**
     * @readonly
     */
    public bool $resetFup;

    /**
     * @readonly
     */
    public ?string $reason;

    /**
     * @readonly
     */
    public ?string $externalId;

    /**
     * scheduled, active or ended.
     * @readonly
     */
    public ?string $state;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $endedAt;

    /**
     * @readonly
     */
    public ?int $version;

    /**
     * The full decoded object.
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->id = Arr::str($a, 'id');
        $this->bandwidth = self::bandwidth($a, 'bandwidth');
        $this->startsAt = Arr::time($a, 'starts_at');
        $this->endsAt = Arr::time($a, 'ends_at');
        $this->resetFup = Arr::bool($a, 'reset_fup');
        $this->reason = Arr::strOrNull($a, 'reason');
        $this->externalId = Arr::strOrNull($a, 'external_id');
        $this->state = Arr::strOrNull($a, 'state');
        $this->endedAt = Arr::time($a, 'ended_at');
        $this->version = Arr::intOrNull($a, 'version');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }

    /** @param array<string, mixed> $a */
    private static function bandwidth(array $a, string $k): ?BandwidthSpec
    {
        $bw = Arr::obj($a, $k);

        return $bw === [] ? null : BandwidthSpec::fromArray($bw);
    }
}
