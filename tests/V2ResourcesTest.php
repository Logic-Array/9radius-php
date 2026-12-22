<?php

declare(strict_types=1);

namespace NineRadius\Tests;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use NineRadius\Exception\ApiException;
use NineRadius\Http\RequestOptions;
use NineRadius\Model\FramedRoute;
use NineRadius\RadiusClient;
use NineRadius\Resource\SubscribersApi;
use NineRadius\Resource\VouchersApi;
use NineRadius\Tests\Fixtures\FakeHttpClient;
use NineRadius\Tests\Fixtures\TestClient;

/** Wrappers added with the spec sync of SDK v2: line binding, framed routes, boosts, pools, vouchers, log exports, regulator reports. */
final class V2ResourcesTest extends TestCase
{
    private const SUB = [
        'id' => 'sub_1', 'username' => 'u1', 'status' => 'active', 'profile_id' => 'prf_1', 'version' => 4,
        'line_lock_mode' => 'enforce', 'line_circuit_id' => 'eth0/1/2',
        'line_last_seen' => ['circuit_id' => 'eth0/1/2', 'remote_id' => '0x0a0b', 'nas_port_id' => null, 'nas_id' => 'nas_01', 'at' => '2026-12-20T10:00:00Z'],
        'framed_routes' => [['prefix' => '203.0.113.8/29', 'gateway' => null, 'metric' => null]],
    ];

    /**
     * Answers by "METHOD /path?query" first, then "METHOD /path". A route is
     * [status, body (array = JSON, string = raw, null = empty), headers].
     *
     * @param array<string, array{0: int, 1: mixed, 2?: array<string, string>}> $routes
     */
    private static function http(array $routes): FakeHttpClient
    {
        return new FakeHttpClient(static function (RequestInterface $r) use ($routes): Response {
            $base = $r->getMethod() . ' ' . $r->getUri()->getPath();
            $route = $routes[$base . '?' . $r->getUri()->getQuery()] ?? $routes[$base] ?? null;
            if ($route === null) {
                return FakeHttpClient::problem(404, 'not_found');
            }
            $headers = ($route[2] ?? []) + ['ETag' => '"v4"'];
            if ($route[1] === null) {
                return new Response($route[0], $headers);
            }
            if (is_string($route[1])) {
                return new Response($route[0], $headers, $route[1]);
            }

            return FakeHttpClient::json($route[0], $route[1], $headers);
        });
    }

    private static function last(FakeHttpClient $http): RequestInterface
    {
        $r = end($http->requests);
        self::assertNotFalse($r);

        return $r;
    }

    /** @return array<string, mixed> */
    private static function lastJson(FakeHttpClient $http): array
    {
        $b = end($http->bodies);
        self::assertNotFalse($b);
        $j = json_decode($b, true);
        self::assertIsArray($j);

        return $j;
    }

    public function testLineBinding(): void
    {
        $http = self::http([
            'GET /v1/subscribers/ext:C1' => [200, self::SUB],
            'PATCH /v1/subscribers/ext:C1' => [200, self::SUB],
        ]);
        $s = (new TestClient($http))->client->subscribers();

        $sub = $s->setLineBinding(RadiusClient::extId('C1'), SubscribersApi::LINE_LOCK_NOTIFY, ['circuit_id' => 'eth0/1/2', 'remote_id' => ''], true);
        self::assertSame('enforce', $sub->lineLockMode);
        self::assertSame('application/merge-patch+json', self::last($http)->getHeaderLine('Content-Type'));
        self::assertSame(['line_lock_mode' => 'notify', 'line_circuit_id' => 'eth0/1/2', 'line_remote_id' => null, 'line_lock_nas' => true], self::lastJson($http));

        $s->learnLine(RadiusClient::extId('C1'));
        self::assertSame(['line_lock_mode' => 'learn', 'line_lock_nas' => false, 'line_circuit_id' => null, 'line_remote_id' => null, 'line_nas_port_id' => null, 'line_nas_id' => null], self::lastJson($http));

        $s->clearLineBinding(RadiusClient::extId('C1'));
        self::assertSame('off', self::lastJson($http)['line_lock_mode']);
        self::assertArrayHasKey('line_nas_id', self::lastJson($http));

        $seen = $s->lastSeenLine(RadiusClient::extId('C1'));
        self::assertNotNull($seen);
        self::assertSame('0x0a0b', $seen->remoteId);
        self::assertNull($seen->nasPortId);
        self::assertNotNull($seen->at);
        self::assertSame('2026-12-20', $seen->at->format('Y-m-d'));

        $s->bindLastSeenLine(RadiusClient::extId('C1'));
        self::assertSame('"v4"', self::last($http)->getHeaderLine('If-Match'));
        self::assertSame(['line_lock_mode' => 'enforce', 'line_circuit_id' => 'eth0/1/2', 'line_remote_id' => '0x0a0b', 'line_nas_port_id' => null, 'line_nas_id' => 'nas_01'], self::lastJson($http));

        $this->expectException(\InvalidArgumentException::class);
        $s->setLineBinding('sub_1', 'enforce', ['vlan' => '10']);
    }

