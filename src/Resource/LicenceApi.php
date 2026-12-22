<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\LicenceStatus;

/** The server licence. */
final class LicenceApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    public function status(?RequestOptions $options = null): LicenceStatus
    {
        return LicenceStatus::fromArray($this->c->send('GET', 'system/licence', [], null, $options)->json());
    }

    /** @param array<string, mixed> $file the signed licence file: format, key_id, payload, signature */
    public function install(array $file, ?RequestOptions $options = null): LicenceStatus
    {
        return LicenceStatus::fromArray($this->c->send('PUT', 'system/licence', [], $file, $options)->json());
    }

    /** Checks in with the licence portal now. */
    public function checkIn(?RequestOptions $options = null): LicenceStatus
    {
        return LicenceStatus::fromArray($this->c->send('POST', 'system/licence/check-in', [], null, $options)->json());
    }
}
