<?php

declare(strict_types=1);

namespace NineRadius\Outbox;

use NineRadius\Http\RequestOptions;
use NineRadius\RadiusClient;

/** Sends entries through a RadiusClient with the entry's own Idempotency-Key. */
final class ClientExecutor implements Executor
{
    /**
     * @readonly
     */
    private RadiusClient $client;
    public function __construct(RadiusClient $client)
    {
        $this->client = $client;
    }

    public function execute(OutboxEntry $entry): void
    {
        $this->client->request(
            $entry->method,
            $entry->path,
            [],
            $entry->body,
            new RequestOptions($entry->idempotencyKey, $entry->ifMatch !== '' ? $entry->ifMatch : null),
            $entry->contentType !== '' ? $entry->contentType : null,
        );
    }
}
