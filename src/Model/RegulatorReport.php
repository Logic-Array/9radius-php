<?php

declare(strict_types=1);

namespace NineRadius\Model;

use NineRadius\Support\Arr;

/** A regulator session report. Fields not mapped here (filter, requested_by, …) are in $raw. */
final class RegulatorReport
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';

    /** @readonly */
    public string $id;
    /**
     * requested or monthly.
     * @readonly
     */
    public string $kind;
    /** @readonly */
    public string $status;
    /** @readonly */
    public string $preset;
    /** @readonly */
    public string $format;
    /** @readonly */
    public string $timezone;
    /** @readonly */
    public ?\DateTimeImmutable $from;
    /** @readonly */
    public ?\DateTimeImmutable $to;
    /** @readonly */
    public int $rows;
    /** @readonly */
    public string $fileName;
    /** @readonly */
    public int $fileSize;
    /** @readonly */
    public string $fileSha256;
    /** @readonly */
    public ?string $error;
    /**
     * The file can be downloaded from the server that answered.
     * @readonly
     */
    public bool $available;
    /** @readonly */
    public ?\DateTimeImmutable $expiresAt;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $raw;

    /** @param array<string, mixed> $a */
    private function __construct(array $a)
    {
        $this->id = Arr::str($a, 'id');
        $this->kind = Arr::str($a, 'kind');
        $this->status = Arr::str($a, 'status');
        $this->preset = Arr::str($a, 'preset');
        $this->format = Arr::str($a, 'format');
        $this->timezone = Arr::str($a, 'timezone');
        $this->from = Arr::time($a, 'from');
        $this->to = Arr::time($a, 'to');
        $this->rows = Arr::int($a, 'rows');
        $this->fileName = Arr::str($a, 'file_name');
        $this->fileSize = Arr::int($a, 'file_size');
        $this->fileSha256 = Arr::str($a, 'file_sha256');
        $this->error = Arr::strOrNull($a, 'error');
        $this->available = Arr::bool($a, 'available');
        $this->expiresAt = Arr::time($a, 'expires_at');
        $this->raw = $a;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self($a);
    }

    public function isDone(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED || $this->status === self::STATUS_FAILED;
    }
}