    public function testBindLastSeenLineWithoutLine(): void
    {
        $http = self::http(['GET /v1/subscribers/sub_1' => [200, ['id' => 'sub_1', 'line_last_seen' => null] + self::SUB]]);
        $this->expectException(\RuntimeException::class);
        (new TestClient($http))->client->subscribers()->bindLastSeenLine('sub_1');
    }

    public function testFramedRoutes(): void
    {
        $http = self::http([
            'GET /v1/subscribers/ext:C1' => [200, self::SUB],
            'PUT /v1/subscribers/ext:C1/framed-routes' => [200, self::SUB],
            'PUT /v1/subscribers/ext:C2/framed-routes' => [409, ['type' => 'about:blank', 'title' => 'Conflict', 'status' => 409, 'code' => 'conflict']],
        ]);
        $s = (new TestClient($http))->client->subscribers();
        $sub = $s->setFramedRoutes(RadiusClient::extId('C1'), [new FramedRoute('203.0.113.8/29', '100.64.0.1', 5), ['prefix' => '2001:db8:100::/56']], RequestOptions::ifMatch('"v4"'));
        self::assertCount(1, $sub->framedRoutes);
        self::assertSame('203.0.113.8/29', $sub->framedRoutes[0]->prefix);
        self::assertNull($sub->framedRoutes[0]->gateway);
        self::assertSame('PUT', self::last($http)->getMethod());
        self::assertSame('"v4"', self::last($http)->getHeaderLine('If-Match'));
        self::assertStringStartsWith('idk_', self::last($http)->getHeaderLine('Idempotency-Key'));
        self::assertSame(['items' => [['prefix' => '203.0.113.8/29', 'gateway' => '100.64.0.1', 'metric' => 5], ['prefix' => '2001:db8:100::/56']]], self::lastJson($http));

        $s->clearFramedRoutes(RadiusClient::extId('C1'));
        self::assertSame('{"items":[]}', end($http->bodies));
        self::assertCount(1, $s->framedRoutes(RadiusClient::extId('C1')));

        try {
            $s->setFramedRoutes(RadiusClient::extId('C2'), []);
            self::fail('expected 409');
        } catch (ApiException $e) {
            self::assertSame(409, $e->status);
        }
    }

    public function testBoostsAndEndWithIfMatch(): void
    {
        $http = self::http([
            'GET /v1/subscribers/ext:C1/boosts?state=active' => [200, ['data' => [['id' => 'bst_1', 'state' => 'active', 'version' => 2]], 'next_cursor' => null]],
            'GET /v1/subscribers/ext:C1/boosts?' => [200, ['data' => [['id' => 'bst_1', 'state' => 'active', 'version' => 2]], 'next_cursor' => 'c2']],
            'GET /v1/subscribers/ext:C1/boosts?cursor=c2' => [200, ['data' => [['id' => 'bst_2', 'state' => 'ended', 'ended_at' => '2026-12-20T10:00:00Z']], 'next_cursor' => null]],
            'DELETE /v1/subscribers/ext:C1/boosts/bst_1' => [204, null],
        ]);
        $s = (new TestClient($http))->client->subscribers();
        $page = $s->boosts(RadiusClient::extId('C1'), ['state' => 'active']);
        self::assertSame('active', $page->data[0]->state);
        self::assertSame(2, $page->data[0]->version);
        $ids = [];
        foreach ($s->allBoosts(RadiusClient::extId('C1')) as $b) {
            $ids[] = $b->id;
        }
        self::assertSame(['bst_1', 'bst_2'], $ids);
        $s->endBoost(RadiusClient::extId('C1'), 'bst_1', RequestOptions::ifMatch(RadiusClient::versionEtag(2)));
        self::assertSame('"v2"', self::last($http)->getHeaderLine('If-Match'));
    }

