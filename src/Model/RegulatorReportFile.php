<?php

declare(strict_types=1);

namespace NineRadius\Model;

/** A downloaded regulator report. */
final class RegulatorReportFile
{
    /**
     * The file (encrypted when a passphrase was given).
     * @readonly
     */
    public string $content;
    /** @readonly */
    public ?string $fileName;
    /**
     * SHA-256 (hex) of the file before encryption.
     * @readonly
     */
    public ?string $sha256;
    /**
     * The audit log entry of this download.
     * @readonly
     */
    public ?string $auditId;

    public function __construct(string $content, ?string $fileName, ?string $sha256, ?string $auditId)
    {
        $this->content = $content;
        $this->fileName = $fileName;
        $this->sha256 = $sha256;
        $this->auditId = $auditId;
    }
}
