<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A log export target (syslog or http receiver). Fields not mapped here (status, facility, …) are in $raw. */
final class LogExportTarget
{
    /** @readonly */
    public string $id;
    /** @readonly */
    public string $name;
    /** @readonly */
    public bool $enabled;
    /**
     * udp, tcp, tls or http.
     * @readonly
     */
    public string $transport;
    /** @readonly */
    public ?string $host;
    /** @readonly */
    public ?int $port;
    /** @readonly */
    public ?string $url;
    /**
     * rfc5424, cef or json.
     * @readonly
     */
    public string $format;
    /**
     * @var list<string>
     * @readonly
     */
    public array $events;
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
        $this->enabled = Arr::bool($a, 'enabled', true);
        $this->transport = Arr::str($a, 'transport');
        $this->host = Arr::strOrNull($a, 'host');
        $this->port = Arr::intOrNull($a, 'port');
        $this->url = Arr::strOrNull($a, 'url');
        $this->format = Arr::str($a, 'format');
        $this->events = Arr::strList($a, 'events');
        $this->etag = $etag;
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a, ?string $etag = null): self
    {
        return new self($a, $etag);
    }
}
