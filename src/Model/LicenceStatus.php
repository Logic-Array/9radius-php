<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** The server licence state. Fields not mapped here are in $raw. */
final class LicenceStatus
{
    /**
     * @readonly
     */
    public string $state;

    /**
     * @readonly
     */
    public string $edition;

    /**
     * @readonly
     */
    public string $serverId;

    /**
     * @readonly
     */
    public ?int $daysLeft;

    /**
     * @readonly
     */
    public ?\DateTimeImmutable $graceEndsAt;

    /**
     * @var list<string>
     * @readonly
     */
    public array $features;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $limits;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $usage;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $overLimit;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $checkIn;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $banner;

    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $licence;

    /**
     * @readonly
     */
    public ?string $reason;

    /**
     * The full decoded object.
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->state = Arr::str($a, 'state');
        $this->edition = Arr::str($a, 'edition');
        $this->serverId = Arr::str($a, 'server_id');
        $this->daysLeft = Arr::intOrNull($a, 'days_left');
        $this->graceEndsAt = Arr::time($a, 'grace_ends_at');
        $this->features = Arr::strList($a, 'features');
        $this->limits = Arr::obj($a, 'limits');
        $this->usage = Arr::obj($a, 'usage');
        $this->overLimit = Arr::obj($a, 'over_limit');
        $this->checkIn = Arr::obj($a, 'check_in');
        $this->banner = Arr::obj($a, 'banner');
        $this->licence = Arr::obj($a, 'licence');
        $this->reason = Arr::strOrNull($a, 'reason');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->features, true);
    }
}
