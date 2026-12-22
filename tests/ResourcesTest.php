<?php

declare(strict_types=1);

namespace NineRadius\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use NineRadius\Exception\ApiException;
use NineRadius\Http\RequestOptions;
use NineRadius\Model\Profile;
use NineRadius\RadiusClient;
use NineRadius\Resource\UsageApi;
use NineRadius\Tests\Fixtures\FakeHttpClient;
use NineRadius\Tests\Fixtures\RoutedHttpClient;
use NineRadius\Tests\Fixtures\TestClient;

final class ResourcesTest extends TestCase
{
    private const PROFILE = ['id' => 'prf_1', 'code' => 'p20', 'name' => '20M', 'external_id' => 'P20', 'bandwidth' => ['down_kbps' => 20000, 'up_kbps' => 20000], 'fup_tiers' => [['threshold_bytes' => 1, 'bandwidth' => ['down_kbps' => 1, 'up_kbps' => 1]]], 'version' => 4];

    private static function last(FakeHttpClient $http): RequestInterface
    {
        $r = end($http->requests);
        self::assertNotFalse($r);

        return $r;
    }

    private static function lastBody(FakeHttpClient $http): string
    {
        $b = end($http->bodies);
        self::assertNotFalse($b);

        return $b;
    }

    public function testProfiles(): void
    {
        $http = RoutedHttpClient::make([
            'GET /v1/profiles' => [200, ['data' => [self::PROFILE], 'next_cursor' => null]],
            'POST /v1/profiles' => [201, self::PROFILE],
            'GET /v1/profiles/ext:P20' => [200, self::PROFILE],
            'PATCH /v1/profiles/ext:P20' => [200, self::PROFILE],
            'DELETE /v1/profiles/ext:P20' => [204, null],
            'PUT /v1/profiles/ext:P20/fup-tiers' => [200, self::PROFILE],
            'PUT /v1/profiles/ext:P20/schedules' => [200, self::PROFILE],
            'PUT /v1/profiles/ext:P20/service-rates' => [200, self::PROFILE],
            'POST /v1/profiles/ext:P20/actions/reapply' => [202, ['sessions' => 12]],
        ]);
        $p = (new TestClient($http))->client->profiles();
        $all = iterator_to_array($p->all(), false);
        self::assertCount(1, $all);
        self::assertSame('p20', $all[0]->code);
        self::assertNotNull($all[0]->bandwidth);
        self::assertSame(20000, $all[0]->bandwidth->downKbps);
        self::assertCount(1, $all[0]->fupTiers);

        $created = $p->create(['code' => 'p20', 'name' => '20M', 'bandwidth' => ['down_kbps' => 20000, 'up_kbps' => 20000]]);
        self::assertSame('prf_1', $created->id);
        self::assertStringStartsWith('idk_', self::last($http)->getHeaderLine('Idempotency-Key'));

        $got = $p->get(RadiusClient::extId('P20'));
        self::assertSame('"v4"', $got->etag);
        self::assertSame(4, $got->version);
        $p->update(RadiusClient::extId('P20'), ['name' => '20 Mbps'], RequestOptions::ifMatch((string) $got->etag));
        $r = self::last($http);
        self::assertSame('application/merge-patch+json', $r->getHeaderLine('Content-Type'));
        self::assertSame('"v4"', $r->getHeaderLine('If-Match'));
        self::assertSame('{"name":"20 Mbps"}', self::lastBody($http));

        $p->replaceFupTiers(RadiusClient::extId('P20'), [['threshold_bytes' => 107374182400, 'bandwidth' => ['down_kbps' => 5000, 'up_kbps' => 5000]]], RequestOptions::ifMatch('"v4"'));
        self::assertSame('PUT', self::last($http)->getMethod());
        self::assertStringStartsWith('{"items":[{"threshold_bytes":107374182400', self::lastBody($http));
        self::assertSame('"v4"', self::last($http)->getHeaderLine('If-Match'));
        $p->replaceSchedules(RadiusClient::extId('P20'), []);
        self::assertSame('{"items":[]}', self::lastBody($http));
        $p->replaceServiceRates(RadiusClient::extId('P20'), [['service_class_id' => 'bdix', 'bandwidth' => ['down_kbps' => 100000, 'up_kbps' => 100000]]]);
        self::assertSame(12, $p->reapply(RadiusClient::extId('P20')));
        $p->delete(RadiusClient::extId('P20'));
        self::assertSame('DELETE', self::last($http)->getMethod());

        try {
            $p->get('prf_missing');
            self::fail('expected 404');
        } catch (ApiException $e) {
            self::assertTrue($e->isNotFound());
        }
    }

