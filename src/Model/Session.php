<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A live (or closed) session. */
final class Session
{
    /**
     * @readonly
     */
    public string $id;
    /**
     * @readonly
     */
    public ?string $subscriberId;
    /**
     * @readonly
     */
    public ?string $username;
    /**
     * @readonly
     */
    public string $nasId;
    /**
     * @readonly
     */
    public string $acctSessionId;
    /**
     * @readonly
     */
    public ?string $framedIpv4;
    /**
     * @readonly
     */
    public ?string $callingStationId;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $startedAt;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $stoppedAt;
    /**
     * @readonly
     */
    public int $bytesIn;
    /**
     * @readonly
     */
    public int $bytesOut;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;
    /** @param array<string, mixed> $raw */
    public function __construct(string $id, ?string $subscriberId, ?string $username, string $nasId, string $acctSessionId, ?string $framedIpv4, ?string $callingStationId, ?\DateTimeImmutable $startedAt, ?\DateTimeImmutable $stoppedAt, int $bytesIn, int $bytesOut, array $raw)
    {
        $this->id = $id;
        $this->subscriberId = $subscriberId;
        $this->username = $username;
        $this->nasId = $nasId;
        $this->acctSessionId = $acctSessionId;
        $this->framedIpv4 = $framedIpv4;
        $this->callingStationId = $callingStationId;
        $this->startedAt = $startedAt;
        $this->stoppedAt = $stoppedAt;
        $this->bytesIn = $bytesIn;
        $this->bytesOut = $bytesOut;
        $this->raw = $raw;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $sub = Arr::obj($a, 'subscriber');

        return new self(
            Arr::str($a, 'id'),
            Arr::strOrNull($sub, 'id'),
            Arr::strOrNull($sub, 'username'),
            Arr::str($a, 'nas_id'),
            Arr::str($a, 'acct_session_id'),
            Arr::strOrNull($a, 'framed_ipv4'),
            Arr::strOrNull($a, 'calling_station_id'),
            Arr::time($a, 'started_at'),
            Arr::time($a, 'stopped_at'),
            Arr::int($a, 'bytes_in'),
            Arr::int($a, 'bytes_out'),
            $a,
        );
    }
}
