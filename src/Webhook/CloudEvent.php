<?php

declare(strict_types=1);

namespace NineRadius\Webhook;

use NineRadius\Support\Arr;

/** A CloudEvents 1.0 envelope as sent by Radius Server (webhooks and GET /events). */
final class CloudEvent
{
    /**
     * @readonly
     */
    public string $id;
    /**
     * @readonly
     */
    public string $type;
    /**
     * @readonly
     */
    public string $source;
    /**
     * @readonly
     */
    public ?string $subject;
    /**
     * @readonly
     */
    public ?\DateTimeImmutable $time;
    /**
     * @readonly
     */
    public string $tenantId;
    /**
     * @readonly
     */
    public ?string $dataSchema;
    /**
     * @var array<string, mixed>
     * @readonly
     */
    public array $data;
    /**
     * @readonly
     */
    public string $specVersion;
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(string $id, string $type, string $source, ?string $subject, ?\DateTimeImmutable $time, string $tenantId, ?string $dataSchema, array $data, string $specVersion = '1.0')
    {
        $this->id = $id;
        $this->type = $type;
        $this->source = $source;
        $this->subject = $subject;
        $this->time = $time;
        $this->tenantId = $tenantId;
        $this->dataSchema = $dataSchema;
        $this->data = $data;
        $this->specVersion = $specVersion;
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            Arr::str($a, 'id'),
            Arr::str($a, 'type'),
            Arr::str($a, 'source'),
            Arr::strOrNull($a, 'subject'),
            Arr::time($a, 'time'),
            Arr::str($a, 'tenantid'),
            Arr::strOrNull($a, 'dataschema'),
            Arr::obj($a, 'data'),
            Arr::str($a, 'specversion'),
        );
    }

    /**
     * Decodes and validates an envelope.
     *
     * @throws WebhookException
     */
    public static function parse(string $json): self
    {
        $a = json_decode($json, true);
        if (!is_array($a)) {
            throw new WebhookException('webhook: invalid event JSON', WebhookException::BAD_EVENT);
        }
        /** @var array<string, mixed> $a */
        $e = self::fromArray($a);
        if ($e->specVersion !== '1.0') {
            throw new WebhookException(sprintf('webhook: unsupported specversion "%s"', $e->specVersion), WebhookException::BAD_EVENT);
        }
        if ($e->id === '' || $e->type === '' || $e->source === '') {
            throw new WebhookException('webhook: event needs id, type and source', WebhookException::BAD_EVENT);
        }

        return $e;
    }

    /**
     * The data.subscriber block most events carry.
     *
     * @return array{id: ?string, username: ?string, external_id: ?string}|null
     */
    public function subscriber(): ?array
    {
        $s = Arr::obj($this->data, 'subscriber');
        if ($s === []) {
            return null;
        }

        return ['id' => Arr::strOrNull($s, 'id'), 'username' => Arr::strOrNull($s, 'username'), 'external_id' => Arr::strOrNull($s, 'external_id')];
    }
}
