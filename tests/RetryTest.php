<?php

declare(strict_types=1);

namespace NineRadius\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use NineRadius\Exception\ApiException;
use NineRadius\Exception\TransportException;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\RetryPolicy;
use NineRadius\RadiusClient;
use NineRadius\Support\IdempotencyKey;
use NineRadius\Tests\Fixtures\FakeHttpClient;
use NineRadius\Tests\Fixtures\InvalidRequestError;
use NineRadius\Tests\Fixtures\MemoryLogger;
use NineRadius\Tests\Fixtures\NetworkError;
use NineRadius\Tests\Fixtures\TestClient;

final class RetryTest extends TestCase
{
    public function testRetries5xxAndReusesIdempotencyKey(): void
    {
        $http = FakeHttpClient::sequence(
            FakeHttpClient::problem(503, 'unavailable'),
            FakeHttpClient::problem(502, 'internal'),
            FakeHttpClient::subscriber(201),
        );
        $logger = new MemoryLogger();
        $t = new TestClient($http, null, true, $logger);

        $sub = $t->client->subscribers()->create(['username' => 'u1', 'profile_id' => 'ext:PKG-20M', 'external_id' => 'CUST-1042']);

        self::assertSame('u1', $sub->username);
        self::assertSame(3, $http->count());
        $keys = array_map(static fn (RequestInterface $r) => $r->getHeaderLine('Idempotency-Key'), $http->requests);
        self::assertStringStartsWith('idk_', $keys[0]);
        self::assertSame([$keys[0], $keys[0], $keys[0]], $keys, 'key reused across attempts');
        foreach ($http->bodies as $b) {
            self::assertStringContainsString('"username":"u1"', $b, 'body resent on retry');
        }
        self::assertSame([0.5, 1.0], $t->sleeper->sleeps, 'full jitter ceiling: 0.5 s, then 1 s');
        self::assertCount(2, $t->events);
        self::assertSame(503, $t->events[0]->status);
        self::assertSame('req_test', $t->events[0]->requestId);
        self::assertSame($keys[0], $t->events[0]->idempotencyKey);
        self::assertCount(2, $logger->messages('warning'));
        self::assertSame('Bearer rsk_test_abc', $http->requests[0]->getHeaderLine('Authorization'));
    }

