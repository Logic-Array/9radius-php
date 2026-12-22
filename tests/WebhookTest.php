<?php

declare(strict_types=1);

namespace NineRadius\Tests;

use PHPUnit\Framework\TestCase;
use NineRadius\Tests\Fixtures\MemoryLogger;
use NineRadius\Webhook\CloudEvent;
use NineRadius\Webhook\Deduper;
use NineRadius\Webhook\InMemoryDeduper;
use NineRadius\Webhook\PdoDeduper;
use NineRadius\Webhook\WebhookException;
use NineRadius\Webhook\WebhookReceiver;
use NineRadius\Webhook\WebhookVerifier;

final class WebhookTest extends TestCase
{
    private static function requireSqlite(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite is not installed');
        }
    }

    private const KEY_NEW = '0123456789abcdef0123456789abcdef';
    private const KEY_OLD = 'fedcba9876543210fedcba9876543210';
    private const NOW = 1765880130;
    private const ID = 'evt_01jfq3x7k9e8r2m4t6v8w0y2z4';
    private const BODY = '{"specversion":"1.0","id":"evt_01jfq3x7k9e8r2m4t6v8w0y2z4","type":"subscriber.suspended","source":"radius-server/api","subject":"sub_1","time":"2026-12-16T10:15:30.123Z","tenantid":"ten_1","datacontenttype":"application/json","data":{"subscriber":{"id":"sub_1","username":"u1","external_id":"CUST-1042"},"previous_status":"active"}}';

    private static function secret(string $key): string
    {
        return 'whsec_' . base64_encode($key);
    }

    /** @param string|list<string> $secrets */
    private static function verifier($secrets): WebhookVerifier
    {
        return new WebhookVerifier($secrets, 300, static fn (): int => self::NOW);
    }

    /** @return array<string, string> */
    private static function headers(string $sig, int $ts = self::NOW, string $id = self::ID): array
    {
        return ['Webhook-Id' => $id, 'Webhook-Timestamp' => (string) $ts, 'Webhook-Signature' => $sig];
    }

    public function testReferenceVector(): void
    {
        // Same vector as the Go SDK test, computed independently with Python's hmac module.
        self::assertSame('v1,Q5nZ7DiOGwijBBqvBVAK6c0zDr2JLkXI7TaV4f+Q2vY=', WebhookVerifier::sign('secret', 'msg_1', 1700000000, '{"a":1}'));
    }

    public function testVerifyAcceptsValidAndRotatedSignatures(): void
    {
        $good = WebhookVerifier::sign(self::KEY_NEW, self::ID, self::NOW, self::BODY);
        self::verifier(self::secret(self::KEY_NEW))->verify(self::headers($good), self::BODY);

        $rotated = $good . ' ' . WebhookVerifier::sign(self::KEY_OLD, self::ID, self::NOW, self::BODY);
        self::verifier(self::secret(self::KEY_OLD))->verify(self::headers($rotated), self::BODY);
        self::verifier([self::secret(self::KEY_NEW), self::secret(self::KEY_OLD)])
            ->verify(self::headers(WebhookVerifier::sign(self::KEY_OLD, self::ID, self::NOW, self::BODY)), self::BODY);

        // Header arrays as frameworks give them (Laravel/Symfony: lower-case => list).
        self::verifier(self::secret(self::KEY_NEW))->verify(['webhook-id' => [self::ID], 'webhook-timestamp' => [(string) self::NOW], 'webhook-signature' => [$good]], self::BODY);

        $within = self::NOW - 299;
        self::verifier(self::secret(self::KEY_NEW))->verify(self::headers(WebhookVerifier::sign(self::KEY_NEW, self::ID, $within, self::BODY), $within), self::BODY);
        $this->addToAssertionCount(5);
    }

    /** @return iterable<string, array{array<string, string>, string, int}> */
    public static function invalid(): iterable
    {
        $good = WebhookVerifier::sign(self::KEY_NEW, self::ID, self::NOW, self::BODY);
        yield 'tampered body' => [self::headers($good), self::BODY . ' ', WebhookException::NO_MATCHING_SIGNATURE];
        yield 'other id' => [self::headers($good, self::NOW, 'evt_other'), self::BODY, WebhookException::NO_MATCHING_SIGNATURE];
        yield 'wrong secret' => [self::headers(WebhookVerifier::sign(self::KEY_OLD, self::ID, self::NOW, self::BODY)), self::BODY, WebhookException::NO_MATCHING_SIGNATURE];
        yield 'too old' => [self::headers(WebhookVerifier::sign(self::KEY_NEW, self::ID, self::NOW - 301, self::BODY), self::NOW - 301), self::BODY, WebhookException::TIMESTAMP_OUT_OF_TOLERANCE];
        yield 'too far ahead' => [self::headers(WebhookVerifier::sign(self::KEY_NEW, self::ID, self::NOW + 301, self::BODY), self::NOW + 301), self::BODY, WebhookException::TIMESTAMP_OUT_OF_TOLERANCE];
        yield 'bad timestamp' => [['Webhook-Id' => self::ID, 'Webhook-Timestamp' => '12x', 'Webhook-Signature' => $good], self::BODY, WebhookException::INVALID_TIMESTAMP];
        yield 'missing signature' => [['Webhook-Id' => self::ID, 'Webhook-Timestamp' => (string) self::NOW], self::BODY, WebhookException::MISSING_HEADERS];
        yield 'wrong version' => [self::headers(str_replace('v1,', 'v2,', $good)), self::BODY, WebhookException::NO_MATCHING_SIGNATURE];
        yield 'truncated' => [self::headers((string) substr($good, 0, -4)), self::BODY, WebhookException::NO_MATCHING_SIGNATURE];
    }

    /**
     * @param array<string, string> $headers
     *
     * @dataProvider invalid
     */
    public function testVerifyRejects(array $headers, string $body, int $code): void
    {
        $this->expectException(WebhookException::class);
        $this->expectExceptionCode($code);
        self::verifier(self::secret(self::KEY_NEW))->verify($headers, $body);
    }

    public function testBadSecrets(): void
    {
        foreach (['nope', 'whsec_!!!', 'whsec_'] as $bad) {
            try {
                new WebhookVerifier($bad);
                self::fail('accepted ' . $bad);
            } catch (WebhookException $e) {
                self::assertSame(WebhookException::BAD_SECRET, $e->getCode());
            }
        }
        $this->expectException(WebhookException::class);
        new WebhookVerifier([]);
    }

    public function testParseEvent(): void
    {
        $e = CloudEvent::parse(self::BODY);
        self::assertSame('subscriber.suspended', $e->type);
        self::assertSame('ten_1', $e->tenantId);
        self::assertSame('sub_1', $e->subject);
        self::assertSame('2026-12-16', ($e->time !== null ? $e->time->format('Y-m-d') : null));
        self::assertSame('CUST-1042', $e->subscriber()['external_id'] ?? null);
        self::assertSame('active', $e->data['previous_status']);
        foreach (['{', '{"specversion":"0.3","id":"a","type":"t","source":"s"}', '{"specversion":"1.0","type":"t","source":"s"}'] as $bad) {
            try {
                CloudEvent::parse($bad);
                self::fail('accepted ' . $bad);
            } catch (WebhookException $ex) {
                self::assertSame(WebhookException::BAD_EVENT, $ex->getCode());
            }
        }
    }

    /** @var list<array{\PDO, string}> server tables to drop after the class */
    private static array $dedupeTables = [];

    /**
     * Memory and SQLite always; PostgreSQL and MySQL with the same environment
     * variables as OutboxTest (RS_SDK_TEST_PG_PDO, RS_SDK_TEST_MYSQL_PDO,
     * RS_SDK_TEST_MYSQL_USER, RS_SDK_TEST_MYSQL_PASSWORD).
     *
     * @return iterable<string, array{string}>
     */
    public static function dedupers(): iterable
    {
        yield 'memory' => ['memory'];
        yield from self::pdoDedupers();
    }

    /** @return iterable<string, array{string}> */
    public static function pdoDedupers(): iterable
    {
        yield 'pdo' => ['pdo'];
        if (getenv('RS_SDK_TEST_PG_PDO')) {
            yield 'pgsql' => ['pgsql'];
        }
        if (getenv('RS_SDK_TEST_MYSQL_PDO')) {
            yield 'mysql' => ['mysql'];
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$dedupeTables as [$pdo, $table]) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $table);
        }
        self::$dedupeTables = [];
    }

    private static function deduper(string $kind): Deduper
    {
        if ($kind === 'memory') {
            return new InMemoryDeduper();
        }
        if ($kind === 'pgsql' || $kind === 'mysql') {
            if ($kind === 'mysql') {
                $user = getenv('RS_SDK_TEST_MYSQL_USER');
                $pass = getenv('RS_SDK_TEST_MYSQL_PASSWORD');
                $pdo = new \PDO((string) getenv('RS_SDK_TEST_MYSQL_PDO'), $user !== false ? $user : 'root', $pass !== false ? $pass : '');
            } else {
                $pdo = new \PDO((string) getenv('RS_SDK_TEST_PG_PDO'));
            }
            $table = 'whd_php_' . bin2hex(random_bytes(4));
            self::$dedupeTables[] = [$pdo, $table];
            $d = new PdoDeduper($pdo, $table);
            $d->migrate();
            $d->migrate(); // idempotent

            return $d;
        }
        self::requireSqlite();
        $d = new PdoDeduper(new \PDO('sqlite::memory:'));
        $d->migrate();

        return $d;
    }

    /** @dataProvider dedupers */
    public function testReceiverDedupesAndAsksForRetryOnFailure(string $kind): void
    {
        $calls = 0;
        $fail = true;
        $logger = new MemoryLogger();
        $rx = new WebhookReceiver(self::verifier(self::secret(self::KEY_NEW)), self::deduper($kind), $logger);
        $handler = static function (CloudEvent $e) use (&$calls, &$fail): void {
            $calls++;
            if ($fail) {
                $fail = false;
                throw new \RuntimeException('db down');
            }
        };
        $good = self::headers(WebhookVerifier::sign(self::KEY_NEW, self::ID, self::NOW, self::BODY));
        self::assertSame(500, $rx->handle($good, self::BODY, $handler), 'failed handler: not marked seen');
        self::assertSame(204, $rx->handle($good, self::BODY, $handler));
        self::assertSame(204, $rx->handle($good, self::BODY, $handler), 'duplicate acknowledged');
        self::assertSame(2, $calls);
        self::assertSame(401, $rx->handle(self::headers('v1,AAAA'), self::BODY, $handler));
        $bad = '{"specversion":"1.0"}';
        self::assertSame(400, $rx->handle(self::headers(WebhookVerifier::sign(self::KEY_NEW, self::ID, self::NOW, $bad)), $bad, $handler));
        self::assertSame(['webhook: handler failed'], $logger->messages('error'));
    }

    public function testInMemoryBoundAndPdoPurge(): void
    {
        $m = new InMemoryDeduper(2);
        foreach (['a', 'b', 'c'] as $id) {
            $m->markSeen($id);
        }
        self::assertFalse($m->seen('a'));
        self::assertTrue($m->seen('c'));

        self::requireSqlite();
        $p = new PdoDeduper(new \PDO('sqlite::memory:'));
        $p->migrate();
        $p->markSeen('evt_1');
        $p->markSeen('evt_1');
        self::assertTrue($p->seen('evt_1'));
        self::assertSame(1, $p->purge(new \DateTimeImmutable('+1 minute')));
        self::assertFalse($p->seen('evt_1'));
    }

    /** @dataProvider pdoDedupers */
    public function testPdoDeduperInsertIfAbsentAndPurge(string $kind): void
    {
        $p = self::deduper($kind);
        self::assertInstanceOf(PdoDeduper::class, $p);
        self::assertFalse($p->seen('evt_x'));
        $p->markSeen('evt_x');
        $p->markSeen('evt_x'); // duplicate delivery: no error
        self::assertTrue($p->seen('evt_x'));
        self::assertSame(1, $p->purge(new \DateTimeImmutable('+1 minute')));
        self::assertFalse($p->seen('evt_x'));
    }
}
