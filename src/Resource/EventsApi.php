<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Support\Arr;
use NineRadius\Webhook\CloudEvent;

/** Event polling: the alternative to webhooks when there is no public URL. */
final class EventsApi
{
    /**
     * @readonly
     */
    private Transport $t;
    /** @internal */
    public function __construct(Transport $t)
    {
        $this->t = $t;
    }

    /**
     * Events after $after (an evt_ id; null = oldest kept, 7 days). Persist
     * the id of the last event you processed and pass it next time.
     *
     * @param list<string> $types
     *
     * @return list<CloudEvent>
     */
    public function poll(?string $after = null, array $types = [], ?int $limit = null, ?RequestOptions $options = null): array
    {
        $j = $this->t->send('GET', 'events', [
            'after' => $after, 'types' => $types === [] ? null : implode(',', $types), 'limit' => $limit,
        ], null, $options)->json();

        return array_map(static fn (array $a) => CloudEvent::fromArray($a), Arr::objList($j, 'data'));
    }
}
