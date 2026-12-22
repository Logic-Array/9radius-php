<?php

declare(strict_types=1);

namespace NineRadius\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use NineRadius\Exception\ApiException;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\RetryPolicy;
use NineRadius\Model\BandwidthSpec;
use NineRadius\Model\Subscriber;
use NineRadius\RadiusClient;
use NineRadius\Tests\Fixtures\FakeHttpClient;
use NineRadius\Tests\Fixtures\TestClient;

final class ClientTest extends TestCase
{
    public function testUpdateSendsMergePatchWithIfMatchAndReadsEtag(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::subscriber(200, ['Idempotent-Replayed' => 'true']));
        $t = new TestClient($http);
        $sub = $t->client->subscribers()->changeProfile(RadiusClient::extId('CUST-1042'), 'ext:PKG-40M', RequestOptions::ifMatch(RadiusClient::versionEtag(2)));

        $r = $http->requests[0];
        self::assertSame('PATCH', $r->getMethod());
        self::assertSame('https://radius.test/v1/subscribers/ext:CUST-1042', (string) $r->getUri());
        self::assertSame('application/merge-patch+json', $r->getHeaderLine('Content-Type'));
        self::assertSame('"v2"', $r->getHeaderLine('If-Match'));
        self::assertSame('{"profile_id":"ext:PKG-40M"}', $http->bodies[0], 'only the changed key is sent');

