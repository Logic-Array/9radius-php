<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A service class (a traffic class such as BDIX with its own rate in profiles). Fields not mapped here are in $raw. */
final class ServiceClass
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
     * Vendor match, e.g. ["mikrotik" => ["address_list" => "bdix"]].
     * @var array<string, mixed>
     * @readonly
     */
    public array $match;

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
        $this->match = Arr::obj($a, 'match');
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
