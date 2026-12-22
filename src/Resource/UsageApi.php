<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\TopUser;
use NineRadius\Model\UsagePoint;
use NineRadius\Model\UsageSummary;
use NineRadius\Support\Time;

/**
 * Traffic usage reports. Dates are calendar dates (Y-m-d); $tz (IANA, e.g.
 * Asia/Dhaka) sets whose days and months they are (default: the tenant's).
 */
final class UsageApi
{
    public const GROUP_BY_PROFILE = 'profile';
    public const GROUP_BY_NAS = 'nas';

    /** @readonly */
    private Crud $c;
    /** @readonly */
    private SubscribersApi $subscribers;

    /** @internal */
    public function __construct(Transport $t, SubscribersApi $subscribers)
    {
        $this->c = new Crud($t);
        $this->subscribers = $subscribers;
    }

    /**
     * One subscriber's usage points.
     *
     * @param 'day'|'month' $granularity
     *
     * @return list<UsagePoint>
     */
    public function subscriber(string $id, \DateTimeInterface $from, \DateTimeInterface $to, string $granularity = 'day', ?RequestOptions $options = null, ?string $tz = null): array
    {
        return $this->subscribers->usage($id, $from, $to, $granularity, $options, $tz);
    }

    /** @param 'profile'|'nas' $groupBy */
    public function summary(string $groupBy, \DateTimeInterface $from, \DateTimeInterface $to, ?RequestOptions $options = null, ?string $tz = null): UsageSummary
    {
        $j = $this->c->send('GET', 'usage/summary', ['group_by' => $groupBy, 'from' => Time::date($from), 'to' => Time::date($to), 'tz' => $tz], null, $options)->json();

        return UsageSummary::fromArray($j);
    }

    /**
     * The subscribers with the most traffic.
     *
     * @param ?int $limit 1-200 (server default 50)
     *
     * @return list<TopUser>
     */
    public function top(\DateTimeInterface $from, \DateTimeInterface $to, ?int $limit = null, ?RequestOptions $options = null, ?string $tz = null): array
    {
        return $this->c->items('usage/top', ['from' => Time::date($from), 'to' => Time::date($to), 'tz' => $tz, 'limit' => $limit], static fn (array $a): TopUser => TopUser::fromArray($a), $options);
    }
}