    public function testIpPoolsPagingAndAllocations(): void
    {
        $http = self::http([
            'GET /v1/ip-pools?' => [200, ['data' => [['id' => 'ipp_1', 'name' => 'a', 'family' => 4, 'cidr' => '100.64.0.0/16', 'usage' => ['size' => 65534, 'used' => 10]]], 'next_cursor' => 'n2']],
            'GET /v1/ip-pools?cursor=n2' => [200, ['data' => [['id' => 'ipp_2', 'name' => 'b', 'family' => 4, 'cidr' => '100.65.0.0/16']], 'next_cursor' => null]],
            'GET /v1/ip-pools?count=true' => [200, ['data' => [], 'next_cursor' => null, 'total' => 2, 'total_exact' => true]],
            'GET /v1/ip-pools/ipp_1/allocations?state=leased' => [200, ['data' => [['ip' => '100.64.0.9/32', 'state' => 'leased', 'session_id' => 'ses_1', 'subscriber' => ['id' => 'sub_1', 'username' => 'u1']]], 'next_cursor' => null]],
            'GET /v1/ip-pools/ipp_1/allocations?' => [200, ['data' => [['ip' => '100.64.0.9/32', 'state' => 'leased'], ['ip' => '100.64.0.10/32', 'state' => 'static']], 'next_cursor' => null]],
        ]);
        $p = (new TestClient($http))->client->ipPools();
        $pools = $p->list();
        self::assertCount(2, $pools);
        self::assertSame('ipp_2', $pools[1]->id);
        self::assertSame(['size' => 65534, 'used' => 10], $pools[0]->raw['usage']);
        $page = $p->page(['count' => true]);
        self::assertSame(2, $page->total);
        self::assertTrue($page->totalExact);
        $al = $p->allocations('ipp_1', ['state' => 'leased']);
        self::assertSame('ses_1', $al->data[0]->sessionId);
        self::assertSame('u1', $al->data[0]->username);
        self::assertCount(2, iterator_to_array($p->allAllocations('ipp_1'), false));
    }

    public function testUsageTimeZone(): void
    {
        $http = self::http([
            'GET /v1/usage/top' => [200, ['data' => []]],
            'GET /v1/usage/summary' => [200, ['data' => [], 'totals' => ['bytes_in' => 0, 'bytes_out' => 0, 'active_subscribers' => 0]]],
            'GET /v1/subscribers/sub_1/usage' => [200, ['data' => []]],
        ]);
        $c = (new TestClient($http))->client;
        $d = new \DateTimeImmutable('2026-12-01');
        $c->usage()->top($d, $d, 5, null, 'Asia/Dhaka');
        self::assertStringContainsString('tz=Asia%2FDhaka', self::last($http)->getUri()->getQuery());
        $c->usage()->summary('profile', $d, $d, null, 'Asia/Dhaka');
        self::assertStringContainsString('tz=Asia%2FDhaka', self::last($http)->getUri()->getQuery());
        $c->usage()->subscriber('sub_1', $d, $d, 'day', null, 'Asia/Dhaka');
        self::assertStringContainsString('tz=Asia%2FDhaka', self::last($http)->getUri()->getQuery());
        $c->usage()->top($d, $d);
        self::assertStringNotContainsString('tz=', self::last($http)->getUri()->getQuery());
    }