    public function testRetryAfterIsHonoured(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(429, 'rate_limited', ['Retry-After' => '7']), FakeHttpClient::subscriber());
        $t = new TestClient($http);
        $t->client->subscribers()->get(RadiusClient::extId('CUST-1'));
        self::assertSame([7.0], $t->sleeper->sleeps);
    }

    public function testRetryAfterBeyondBudgetGivesUp(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(429, 'rate_limited', ['Retry-After' => '600']));
        $logger = new MemoryLogger();
        $t = new TestClient($http, new RetryPolicy(5, 0.5, 30.0, 60), true, $logger);
        try {
            $t->client->subscribers()->get('sub_x');
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(429, $e->status);
            self::assertSame(ApiException::RATE_LIMITED, $e->problemCode);
            self::assertSame(600.0, $e->retryAfterSeconds);
            self::assertTrue($e->isTemporary());
        }
        self::assertSame(1, $http->count());
        self::assertSame([], $t->sleeper->sleeps);
        self::assertTrue($t->events[0]->final);
        self::assertCount(1, $logger->messages('error'));
    }

    public function testPerCallTimeBudget(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(503, 'unavailable'));
        $t = new TestClient($http);
        $this->expectException(ApiException::class);
        try {
            $t->client->subscribers()->get('sub_x', (new RequestOptions())->withTimeBudget(0.2)); // first backoff 0.5 s > 0.2 s
        } finally {
            self::assertSame(1, $http->count());
        }
    }

    public function testMaxAttempts(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(500, 'internal'));
        $t = new TestClient($http, new RetryPolicy(3));
        try {
            $t->client->subscribers()->get('sub_x');
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(500, $e->status);
        }
        self::assertSame(3, $http->count());
        self::assertCount(2, $t->sleeper->sleeps);

        $http2 = FakeHttpClient::sequence(FakeHttpClient::problem(500, 'internal'));
        $t2 = new TestClient($http2);
        try {
            $t2->client->subscribers()->get('sub_x', (new RequestOptions())->withMaxAttempts(2));
        } catch (ApiException $exception) {
        }
        self::assertSame(2, $http2->count());
    }

    /** @return iterable<string, array{int, string}> */
    public static function permanent(): iterable
    {
        yield '400' => [400, 'bad_request'];
        yield '404' => [404, 'not_found'];
        yield '409 conflict' => [409, 'conflict'];
        yield '409 key reused' => [409, 'idempotency_key_reused'];
        yield '412' => [412, 'precondition_failed'];
        yield '422' => [422, 'validation_failed'];
        yield '501' => [501, 'internal'];
    }

    /** @dataProvider permanent */
    public function testNoRetryOnPermanentErrors(int $status, string $code): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem($status, $code));
        $logger = new MemoryLogger();
        $t = new TestClient($http, null, true, $logger);
        try {
            $t->client->subscribers()->update('sub_x', ['status' => 'active']);
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame($status, $e->status);
            self::assertSame($code, $e->problemCode);
            self::assertSame('req_test', $e->requestId);
            self::assertSame('detail of ' . $code, $e->detail);
            self::assertFalse($e->isTemporary());
        }
        self::assertSame(1, $http->count());
        self::assertSame(['radius: request rejected'], $logger->messages('warning'));
    }

    public function testIdempotencyInProgressIsRetried(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(409, 'idempotency_in_progress'), FakeHttpClient::subscriber());
        $t = new TestClient($http);
        $t->client->subscribers()->suspend(RadiusClient::extId('C1'), 'unpaid');
        self::assertSame(2, $http->count());
    }

    public function testPostWithoutKeyIsNotRetried(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(503, 'unavailable'));
        $t = new TestClient($http, null, false);
        try {
            $t->client->subscribers()->create(['username' => 'u', 'profile_id' => 'prf_x']);
            self::fail('expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(503, $e->status);
        }
        self::assertSame(1, $http->count());
        self::assertFalse($http->requests[0]->hasHeader('Idempotency-Key'));
    }

    public function testPutAndDeleteRetryWithoutKey(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(503, 'unavailable'), new \Nyholm\Psr7\Response(204));
        $t = new TestClient($http, null, false);
        $t->client->subscribers()->delete('sub_x');
        self::assertSame(2, $http->count(), 'DELETE is idempotent by HTTP');
    }

    public function testExplicitKey(): void
    {
        $http = FakeHttpClient::sequence(FakeHttpClient::subscriber());
        $t = new TestClient($http);
        $t->client->subscribers()->activate(RadiusClient::extId('C1'), null, RequestOptions::idempotencyKey('pay-88231'));
        $t->client->subscribers()->get(RadiusClient::extId('C1'));
        self::assertSame('pay-88231', $http->requests[0]->getHeaderLine('Idempotency-Key'));
        self::assertFalse($http->requests[1]->hasHeader('Idempotency-Key'), 'GET carries no key');
        self::assertSame('{}', $http->bodies[0]);
    }

    public function testNetworkErrorsAreRetriedThenSurfaceAsTransportException(): void
    {
        $http = new FakeHttpClient(static function (RequestInterface $r, int $n) {
            if ($n === 1) {
                throw new NetworkError($r);
            }

            return FakeHttpClient::subscriber();
        });
        $t = new TestClient($http);
        $t->client->subscribers()->update(RadiusClient::extId('C1'), ['profile_id' => 'ext:P10']);
        self::assertSame(2, $http->count());
        self::assertSame('connection reset by peer', $t->events[0]->error);

        $down = new FakeHttpClient(static function (RequestInterface $r) {
            throw new NetworkError($r, 'connection refused');
        });
        $t2 = new TestClient($down, new RetryPolicy(2));
        try {
            $t2->client->subscribers()->suspend('sub_x');
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertTrue($e->isTemporary());
            self::assertSame('POST', $e->method);
            self::assertNotNull($e->idempotencyKey);
            self::assertInstanceOf(NetworkError::class, $e->getPrevious());
        }
        self::assertSame(2, $down->count());
    }

    public function testInvalidRequestIsNotRetried(): void
    {
        $http = new FakeHttpClient(static function (RequestInterface $r) {
            throw new InvalidRequestError($r);
        });
        $t = new TestClient($http);
        $this->expectException(TransportException::class);
        try {
            $t->client->subscribers()->get('sub_x');
        } finally {
            self::assertSame(1, $http->count());
        }
    }

    public function testBackoffFullJitterBounds(): void
    {
        $p = new RetryPolicy(5, 0.1, 1.0);
        $ceil = static fn (int $max): int => $max;
        $got = [];
        for ($n = 1; $n <= 6; $n++) {
            $got[] = $p->backoff($n, $ceil);
        }
        self::assertSame([0.1, 0.2, 0.4, 0.8, 1.0, 1.0], $got);
        for ($i = 0; $i < 500; $i++) {
            $d = $p->backoff(3);
            self::assertGreaterThanOrEqual(0.0, $d);
            self::assertLessThanOrEqual(0.4, $d);
        }
    }

    public function testRetryAfterHttpDate(): void
    {
        $date = gmdate('D, d M Y H:i:s', time() + 90) . ' GMT';
        $r = new \NineRadius\Http\ApiResponse(503, ['retry-after' => [$date]], '');
        $s = $r->retryAfterSeconds();
        self::assertNotNull($s);
        self::assertEqualsWithDelta(90, $s, 2);
        self::assertNull((new \NineRadius\Http\ApiResponse(503, ['retry-after' => ['soon']], ''))->retryAfterSeconds());
    }

    public function testIdempotencyKeyFormat(): void
    {
        $a = IdempotencyKey::generate();
        self::assertMatchesRegularExpression('/^idk_[0-9a-hjkmnp-tv-z]{26}$/', $a);
        self::assertNotSame($a, IdempotencyKey::generate());
    }
}
