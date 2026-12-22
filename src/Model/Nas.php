<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A NAS (router). Fields not mapped here are in $raw. */
final class Nas
{
    /**
     * @readonly
     */
    public string $id;

    /**
     * @readonly
     */
    public string $name;

    /**
     * @readonly
     */
    public string $vendor;

    /**
     * Source IP or CIDR the NAS sends from.
     * @readonly
     */
    public string $source;

    /**
     * up, down or unknown.
     * @readonly
     */
    public ?string $status;

    /**
     * @readonly
     */
    public ?string $externalId;

    /**
     * @readonly
     */
    public ?string $nasIdentifier;

    /**
     * @readonly
     */
    public ?string $nasGroupId;

    /**
     * @readonly
     */
    public ?int $coaPort;

    /**
     * @readonly
     */
    public ?int $activeSessions;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $lastSeenAt;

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
        $this->name = Arr::str($a, 'name');
        $this->vendor = Arr::str($a, 'vendor');
        $this->source = Arr::str($a, 'source');
        $this->status = Arr::strOrNull($a, 'status');
        $this->externalId = Arr::strOrNull($a, 'external_id');
        $this->nasIdentifier = Arr::strOrNull($a, 'nas_identifier');
        $this->nasGroupId = Arr::strOrNull($a, 'nas_group_id');
        $this->coaPort = Arr::intOrNull($a, 'coa_port');
        $this->activeSessions = Arr::intOrNull($a, 'active_sessions');
        $this->lastSeenAt = Arr::time($a, 'last_seen_at');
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
}