    public function testVouchers(): void
    {
        $batch = ['id' => 'vb_1', 'name' => 'Eid', 'quantity' => 100, 'prefix' => 'EID', 'price_minor' => 5000, 'currency' => 'BDT', 'version' => 1, 'counts' => ['unused' => 100, 'total' => 100]];
        $v = ['id' => 'vch_1', 'code' => 'EID12345', 'batch_id' => 'vb_1', 'serial' => 1, 'state' => 'unused', 'subscriber_id' => 'sub_1'];
        $http = self::http([
            'GET /v1/voucher-batches' => [200, ['data' => [$batch], 'next_cursor' => null]],
            'POST /v1/voucher-batches' => [201, $batch],
            'GET /v1/voucher-batches/vb_1' => [200, $batch],
            'PATCH /v1/voucher-batches/vb_1' => [200, $batch],
            'DELETE /v1/voucher-batches/vb_1' => [204, null],
            'POST /v1/voucher-batches/vb_1/actions' => [200, ['affected' => 100, 'batch' => $batch]],
            'GET /v1/voucher-batches/vb_1/export.csv' => [200, "code,password\nEID12345,\n", ['Content-Type' => 'text/csv']],
            'GET /v1/vouchers' => [200, ['data' => [$v], 'next_cursor' => null]],
            'GET /v1/vouchers/vch_1' => [200, $v],
            'POST /v1/vouchers/vch_1/disable' => [200, ['state' => 'disabled'] + $v],
            'POST /v1/vouchers/vch_1/enable' => [200, $v],
        ]);
        $vo = (new TestClient($http))->client->vouchers();
        $b = $vo->createBatch(['name' => 'Eid', 'quantity' => 100], RequestOptions::idempotencyKey('order-77'));
        self::assertSame('vb_1', $b->id);
        self::assertSame(100, $b->counts['unused']);
        self::assertSame('order-77', self::last($http)->getHeaderLine('Idempotency-Key'));
        self::assertSame('"v4"', $vo->getBatch('vb_1')->etag);
        self::assertCount(1, iterator_to_array($vo->allBatches(), false));
        $vo->updateBatch('vb_1', ['seller' => 'shop 4']);
        self::assertSame('application/merge-patch+json', self::last($http)->getHeaderLine('Content-Type'));
        $res = $vo->batchAction('vb_1', VouchersApi::BATCH_EXTEND, ['extend_by_s' => 86400]);
        self::assertSame(100, $res['affected']);
        self::assertSame(['action' => 'extend', 'extend_by_s' => 86400], self::lastJson($http));
        $csv = $vo->exportBatchCsv('vb_1', ['unused', 'active']);
        self::assertStringStartsWith('code,', $csv);
        self::assertSame('state=unused%2Cactive', self::last($http)->getUri()->getQuery());
        $vo->deleteBatch('vb_1');
        self::assertSame('EID12345', iterator_to_array($vo->all(['batch_id' => 'vb_1']), false)[0]->code);
        self::assertSame('unused', $vo->get('vch_1')->state);
        self::assertSame('disabled', $vo->disable('vch_1')->state);
        self::assertSame('POST', self::last($http)->getMethod());
        $vo->enable('vch_1');
    }

    public function testLogExports(): void
    {
        $t = ['id' => 'lex_01', 'name' => 'siem', 'transport' => 'tls', 'host' => 'siem.example', 'port' => 6514, 'format' => 'rfc5424', 'events' => ['auth.accept']];
        $http = self::http([
            'GET /v1/log-exports' => [200, ['data' => [$t]]],
            'POST /v1/log-exports' => [201, $t],
            'GET /v1/log-exports/lex_01' => [200, $t],
            'PUT /v1/log-exports/lex_01' => [200, $t],
            'DELETE /v1/log-exports/lex_01' => [204, null],
            'POST /v1/log-exports/lex_01/test' => [200, ['ok' => false, 'latency_ms' => 12, 'error' => 'connection refused']],
            'GET /v1/log-exports/lex_01/dead-letters' => [200, ['data' => [['id' => 'evt_1', 'event_type' => 'auth.accept', 'attempts' => 8]]]],
            'POST /v1/log-exports/lex_01/dead-letters/retry' => [200, ['count' => 1]],
            'DELETE /v1/log-exports/lex_01/dead-letters' => [200, ['count' => 3]],
        ]);
        $l = (new TestClient($http))->client->logExports();
        self::assertSame('lex_01', $l->create(['name' => 'siem', 'transport' => 'tls', 'format' => 'rfc5424', 'events' => ['auth.accept']])->id);
        self::assertCount(1, $l->list());
        $got = $l->get('lex_01');
        self::assertSame(6514, $got->port);
        self::assertTrue($got->enabled);
        $l->replace('lex_01', $t, RequestOptions::ifMatch((string) $got->etag));
        self::assertSame('PUT', self::last($http)->getMethod());
        self::assertSame('"v4"', self::last($http)->getHeaderLine('If-Match'));
        self::assertSame(['ok' => false, 'latency_ms' => 12, 'error' => 'connection refused'], $l->test('lex_01'));
        self::assertSame(8, $l->deadLetters('lex_01', 50)[0]['attempts']);
        self::assertSame('limit=50', self::last($http)->getUri()->getQuery());
        self::assertSame(1, $l->retryDeadLetters('lex_01'));
        self::assertSame(3, $l->purgeDeadLetters('lex_01'));
        $l->delete('lex_01');
    }

