<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** An IP pool. Fields not mapped here are in $raw. */
final class IpPool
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
     * 4 or 6.
     * @readonly
     */
    public int $family;

    /**
     * @readonly
     */
    public string $cidr;

    /**
     * @var list<string>
     * @readonly
     */
    public array $exclude;

    /**
     * framed or delegated.
     * @readonly
     */
    public ?string $kind;

    /**
     * @readonly
     */
    public ?string $nasGroupId;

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
        $this->family = Arr::int($a, 'family');
        $this->cidr = Arr::str($a, 'cidr');
        $this->exclude = Arr::strList($a, 'exclude');
        $this->kind = Arr::strOrNull($a, 'kind');
        $this->nasGroupId = Arr::strOrNull($a, 'nas_group_id');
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
