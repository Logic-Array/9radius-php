<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A subscriber as returned by the API. Fields not mapped here are in $raw. */
final class Subscriber
{
    /**
     * @readonly
     */
    public string $id;
    /**
     * @readonly
     */
    public string $username;
    /**
     * @readonly
     */
    public string $status;
    /**
     * @readonly
     */
    public string $profileId;
    /**
     * @readonly
     */
    public ?string $externalId;
    /**
     * @readonly
     */
    public ?string $authType;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $validFrom;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $validUntil;
    /**
     * @readonly
     */
    public ?BandwidthSpec $bandwidthOverride;
    /**
     * @readonly
     */
    public ?int $simultaneousUse;
    /**
     * @readonly
     */
    public ?string $staticIpv4;
    /**
     * @var list<string>
     * @readonly
     */
    public array $allowedMacs;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $metadata;
    /**
     * @readonly
     */
    public ?int $onlineSessions;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $lastAuthAt;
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
    public ?\DateTimeImmutable $deletedAt;
    /**
     * @readonly
     */
    public ?int $version;
    /**
     * @readonly
     */
    public ?string $etag;
    /**
     * off, learn, enforce or notify (null when the server did not send it).
     * @readonly
     */
    public ?string $lineLockMode;
    /**
     * The line of the latest accepted login that carried one.
     * @readonly
     */
    public ?LineSeen $lineLastSeen;
    /**
     * Routed subnets (only on a single subscriber, not in lists).
     * @var list<FramedRoute>
     * @readonly
     */
    public array $framedRoutes;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_DISABLED = 'disabled';

    /**
     * @param list<string>         $allowedMacs
     * @param array<string, mixed> $metadata
     * @param array<string, mixed> $raw         the full decoded object
     * @param list<FramedRoute>    $framedRoutes
     */
    public function __construct(string $id, string $username, string $status, string $profileId, ?string $externalId, ?string $authType, ?\DateTimeImmutable $validFrom, ?\DateTimeImmutable $validUntil, ?BandwidthSpec $bandwidthOverride, ?int $simultaneousUse, ?string $staticIpv4, array $allowedMacs, array $metadata, ?int $onlineSessions, ?\DateTimeImmutable $lastAuthAt, ?\DateTimeImmutable $createdAt, ?\DateTimeImmutable $updatedAt, ?\DateTimeImmutable $deletedAt, ?int $version, ?string $etag, array $raw, ?string $lineLockMode = null, ?LineSeen $lineLastSeen = null, array $framedRoutes = [])
    {
        $this->lineLockMode = $lineLockMode;
        $this->lineLastSeen = $lineLastSeen;
        $this->framedRoutes = $framedRoutes;
        $this->id = $id;
        $this->username = $username;
        $this->status = $status;
        $this->profileId = $profileId;
        $this->externalId = $externalId;
        $this->authType = $authType;
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
        $this->bandwidthOverride = $bandwidthOverride;
        $this->simultaneousUse = $simultaneousUse;
        $this->staticIpv4 = $staticIpv4;
        $this->allowedMacs = $allowedMacs;
        $this->metadata = $metadata;
        $this->onlineSessions = $onlineSessions;
        $this->lastAuthAt = $lastAuthAt;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
        $this->deletedAt = $deletedAt;
        $this->version = $version;
        $this->etag = $etag;
        $this->raw = $raw;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a, ?string $etag = null): self
    {
        $bw = Arr::obj($a, 'bandwidth_override');
        $version = Arr::intOrNull($a, 'version');
        $seen = Arr::obj($a, 'line_last_seen');

        return new self(
            Arr::str($a, 'id'),
            Arr::str($a, 'username'),
            Arr::str($a, 'status'),
            Arr::str($a, 'profile_id'),
            Arr::strOrNull($a, 'external_id'),
            Arr::strOrNull($a, 'auth_type'),
            Arr::time($a, 'valid_from'),
            Arr::time($a, 'valid_until'),
            $bw === [] ? null : BandwidthSpec::fromArray($bw),
            Arr::intOrNull($a, 'simultaneous_use'),
            Arr::strOrNull($a, 'static_ipv4'),
            Arr::strList($a, 'allowed_macs'),
            Arr::obj($a, 'metadata'),
            Arr::intOrNull($a, 'online_sessions'),
            Arr::time($a, 'last_auth_at'),
            Arr::time($a, 'created_at'),
            Arr::time($a, 'updated_at'),
            Arr::time($a, 'deleted_at'),
            $version,
            $etag ?? ($version !== null ? sprintf('"v%d"', $version) : null),
            $a,
            Arr::strOrNull($a, 'line_lock_mode'),
            $seen === [] ? null : LineSeen::fromArray($seen),
            array_map(static fn (array $r): FramedRoute => FramedRoute::fromArray($r), Arr::objList($a, 'framed_routes'))
        );
    }
}