    public function testRegulatorReports(): void
    {
        $rep = ['id' => 'rrp_01', 'kind' => 'requested', 'status' => 'succeeded', 'preset' => 'btrc', 'format' => 'csv', 'timezone' => 'Asia/Dhaka', 'rows' => 2, 'available' => true, 'file_sha256' => 'ab'];
        $http = self::http([
            'GET /v1/regulator-reports/presets' => [200, ['data' => [['key' => 'btrc']]]],
            'GET /v1/regulator-reports/settings' => [200, ['monthly' => ['enabled' => false]]],
            'PUT /v1/regulator-reports/settings' => [200, ['monthly' => ['enabled' => true]]],
            'POST /v1/regulator-reports/preview' => [200, ['rows' => [], 'total' => 0]],
            'GET /v1/regulator-reports' => [200, ['data' => [$rep]]],
            'POST /v1/regulator-reports' => [202, ['status' => 'queued'] + $rep],
            'GET /v1/regulator-reports/rrp_01' => [200, $rep],
            'DELETE /v1/regulator-reports/rrp_01' => [204, null],
            'POST /v1/regulator-reports/rrp_01/download' => [200, "subscriber,ip\nu1,100.64.0.9\n", ['Content-Type' => 'application/octet-stream', 'X-Content-SHA256' => 'abc', 'X-Audit-Id' => 'aud_1', 'Content-Disposition' => 'attachment; filename="report-2026-11.csv"']],
            'POST /v1/regulator-reports/rrp_02/download' => [409, ['type' => 'about:blank', 'title' => 'Conflict', 'status' => 409, 'code' => 'conflict']],
        ]);
        $r = (new TestClient($http))->client->regulatorReports();
        self::assertSame('btrc', $r->presets()[0]['key']);
        self::assertSame(['monthly' => ['enabled' => false]], $r->settings());
        self::assertSame(['monthly' => ['enabled' => true]], $r->updateSettings(['monthly' => ['enabled' => true]]));
        self::assertSame(0, $r->preview(['preset' => 'btrc'])['total']);
        self::assertCount(1, $r->list(20));
        self::assertSame('limit=20', self::last($http)->getUri()->getQuery());
        $q = $r->create(['preset' => 'btrc', 'reason' => 'monthly filing']);
        self::assertFalse($q->isDone());
        self::assertTrue($r->get('rrp_01')->isDone());
        $r->delete('rrp_01');

        $f = $r->download('rrp_01', 'requested by regulator', 'a long passphrase');
        self::assertSame("subscriber,ip\nu1,100.64.0.9\n", $f->content);
        self::assertSame('report-2026-11.csv', $f->fileName);
        self::assertSame('abc', $f->sha256);
        self::assertSame('aud_1', $f->auditId);
        self::assertSame(['reason' => 'requested by regulator', 'passphrase' => 'a long passphrase'], self::lastJson($http));
        self::assertStringContainsString('application/octet-stream', self::last($http)->getHeaderLine('Accept'));
        $r->download('rrp_01', 'requested by regulator');
        self::assertSame(['reason' => 'requested by regulator'], self::lastJson($http));

        try {
            $r->download('rrp_02', 'requested by regulator');
            self::fail('expected 409');
        } catch (ApiException $e) {
            self::assertSame(409, $e->status);
        }
    }
}
