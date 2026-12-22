<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\Page;
use NineRadius\Model\Webhook;
use NineRadius\Model\WebhookDelivery;
use NineRadius\Paginator;
use NineRadius\Support\Arr;

/** Webhook endpoint management and delivery history. */
final class WebhooksApi
{
    public const ACTION_TEST = 'test';
    public const ACTION_ROTATE_SECRET = 'rotate-secret';
    public const ACTION_ENABLE = 'enable';
    public const ACTION_REPLAY_DEAD = 'replay-dead';

    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /** @return list<Webhook> */
    public function list(?RequestOptions $options = null): array
    {
        return $this->c->items('webhooks', [], static fn (array $a): Webhook => Webhook::fromArray($a), $options);
    }

    public function get(string $id, ?RequestOptions $options = null): Webhook
    {
        return Webhook::fromArray($this->c->send('GET', Crud::path('webhooks', $id), [], null, $options)->json());
    }

    /**
     * Registers an https endpoint. The answer's $secret (whsec_…) is shown
     * only here: store it for WebhookVerifier.
     *
     * @param array<string, mixed> $data url, event_types (e.g. ["session.*"]), enabled
     */
    public function create(array $data, ?RequestOptions $options = null): Webhook
    {
        return Webhook::fromArray($this->c->send('POST', 'webhooks', [], $data, $options)->json());
    }

    /** @param array<string, mixed> $patch JSON Merge Patch (url, event_types, enabled) */
    public function update(string $id, array $patch, ?RequestOptions $options = null): Webhook
    {
        return Webhook::fromArray($this->c->patch(Crud::path('webhooks', $id), $patch, $options)->json());
    }

    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('webhooks', $id), [], null, $options);
    }

    /**
     * Runs test, rotate-secret, enable or replay-dead.
     *
     * @return array<string, mixed> secret (rotate-secret), replayed (replay-dead)
     */
    public function action(string $id, string $action, ?RequestOptions $options = null): array
    {
        return $this->c->send('POST', Crud::path('webhooks', $id, 'actions/' . rawurlencode($action)), [], null, $options)->json();
    }

    /** Sends a webhook.test event. */
    public function test(string $id, ?RequestOptions $options = null): void
    {
        $this->action($id, self::ACTION_TEST, $options);
    }

    /** New signing secret; the old one keeps working for a grace period (verify with both). */
    public function rotateSecret(string $id, ?RequestOptions $options = null): string
    {
        return Arr::str($this->action($id, self::ACTION_ROTATE_SECRET, $options), 'secret');
    }

    /** Re-enables an endpoint the server disabled after repeated failures. */
    public function enable(string $id, ?RequestOptions $options = null): void
    {
        $this->action($id, self::ACTION_ENABLE, $options);
    }

    /** Queues every dead delivery again; returns how many. */
    public function replayDead(string $id, ?RequestOptions $options = null): int
    {
        return Arr::int($this->action($id, self::ACTION_REPLAY_DEAD, $options), 'replayed');
    }

    /**
     * One page of deliveries. Filters: status (pending, succeeded, failed, dead), limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<WebhookDelivery>
     */
    public function deliveries(string $id, array $query = [], ?RequestOptions $options = null): Page
    {
        return $this->c->page(Crud::path('webhooks', $id, 'deliveries'), $query, static fn (array $a): WebhookDelivery => WebhookDelivery::fromArray($a), $options);
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, WebhookDelivery>
     */
    public function allDeliveries(string $id, array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->deliveries($id, ['cursor' => $cursor] + $query));
    }

    public function replayDelivery(string $id, string $deliveryId, ?RequestOptions $options = null): void
    {
        $this->c->send('POST', Crud::path('webhooks', $id, 'deliveries/' . PathId::encode($deliveryId) . '/replay'), [], null, $options);
    }
}
