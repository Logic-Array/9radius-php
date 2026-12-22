<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\Page;
use NineRadius\Model\Profile;
use NineRadius\Paginator;
use NineRadius\Support\Arr;

/**
 * Profile (package) endpoints. Every $id accepts "prf_…" or RadiusClient::extId($erpId).
 * Bodies are arrays in the API's snake_case JSON shape.
 */
final class ProfilesApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /**
     * One page. Filters: updated_since, limit, cursor.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<Profile>
     */
    public function list(array $query = [], ?RequestOptions $options = null): Page
    {
        return $this->c->page('profiles', $query, static fn (array $a): Profile => Profile::fromArray($a), $options);
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, Profile>
     */
    public function all(array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->list(['cursor' => $cursor] + $query));
    }

    public function get(string $id, ?RequestOptions $options = null): Profile
    {
        return $this->one($this->c->send('GET', Crud::path('profiles', $id), [], null, $options));
    }

    /** @param array<string, mixed> $data code, name, bandwidth (required), external_id, quota, … */
    public function create(array $data, ?RequestOptions $options = null): Profile
    {
        return $this->one($this->c->send('POST', 'profiles', [], $data, $options));
    }

    /**
     * JSON Merge Patch; the server re-applies bandwidth changes to live sessions.
     *
     * @param array<string, mixed> $patch
     */
    public function update(string $id, array $patch, ?RequestOptions $options = null): Profile
    {
        return $this->one($this->c->patch(Crud::path('profiles', $id), $patch, $options));
    }

    /** Fails with 409 while subscribers use the profile. */
    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('profiles', $id), [], null, $options);
    }

    /**
     * Replaces the fair-usage tiers (up to 16).
     *
     * @param list<array<string, mixed>> $tiers each: threshold_bytes, bandwidth
     */
    public function replaceFupTiers(string $id, array $tiers, ?RequestOptions $options = null): Profile
    {
        return $this->replace($id, 'fup-tiers', $tiers, $options);
    }

    /**
     * Replaces the time-of-day schedules (up to 32).
     *
     * @param list<array<string, mixed>> $schedules each: days, start_time, end_time, bandwidth, timezone, …
     */
    public function replaceSchedules(string $id, array $schedules, ?RequestOptions $options = null): Profile
    {
        return $this->replace($id, 'schedules', $schedules, $options);
    }

    /**
     * Replaces the per-service-class rates (up to 32).
     *
     * @param list<array<string, mixed>> $rates each: service_class_id, bandwidth
     */
    public function replaceServiceRates(string $id, array $rates, ?RequestOptions $options = null): Profile
    {
        return $this->replace($id, 'service-rates', $rates, $options);
    }

    /** Pushes the profile to every live session (CoA); returns how many were queued. */
    public function reapply(string $id, ?RequestOptions $options = null): int
    {
        return Arr::int($this->c->send('POST', Crud::path('profiles', $id, 'actions/reapply'), [], null, $options)->json(), 'sessions');
    }

    /** @param list<array<string, mixed>> $items */
    private function replace(string $id, string $what, array $items, ?RequestOptions $options): Profile
    {
        // An empty PHP array would encode as [] inside {"items": …}, which is what we want.
        return $this->one($this->c->send('PUT', Crud::path('profiles', $id, $what), [], ['items' => array_values($items)], $options));
    }

    private function one(ApiResponse $r): Profile
    {
        return Profile::fromArray($r->json(), $r->etag());
    }
}
