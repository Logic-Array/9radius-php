<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/**
 * One routed subnet behind a subscriber's session address, sent as
 * Framed-Route (IPv4) or Framed-IPv6-Route.
 */
final class FramedRoute
{
    /**
     * Canonical prefix, e.g. 203.0.113.8/29 or 2001:db8:100::/56.
     * @readonly
     */
    public string $prefix;
    /**
     * Next hop; null = the session address itself.
     * @readonly
     */
    public ?string $gateway;
    /**
     * 1-255; null = 1.
     * @readonly
     */
    public ?int $metric;

    public function __construct(string $prefix, ?string $gateway = null, ?int $metric = null)
    {
        $this->prefix = $prefix;
        $this->gateway = $gateway;
        $this->metric = $metric;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(Arr::str($a, 'prefix'), Arr::strOrNull($a, 'gateway'), Arr::intOrNull($a, 'metric'));
    }

    /** @return array{prefix: string, gateway: ?string, metric: ?int} */
    public function toArray(): array
    {
        return ['prefix' => $this->prefix, 'gateway' => $this->gateway, 'metric' => $this->metric];
    }
}
