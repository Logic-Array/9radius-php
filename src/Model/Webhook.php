<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A webhook endpoint. Fields not mapped here are in $raw. */
final class Webhook
{
    /**
     * @readonly
     */
    public string $id;

    /**
     * @readonly
     */
    public string $url;

    /**
     * @var list<string>
     * @readonly
     */
    public array $eventTypes;

    /**
     * @readonly
     */
    public bool $enabled;

    /**
     * @readonly
     */
    public ?string $disabledReason;

    /**
     * The signing secret (whsec_…): only set in the answer to create.
     * @readonly
     */
    public ?string $secret;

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
     * The full decoded object.
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->id = Arr::str($a, 'id');
        $this->url = Arr::str($a, 'url');
        $this->eventTypes = Arr::strList($a, 'event_types');
        $this->enabled = Arr::bool($a, 'enabled');
        $this->disabledReason = Arr::strOrNull($a, 'disabled_reason');
        $this->secret = Arr::strOrNull($a, 'secret');
        $this->createdAt = Arr::time($a, 'created_at');
        $this->updatedAt = Arr::time($a, 'updated_at');
        $this->version = Arr::intOrNull($a, 'version');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }
}
