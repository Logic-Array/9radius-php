<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A tenant. Fields not mapped here are in $raw. */
final class Tenant
{
    /**
     * @readonly
     */
    public string $id;

    /**
     * @readonly
     */
    public string $slug;

    /**
     * @readonly
     */
    public string $name;

    /**
     * active or suspended.
     * @readonly
     */
    public ?string $status;

    /**
     * @readonly
     */
    public ?string $timezone;

    /**
     * @var list<string>
     * @readonly
     */
    public array $realms;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $limits;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $settings;

    /**
     * @readonly
     */
    public ?string $externalId;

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
        $this->slug = Arr::str($a, 'slug');
        $this->name = Arr::str($a, 'name');
        $this->status = Arr::strOrNull($a, 'status');
        $this->timezone = Arr::strOrNull($a, 'timezone');
        $this->realms = Arr::strList($a, 'realms');
        $this->limits = Arr::obj($a, 'limits');
        $this->settings = Arr::obj($a, 'settings');
        $this->externalId = Arr::strOrNull($a, 'external_id');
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
