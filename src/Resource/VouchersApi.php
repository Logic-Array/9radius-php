<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\Page;
use NineRadius\Model\Voucher;
use NineRadius\Model\VoucherBatch;
use NineRadius\Paginator;
use NineRadius\Support\Arr;

/** Hotspot voucher batches and single vouchers. */
final class VouchersApi
{
    public const BATCH_DISABLE = 'disable';
    public const BATCH_ENABLE = 'enable';
    public const BATCH_EXTEND = 'extend';
    public const BATCH_DELETE_UNUSED = 'delete_unused';

    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /**
     * One page of batches. Query: limit, cursor, count.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<VoucherBatch>
     */
    public function batches(array $query = [], ?RequestOptions $options = null): Page
    {
        return $this->c->page('voucher-batches', $query, static fn (array $a): VoucherBatch => VoucherBatch::fromArray($a), $options);
    }

    /** @return \Generator<int, VoucherBatch> */
    public function allBatches(): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->batches(['cursor' => $cursor]));
    }

    public function getBatch(string $id, ?RequestOptions $options = null): VoucherBatch
    {
        $r = $this->c->send('GET', Crud::path('voucher-batches', $id), [], null, $options);

        return VoucherBatch::fromArray($r->json(), $r->etag());
    }

    /**
     * Generates a batch. Give an idempotency key (RequestOptions::idempotencyKey)
     * derived from the order, so a retry after a crash does not make a second batch.
     *
     * @param array<string, mixed> $data name, quantity (required), profile_id, prefix, code_length, charset, login_mode, duration_s, time_s, data_bytes, price_minor, currency, seller, …
     */
    public function createBatch(array $data, ?RequestOptions $options = null): VoucherBatch
    {
        return VoucherBatch::fromArray($this->c->send('POST', 'voucher-batches', [], $data, $options)->json());
    }

    /** @param array<string, mixed> $patch JSON Merge Patch: name, notes, seller, price_minor, currency */
    public function updateBatch(string $id, array $patch, ?RequestOptions $options = null): VoucherBatch
    {
        $r = $this->c->patch(Crud::path('voucher-batches', $id), $patch, $options);

        return VoucherBatch::fromArray($r->json(), $r->etag());
    }

    public function deleteBatch(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('voucher-batches', $id), [], null, $options);
    }

    /**
     * Runs disable, enable, extend (extend_by_s or unused_expires_at) or delete_unused.
     *
     * @param array<string, mixed> $params
     *
     * @return array{affected: int, batch: VoucherBatch}
     */
    public function batchAction(string $id, string $action, array $params = [], ?RequestOptions $options = null): array
    {
        $j = $this->c->send('POST', Crud::path('voucher-batches', $id, 'actions'), [], ['action' => $action] + $params, $options)->json();

        return ['affected' => Arr::int($j, 'affected'), 'batch' => VoucherBatch::fromArray(Arr::obj($j, 'batch'))];
    }

    /**
     * The batch's codes as CSV.
     *
     * @param list<string> $states e.g. ['unused'] (default: all)
     */
    public function exportBatchCsv(string $id, array $states = [], ?RequestOptions $options = null): string
    {
        $options = ($options ?? new RequestOptions())->withHeaders(['Accept' => 'text/csv, application/problem+json']);

        return $this->c->send('GET', Crud::path('voucher-batches', $id, 'export.csv'), ['state' => $states === [] ? null : implode(',', $states)], null, $options)->body;
    }

    /**
     * One page of vouchers. Filters: batch_id, state, q (code prefix), limit, cursor, count.
     *
     * @param array<string, scalar|null> $query
     *
     * @return Page<Voucher>
     */
    public function list(array $query = [], ?RequestOptions $options = null): Page
    {
        return $this->c->page('vouchers', $query, static fn (array $a): Voucher => Voucher::fromArray($a), $options);
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return \Generator<int, Voucher>
     */
    public function all(array $query = []): \Generator
    {
        return Paginator::iterate(fn (?string $cursor): Page => $this->list(['cursor' => $cursor] + $query));
    }

    /** One voucher with its usage (in $raw). */
    public function get(string $id, ?RequestOptions $options = null): Voucher
    {
        return Voucher::fromArray($this->c->send('GET', Crud::path('vouchers', $id), [], null, $options)->json());
    }

    public function disable(string $id, ?RequestOptions $options = null): Voucher
    {
        return Voucher::fromArray($this->c->send('POST', Crud::path('vouchers', $id, 'disable'), [], null, $options)->json());
    }

    public function enable(string $id, ?RequestOptions $options = null): Voucher
    {
        return Voucher::fromArray($this->c->send('POST', Crud::path('vouchers', $id, 'enable'), [], null, $options)->json());
    }
}
