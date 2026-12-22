<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A profile (package). Fields not mapped here are in $raw. */
final class Profile
{
    /**
     * @readonly
     */
    public string $id;

    /**
     * @readonly
     */
    public string $code;

    /**
     * @readonly
     */
    public string $name;

    /**
     * @readonly
     */
    public ?string $externalId;

    /**
     * @readonly
     */
    public ?BandwidthSpec $bandwidth;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $quota;

    /**
     * Fair-usage tiers: threshold_bytes + bandwidth.
     * @var list<array<string, mixed>>
     * @readonly
     */
    public array $fupTiers;

    /**
     * Time-of-day bandwidth schedules.
     * @var list<array<string, mixed>>
     * @readonly
     */
    public array $schedules;

    /**
     * Per service class rates: service_class_id + bandwidth.
     * @var list<array<string, mixed>>
     * @readonly
     */
    public array $serviceRates;

    /**
     * @readonly
     */
    public ?int $simultaneousUse;

    /**
     * @readonly
     */
    public ?int $sessionTimeoutS;

    /**
     * @readonly
     */
    public ?int $idleTimeoutS;

    /**
     * @readonly
     */
    public ?string $ipv4PoolId;

    /**
     * @readonly
     */
    public ?string $ipv6PoolId;

    /**
     * @readonly
     */
    public ?string $redirectProfileId;

    /**
     * @readonly
     */
    public ?string $suspendedAction;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $metadata;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $createdAt;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $updatedAt;

    /**
     * @readonly
     */
    public ?int $version;

    /**
     * ETag of the response (send it back with RequestOptions::ifMatch).
     * @readonly
     */
    public ?string $etag;

    /**
     * The full decoded object.
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a, ?string $etag)
    {
        $this->id = Arr::str($a, 'id');
        $this->code = Arr::str($a, 'code');
        $this->name = Arr::str($a, 'name');
        $this->externalId = Arr::strOrNull($a, 'external_id');
        $this->bandwidth = self::bandwidth($a, 'bandwidth');
        $this->quota = Arr::obj($a, 'quota');
        $this->fupTiers = Arr::objList($a, 'fup_tiers');
        $this->schedules = Arr::objList($a, 'schedules');
        $this->serviceRates = Arr::objList($a, 'service_rates');
        $this->simultaneousUse = Arr::intOrNull($a, 'simultaneous_use');
        $this->sessionTimeoutS = Arr::intOrNull($a, 'session_timeout_s');
        $this->idleTimeoutS = Arr::intOrNull($a, 'idle_timeout_s');
        $this->ipv4PoolId = Arr::strOrNull($a, 'ipv4_pool_id');
        $this->ipv6PoolId = Arr::strOrNull($a, 'ipv6_pool_id');
        $this->redirectProfileId = Arr::strOrNull($a, 'redirect_profile_id');
        $this->suspendedAction = Arr::strOrNull($a, 'suspended_action');
        $this->metadata = Arr::obj($a, 'metadata');
        $this->createdAt = Arr::time($a, 'created_at');
        $this->updatedAt = Arr::time($a, 'updated_at');
        $this->version = Arr::intOrNull($a, 'version');
        $this->etag = $etag;
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a, ?string $etag = null): self
    {
        return new self($a, $etag);
    }

    /** @param array<string, mixed> $a */
    private static function bandwidth(array $a, string $k): ?BandwidthSpec
    {
        $bw = Arr::obj($a, $k);

        return $bw === [] ? null : BandwidthSpec::fromArray($bw);
    }
}
