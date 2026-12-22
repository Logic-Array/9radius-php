<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A batch of hotspot vouchers. Fields not mapped here are in $raw. */
final class VoucherBatch
{
    /** @readonly */
    public string $id;
    /** @readonly */
    public string $name;
    /** @readonly */
    public int $quantity;
    /** @readonly */
    public string $prefix;
    /** @readonly */
    public ?string $profileId;
    /** @readonly */
    public ?int $priceMinor;
    /** @readonly */
    public ?string $currency;
    /** @readonly */
    public ?string $seller;
    /**
     * Vouchers per state (unused, active, expired, used_up, disabled) and total.
     * @var array<string, int>
     * @readonly
     */
    public array $counts;
    /** @readonly */
    public ?int $version;
    /** @readonly */
    public ?string $etag;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a, ?string $etag)
    {
        $this->id = Arr::str($a, 'id');
        $this->name = Arr::str($a, 'name');
        $this->quantity = Arr::int($a, 'quantity');
        $this->prefix = Arr::str($a, 'prefix');
        $this->profileId = Arr::strOrNull($a, 'profile_id');
        $this->priceMinor = Arr::intOrNull($a, 'price_minor');
        $this->currency = Arr::strOrNull($a, 'currency');
        $this->seller = Arr::strOrNull($a, 'seller');
        $counts = [];
        foreach (Arr::obj($a, 'counts') as $k => $v) {
            if (is_int($v)) {
                $counts[(string) $k] = $v;
            }
        }
        $this->counts = $counts;
        $this->version = Arr::intOrNull($a, 'version');
        $this->etag = $etag ?? ($this->version !== null ? sprintf('"v%d"', $this->version) : null);
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a, ?string $etag = null): self
    {
        return new self($a, $etag);
    }
}
