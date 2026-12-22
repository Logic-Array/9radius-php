<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** Vendor-neutral rate (kbps). */
final class BandwidthSpec
{
    /**
     * @readonly
     */
    public int $downKbps;
    /**
     * @readonly
     */
    public int $upKbps;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $burst;
    /**
     * @readonly
     */
    public ?int $priority;
    /** @param array<string, mixed> $burst */
    public function __construct(int $downKbps, int $upKbps, array $burst = [], ?int $priority = null)
    {
        $this->downKbps = $downKbps;
        $this->upKbps = $upKbps;
        $this->burst = $burst;
        $this->priority = $priority;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(Arr::int($a, 'down_kbps'), Arr::int($a, 'up_kbps'), Arr::obj($a, 'burst'), Arr::intOrNull($a, 'priority'));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = ['down_kbps' => $this->downKbps, 'up_kbps' => $this->upKbps];
        if ($this->burst !== []) {
            $out['burst'] = $this->burst;
        }
        if ($this->priority !== null) {
            $out['priority'] = $this->priority;
        }

        return $out;
    }
}