    public function testEmptyPatchRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TestClient(RoutedHttpClient::make([])))->client->nas()->update('nas_1', []);
    }

    public function testNas(): void
    {
        $nas = ['id' => 'nas_1', 'name' => 'core', 'vendor' => 'mikrotik', 'source' => '10.0.0.1', 'status' => 'up', 'active_sessions' => 40];
        $http = RoutedHttpClient::make([
            'GET /v1/nas' => [200, ['data' => [$nas], 'next_cursor' => null]],
            'POST /v1/nas' => [201, $nas],
            'GET /v1/nas/nas_1' => [200, $nas],
            'PATCH /v1/nas/nas_1' => [200, $nas],
            'DELETE /v1/nas/nas_1' => [204, null],
            'POST /v1/nas/nas_1/actions/test' => [200, ['status_server' => ['ok' => true, 'latency_ms' => 3]]],
            'GET /v1/nas/nas_1/config-snippet' => [200, ['vendor' => 'mikrotik', 'version' => 'routeros7', 'text' => '/radius add', 'placeholders' => []]],
        ]);
        $n = (new TestClient($http))->client->nas();
        $page = $n->list(['status' => 'up']);
        self::assertSame('status=up', self::last($http)->getUri()->getQuery());
        self::assertSame(40, $page->data[0]->activeSessions);
        self::assertSame('up', $n->create(['name' => 'core', 'vendor' => 'mikrotik', 'source' => '10.0.0.1', 'secret' => 's'])->status);
        self::assertSame('core', $n->get('nas_1')->name);
        $n->update('nas_1', ['nas_group_id' => null]);
        self::assertSame('{"nas_group_id":null}', self::lastBody($http));
        self::assertSame(['status_server' => ['ok' => true, 'latency_ms' => 3]], $n->test('nas_1'));
        $snip = $n->configSnippet('nas_1', null, 'routeros7');
        self::assertSame('version=routeros7', self::last($http)->getUri()->getQuery());
        self::assertSame('/radius add', $snip['text']);
        $n->delete('nas_1');
    }

    public function testPoolsClassesTenantsLicence(): void
    {
        $pool = ['id' => 'ipp_1', 'name' => 'main', 'family' => 4, 'cidr' => '10.0.0.0/16', 'exclude' => ['10.0.0.1']];
        $class = ['id' => 'svc_1', 'code' => 'bdix', 'name' => 'BDIX', 'match' => ['mikrotik' => ['address_list' => 'bdix']]];
        $tenant = ['id' => 'ten_1', 'slug' => 'isp-a', 'name' => 'ISP A', 'status' => 'active', 'realms' => ['isp-a.net']];
        $lic = ['state' => 'valid', 'edition' => 'pro', 'server_id' => 'srv_1', 'days_left' => 200, 'features' => ['edge'], 'limits' => ['subscribers' => 5000]];
        $http = RoutedHttpClient::make([
            'GET /v1/ip-pools' => [200, ['data' => [$pool]]],
            'POST /v1/ip-pools' => [201, $pool],
            'GET /v1/ip-pools/ipp_1' => [200, $pool],
            'PATCH /v1/ip-pools/ipp_1' => [200, $pool],
            'DELETE /v1/ip-pools/ipp_1' => [204, null],
            'GET /v1/ip-pools/ipp_1/usage' => [200, ['size' => 65534, 'used' => 1200, 'static' => 10]],
            'GET /v1/service-classes' => [200, ['data' => [$class]]],
            'POST /v1/service-classes' => [201, $class],
            'GET /v1/service-classes/svc_1' => [200, $class],
            'PATCH /v1/service-classes/svc_1' => [200, $class],
            'DELETE /v1/service-classes/svc_1' => [204, null],
            'GET /v1/tenants' => [200, ['data' => [$tenant]]],
            'POST /v1/tenants' => [201, $tenant],
            'GET /v1/tenants/ten_1' => [200, $tenant],
            'PATCH /v1/tenants/ten_1' => [200, $tenant],
            'GET /v1/system/licence' => [200, $lic],
            'PUT /v1/system/licence' => [200, $lic],
            'POST /v1/system/licence/check-in' => [200, $lic],
        ]);
        $c = (new TestClient($http))->client;
        self::assertSame(['10.0.0.1'], $c->ipPools()->list()[0]->exclude);
        self::assertSame(4, $c->ipPools()->create(['name' => 'main', 'family' => 4, 'cidr' => '10.0.0.0/16'])->family);
        self::assertSame('main', $c->ipPools()->get('ipp_1')->name);
        $c->ipPools()->update('ipp_1', ['exclude' => []]);
        self::assertSame(['size' => 65534, 'used' => 1200, 'static' => 10], $c->ipPools()->usage('ipp_1'));
        $c->ipPools()->delete('ipp_1');

        self::assertSame('bdix', $c->serviceClasses()->list()[0]->code);
        self::assertSame(['mikrotik' => ['address_list' => 'bdix']], $c->serviceClasses()->create(['code' => 'bdix', 'name' => 'BDIX'])->match);
        $c->serviceClasses()->get('svc_1');
        $c->serviceClasses()->update('svc_1', ['name' => 'BDIX peering']);
        $c->serviceClasses()->delete('svc_1');

        self::assertSame(['isp-a.net'], $c->tenants()->list()[0]->realms);
        $c->tenants()->create(['slug' => 'isp-a', 'name' => 'ISP A']);
        $c->tenants()->get('ten_1');
        $c->tenants()->update('ten_1', ['status' => 'suspended'], RequestOptions::ifMatch('"v1"'));
        self::assertSame('"v1"', self::last($http)->getHeaderLine('If-Match'));

        $st = $c->licence()->status();
        self::assertSame('valid', $st->state);
        self::assertSame(200, $st->daysLeft);
        self::assertTrue($st->hasFeature('edge'));
        self::assertFalse($st->hasFeature('white_label'));
        $c->licence()->install(['format' => '9rl1', 'key_id' => 'k1', 'payload' => 'p', 'signature' => 's']);
        self::assertSame('PUT', self::last($http)->getMethod());
        $c->licence()->checkIn();
        self::assertSame('POST', self::last($http)->getMethod());
    }

    public function testWebhooks(): void
    {
        $wh = ['id' => 'whk_1', 'url' => 'https://erp.example/hooks', 'event_types' => ['session.*'], 'enabled' => true];
        $http = RoutedHttpClient::make([
            'GET /v1/webhooks' => [200, ['data' => [$wh]]],
            'POST /v1/webhooks' => [201, $wh + ['secret' => 'whsec_abc']],
            'GET /v1/webhooks/whk_1' => [200, $wh],
            'PATCH /v1/webhooks/whk_1' => [200, $wh],
            'DELETE /v1/webhooks/whk_1' => [204, null],
            'POST /v1/webhooks/whk_1/actions/test' => [200, (object) []],
            'POST /v1/webhooks/whk_1/actions/rotate-secret' => [200, ['secret' => 'whsec_new']],
            'POST /v1/webhooks/whk_1/actions/enable' => [200, (object) []],
            'POST /v1/webhooks/whk_1/actions/replay-dead' => [200, ['replayed' => 7]],
            'GET /v1/webhooks/whk_1/deliveries' => [200, ['data' => [['id' => 'dlv_1', 'event_id' => 'evt_1', 'status' => 'dead', 'attempt' => 9]], 'next_cursor' => null]],
            'POST /v1/webhooks/whk_1/deliveries/dlv_1/replay' => [202, null],
        ]);
        $w = (new TestClient($http))->client->webhooks();
        self::assertSame(['session.*'], $w->list()[0]->eventTypes);
        $created = $w->create(['url' => 'https://erp.example/hooks', 'event_types' => ['session.*']]);
        self::assertSame('whsec_abc', $created->secret);
        self::assertNull($w->get('whk_1')->secret);
        $w->update('whk_1', ['enabled' => false]);
        $w->test('whk_1');
        self::assertSame('whsec_new', $w->rotateSecret('whk_1'));
        $w->enable('whk_1');
        self::assertSame(7, $w->replayDead('whk_1'));
        $d = iterator_to_array($w->allDeliveries('whk_1', ['status' => 'dead']), false);
        self::assertSame('status=dead', self::last($http)->getUri()->getQuery());
        self::assertSame(9, $d[0]->attempt);
        $w->replayDelivery('whk_1', 'dlv_1');
        $w->delete('whk_1');
    }

    public function testUsageHistoryAuthLogBoosts(): void
    {
        $sess = ['id' => 'ses_1', 'nas_id' => 'nas_1', 'acct_session_id' => 'a1', 'bytes_in' => 10, 'bytes_out' => 20];
        $http = RoutedHttpClient::make([
            'GET /v1/usage/summary' => [200, ['data' => [['key' => 'prf_1', 'subscribers' => 3, 'bytes_in' => 100, 'bytes_out' => 200]], 'totals' => ['bytes_in' => 100, 'bytes_out' => 200, 'active_subscribers' => 3]]],
            'GET /v1/usage/top' => [200, ['data' => [['subscriber' => ['id' => 'sub_1', 'username' => 'u1', 'external_id' => 'C1'], 'bytes_in' => 5, 'bytes_out' => 6]]]],
            'GET /v1/subscribers/ext:C1/usage' => [200, ['data' => [['period' => '2026-12-01', 'bytes_in' => 1, 'bytes_out' => 2]]]],
            'GET /v1/session-history' => [200, ['data' => [$sess], 'next_cursor' => null]],
            'GET /v1/subscribers/ext:C1/auth-log' => [200, ['data' => [['result' => 'reject', 'reason_code' => 'bad_password', 'username' => 'u1', 'at' => '2026-12-18T10:00:00Z']], 'next_cursor' => null]],
            'POST /v1/subscribers/ext:C1/boosts' => [201, ['id' => 'bst_1', 'bandwidth' => ['down_kbps' => 50000, 'up_kbps' => 50000], 'ends_at' => '2026-12-18T11:00:00Z']],
            'DELETE /v1/subscribers/ext:C1/boosts/bst_1' => [204, null],
        ]);
        $c = (new TestClient($http))->client;
        $from = new \DateTimeImmutable('2026-12-01');
        $to = new \DateTime('2026-12-18');
        $sum = $c->usage()->summary(UsageApi::GROUP_BY_PROFILE, $from, $to);
        self::assertSame('group_by=profile&from=2026-12-01&to=2026-12-18', self::last($http)->getUri()->getQuery());
        self::assertSame(3, $sum->activeSubscribers);
        self::assertSame('prf_1', $sum->groups[0]['key']);
        $top = $c->usage()->top($from, $to, 10);
        self::assertSame('from=2026-12-01&to=2026-12-18&limit=10', self::last($http)->getUri()->getQuery());
        self::assertSame('C1', $top[0]->externalId);
        self::assertSame(6, $top[0]->bytesOut);
        self::assertCount(1, $c->usage()->subscriber(RadiusClient::extId('C1'), $from, $to));

        $h = iterator_to_array($c->sessions()->allHistory(['ip' => '100.64.1.9', 'at' => '2026-12-10T09:30:00Z']), false);
        self::assertSame('ses_1', $h[0]->id);
        self::assertStringContainsString('ip=100.64.1.9', self::last($http)->getUri()->getQuery());

        $log = $c->subscribers()->authLog(RadiusClient::extId('C1'), ['result' => 'reject']);
        self::assertSame('bad_password', $log->data[0]->reasonCode);
        self::assertNotNull($log->data[0]->at);
        self::assertCount(1, iterator_to_array($c->subscribers()->allAuthLog(RadiusClient::extId('C1')), false));

        $b = $c->subscribers()->createBoost(RadiusClient::extId('C1'), ['bandwidth' => ['down_kbps' => 50000, 'up_kbps' => 50000], 'duration_s' => 3600], RequestOptions::idempotencyKey('boost-pay-1'));
        self::assertSame('bst_1', $b->id);
        self::assertSame('boost-pay-1', self::last($http)->getHeaderLine('Idempotency-Key'));
        self::assertNotNull($b->bandwidth);
        self::assertSame(50000, $b->bandwidth->upKbps);
        $c->subscribers()->endBoost(RadiusClient::extId('C1'), 'bst_1');
    }

    /** The new wrappers use the same retry layer: 503 then 201 with one key. */
    public function testRetryReusesKeyOnNewResources(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(503, 'unavailable'), FakeHttpClient::json(201, self::PROFILE));
        $t = new TestClient($http);
        $p = $t->client->profiles()->create(['code' => 'p20', 'name' => '20M', 'bandwidth' => ['down_kbps' => 1, 'up_kbps' => 1]]);
        self::assertInstanceOf(Profile::class, $p);
        self::assertCount(2, $http->requests);
        $k = $http->requests[0]->getHeaderLine('Idempotency-Key');
        self::assertNotSame('', $k);
        self::assertSame($k, $http->requests[1]->getHeaderLine('Idempotency-Key'));
        self::assertCount(1, $t->events);
    }

    public function testOptionFactoriesRejectUnknownKeys(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $f = new \Nyholm\Psr7\Factory\Psr17Factory();
        RadiusClient::create('https://r.test/v1', 'k', RoutedHttpClient::make([]), $f, $f, ['retry' => 1]);
    }
}