        self::assertSame('"v3"', $sub->etag);
        self::assertSame(3, $sub->version);
        self::assertSame('CUST-1042', $sub->externalId);
        self::assertSame(20000, ($sub->bandwidthOverride !== null ? $sub->bandwidthOverride->downKbps : null));
        self::assertSame('2027-01-31', ($sub->validUntil !== null ? $sub->validUntil->format('Y-m-d') : null));
        self::assertSame(['plan' => 'home'], $sub->metadata);
    }

    public function testNullInPatchClearsField(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::subscriber());
        $t = new TestClient($http);
        $t->client->subscribers()->update('sub_x', ['static_ipv4' => null]);
        self::assertSame('{"static_ipv4":null}', $http->bodies[0]);
    }

    public function testModifyRetriesOn412(): void
    {
        $patches = 0;
        $http = new FakeHttpClient(static function (RequestInterface $r) use (&$patches) {
            if ($r->getMethod() === 'GET') {
                return FakeHttpClient::subscriber();
            }
            self::assertSame('"v3"', $r->getHeaderLine('If-Match'));

            return ++$patches === 1 ? FakeHttpClient::problem(412, 'precondition_failed') : FakeHttpClient::subscriber();
        });
        $t = new TestClient($http);
        $t->client->subscribers()->modify('sub_x', static fn (Subscriber $s) => ['simultaneous_use' => 2]);
        self::assertSame(2, $patches);
        self::assertSame(4, $http->count());
    }

    public function testActionsDisconnectUsage(): void
    {
        $http = new FakeHttpClient(static function (RequestInterface $r) {
            $path = $r->getUri()->getPath();

            switch ($path) {
                case '/v1/subscribers/ext:C1/actions/renew':
                    return FakeHttpClient::subscriber();
                case '/v1/subscribers/ext:C1/disconnect':
                    return FakeHttpClient::json(202, ['request_ids' => ['coa_1', 'coa_2']]);
                case '/v1/subscribers/ext:C1/usage':
                    return FakeHttpClient::json(200, ['data' => [
                        ['period' => '2026-12-01', 'bytes_in' => 10, 'bytes_out' => 20, 'seconds' => 30, 'sessions' => 1],
                    ]]);
                default:
                    return new Response(500);
            }
        });
        $t = new TestClient($http);
        $subs = $t->client->subscribers();
        $subs->renew(RadiusClient::extId('C1'), new \DateTimeImmutable('2027-01-31 06:00:00', new \DateTimeZone('Asia/Dhaka')), 'paid');
        self::assertSame('{"reason":"paid","valid_until":"2027-01-31T00:00:00Z"}', $http->bodies[0]);

        self::assertSame(['coa_1', 'coa_2'], $subs->disconnect(RadiusClient::extId('C1')));

        $points = $subs->usage(RadiusClient::extId('C1'), new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-17'));
        parse_str($http->requests[2]->getUri()->getQuery(), $q);
        self::assertSame(['granularity' => 'day', 'from' => '2026-12-01', 'to' => '2026-12-17'], $q);
        self::assertCount(1, $points);
        self::assertSame(20, $points[0]->bytesOut);
    }

    public function testPaginationIteratesLazily(): void
    {
        $http = new FakeHttpClient(static function (RequestInterface $r) {
            parse_str($r->getUri()->getQuery(), $q);
            self::assertSame('active', $q['status'] ?? null, 'filter kept on every page');
            $cursor = is_string($q['cursor'] ?? null) ? $q['cursor'] : '';
            $page = ['' => 0, 'c1' => 1, 'c2' => 2][$cursor] ?? 0;
            $data = [];
            for ($i = 0; $i < 2; $i++) {
                $data[] = ['id' => 'sub_' . ($page * 2 + $i), 'username' => 'u', 'status' => 'active', 'profile_id' => 'prf_x'];
            }

            return FakeHttpClient::json(200, ['data' => $data, 'next_cursor' => ['c1', 'c2', null][$page]]);
        });
        $t = new TestClient($http);
        $ids = [];
        foreach ($t->client->subscribers()->all(['status' => 'active']) as $s) {
            $ids[] = $s->id;
        }
        self::assertSame(['sub_0', 'sub_1', 'sub_2', 'sub_3', 'sub_4', 'sub_5'], $ids);
        self::assertSame(3, $http->count());

        foreach ($t->client->subscribers()->all(['status' => 'active']) as $s) {
            break;
        }
        self::assertSame(4, $http->count(), 'break stops fetching');
    }

    public function testSessionsCoaAndCoaRequest(): void
    {
        $http = new FakeHttpClient(static function (RequestInterface $r) {
            switch ($r->getUri()->getPath()) {
                case '/v1/sessions/ses_1/coa':
                    return FakeHttpClient::json(202, ['request_ids' => ['coa_9']]);
                case '/v1/coa-requests/coa_9':
                    return FakeHttpClient::json(200, ['id' => 'coa_9', 'kind' => 'coa', 'session_id' => 'ses_1', 'status' => 'acked', 'attempts' => 1, 'via' => 'radius']);
                default:
                    return new Response(500);
            }
        });
        $t = new TestClient($http);
        $ids = $t->client->sessions()->coa('ses_1', new BandwidthSpec(40000, 20000));
        self::assertSame(['coa_9'], $ids);
        self::assertSame('{"bandwidth":{"down_kbps":40000,"up_kbps":20000}}', $http->bodies[0]);
        $c = $t->client->sessions()->coaRequest('coa_9');
        self::assertSame('acked', $c->status);
        self::assertSame('radius', $c->via);
    }

    public function testEventsPoll(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::json(200, ['data' => [[
            'specversion' => '1.0', 'id' => 'evt_2', 'type' => 'session.started', 'source' => 'rs/edge-01',
            'time' => '2026-12-16T10:15:30Z', 'tenantid' => 'ten_1', 'data' => ['session_id' => 'ses_1'],
        ]]]));
        $t = new TestClient($http);
        $events = $t->client->events()->poll('evt_1', ['session.started', 'session.stopped']);
        parse_str($http->requests[0]->getUri()->getQuery(), $q);
        self::assertSame(['after' => 'evt_1', 'types' => 'session.started,session.stopped'], $q);
        self::assertSame('evt_2', $events[0]->id);
        self::assertSame('ses_1', $events[0]->data['session_id']);
    }

    public function testErrorMessageAndNonJsonBody(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::json(422, [
            'type' => 'x', 'title' => 'Validation failed', 'status' => 422, 'code' => 'validation_failed', 'request_id' => 'req_1',
            'errors' => [['field' => 'username', 'code' => 'already_exists', 'message' => 'in use']],
        ]));
        $t = new TestClient($http);
        try {
            $t->client->subscribers()->create(['username' => 'dup', 'profile_id' => 'prf_x']);
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('radius: HTTP 422 validation_failed: Validation failed [username: already_exists] (request_id req_1)', $e->getMessage());
            self::assertSame('in use', $e->errors[0]['message']);
        }

        $proxy = FakeHttpClient::sequence(new Response(502, ['Content-Type' => 'text/html', 'X-Request-Id' => 'req_proxy'], '<html>bad gateway</html>'));
        $t2 = new TestClient($proxy, RetryPolicy::none());
        try {
            $t2->client->subscribers()->get('sub_x');
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(502, $e->status);
            self::assertSame('', $e->problemCode);
            self::assertSame('Bad Gateway', $e->title);
            self::assertSame('req_proxy', $e->requestId);
            self::assertTrue($e->isTemporary());
        }
    }

    public function testPathEncodingTenantAndUserAgent(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::subscriber());
        $t = new TestClient($http, null, true, null, 'ten_1');
        $t->client->subscribers()->get(RadiusClient::extId('CUST 10/42'));
        $r = $http->requests[0];
        self::assertSame('/v1/subscribers/ext:CUST%2010%2F42', $r->getUri()->getPath());
        self::assertSame('ten_1', $r->getHeaderLine('Tenant-Id'));
        self::assertStringStartsWith('erp/1 9radius-sdk-php/', $r->getHeaderLine('User-Agent'));
    }

    public function testRawRequest(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::json(200, ['ok' => true], ['ETag' => '"v9"']));
        $t = new TestClient($http);
        $r = $t->client->request('POST', 'profiles/ext:PKG-20M/actions/reapply', ['dry_run' => true]);
        self::assertSame('"v9"', $r->etag());
        self::assertSame(['ok' => true], $r->json());
        self::assertSame('dry_run=true', $http->requests[0]->getUri()->getQuery());
    }

    public function testConstructorValidates(): void
    {
        $f = new Psr17Factory();
        $http = FakeHttpClient::sequence(new Response(200));
        $this->expectException(\InvalidArgumentException::class);
        new RadiusClient('not a url', 'k', $http, $f, $f);
    }
}
