<?php

declare(strict_types=1);

namespace NineRadius\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use NineRadius\Exception\ApiException;
use NineRadius\Exception\TransportException;
use NineRadius\Http\RetryPolicy;
use NineRadius\Outbox\ClientExecutor;
use NineRadius\Outbox\Executor;
use NineRadius\Outbox\OutboxEntry;
use NineRadius\Outbox\OutboxException;
use NineRadius\Outbox\OutboxWorker;
use NineRadius\Outbox\PdoOutboxStore;
use NineRadius\Tests\Fixtures\FakeClock;
use NineRadius\Tests\Fixtures\FakeHttpClient;
use NineRadius\Tests\Fixtures\MemoryLogger;
use NineRadius\Tests\Fixtures\NetworkError;
use NineRadius\Tests\Fixtures\RecordingSleeper;
use NineRadius\Tests\Fixtures\TestClient;

final class OutboxTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite is not installed');
        }
    }

    /** @var array<string, list<string>> tables created per server driver, dropped after the class */
    private static array $tables = [];

    /**
     * SQLite always; PostgreSQL when RS_SDK_TEST_PG_PDO is set (e.g.
     * "pgsql:host=127.0.0.1;port=5432;dbname=x;user=y"); MySQL when
     * RS_SDK_TEST_MYSQL_PDO is set (e.g. "mysql:host=127.0.0.1;port=3306;dbname=x"),
     * with the user and password in RS_SDK_TEST_MYSQL_USER and RS_SDK_TEST_MYSQL_PASSWORD.
     *
     * @return iterable<string, array{string}>
     */
    public static function stores(): iterable
    {
        yield 'sqlite' => ['sqlite'];
        if (getenv('RS_SDK_TEST_PG_PDO')) {
            yield 'pgsql' => ['pgsql'];
        }
        if (getenv('RS_SDK_TEST_MYSQL_PDO')) {
            yield 'mysql' => ['mysql'];
        }
    }

    /** A new connection to the PostgreSQL or MySQL test database. */
    private static function serverPdo(string $kind): \PDO
    {
        if ($kind === 'mysql') {
            $user = getenv('RS_SDK_TEST_MYSQL_USER');
            $pass = getenv('RS_SDK_TEST_MYSQL_PASSWORD');

            return new \PDO((string) getenv('RS_SDK_TEST_MYSQL_PDO'), $user !== false ? $user : 'root', $pass !== false ? $pass : '');
        }

        return new \PDO((string) getenv('RS_SDK_TEST_PG_PDO'));
    }

    /** @param-out \PDO $pdo */
    private function store(string $kind, ?\PDO &$pdo = null): PdoOutboxStore
    {
        if ($kind === 'pgsql' || $kind === 'mysql') {
            $pdo = self::serverPdo($kind);
            $table = 'obx_php_' . bin2hex(random_bytes(4));
            self::$tables[$kind][] = $table;
        } else {
            $file = tempnam(sys_get_temp_dir(), 'obx');
            self::assertIsString($file);
            $pdo = new \PDO('sqlite:' . $file);
            $table = 'radius_outbox';
        }
        $s = new PdoOutboxStore($pdo, $table);
        $s->migrate();
        $s->migrate(); // idempotent

        return $s;
    }

    /** The table of the latest server store of $kind. */
    private static function lastTable(string $kind): string
    {
        $t = self::$tables[$kind] ?? [];
        self::assertNotEmpty($t);

        return $t[count($t) - 1];
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$tables as $kind => $tables) {
            $pdo = self::serverPdo($kind);
            foreach ($tables as $t) {
                $pdo->exec('DROP TABLE IF EXISTS ' . $t);
            }
        }
        self::$tables = [];
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function worker(PdoOutboxStore $s, Executor $x, FakeClock $clock, array $options = []): OutboxWorker
    {
        return OutboxWorker::create($s, $x, $options + ['clock' => $clock, 'sleeper' => new RecordingSleeper(), 'jitter' => static fn (int $max): int => $max]);
    }

    private static function statusOf(?OutboxEntry $e): ?string
    {
        return $e !== null ? $e->status : null;
    }

    private static function executor(callable $fn): Executor
    {
        return new class ($fn) implements Executor {
            /** @var \Closure(OutboxEntry): void */
            private \Closure $fn;

            public function __construct(callable $fn)
            {
                $this->fn = \Closure::fromCallable($fn);
            }

            public function execute(OutboxEntry $entry): void
            {
                ($this->fn)($entry);
            }
        };
    }

    /** @dataProvider stores */
    public function testEnqueueDedupesByKey(string $kind): void
    {
        $s = $this->store($kind);
        $a = OutboxEntry::create('POST', '/subscribers/ext:C1/actions/activate', ['reason' => 'paid'], 'pay-88231')->withLabel('activate C1');
        $s->enqueue($a);
        $b = OutboxEntry::create('POST', 'subscribers/ext:C1/actions/activate', null, 'pay-88231');
        $s->enqueue($b);
        self::assertGreaterThan(0, $a->id);
        self::assertSame($a->id, $b->id);
        self::assertSame(1, $s->count(OutboxEntry::PENDING));
        $got = $s->get($a->id);
        self::assertNotNull($got);
        self::assertSame('subscribers/ext:C1/actions/activate', $got->path);
        self::assertSame('{"reason":"paid"}', $got->body);
        self::assertSame('activate C1', $got->label);
        self::assertNull($s->get(999999));
    }

    /** @dataProvider stores */
    public function testDrainSendsStoredKeyAndCompletes(string $kind): void
    {
        $s = $this->store($kind);
        $http = FakeHttpClient::sequence(FakeHttpClient::subscriber());
        $t = new TestClient($http);
        $e = OutboxEntry::create('PATCH', 'subscribers/ext:CUST-1042', ['profile_id' => 'ext:P20'], 'chg-1');
        $s->enqueue($e);
        $done = [];
        $w = self::worker($s, new ClientExecutor($t->client), FakeClock::realNowPlus(), ['onSuccess' => static function (OutboxEntry $e) use (&$done): void {
            $done[] = $e->id;
        }]);
        self::assertSame(1, $w->runOnce());
        $r = $http->requests[0];
        self::assertSame('chg-1', $r->getHeaderLine('Idempotency-Key'));
        self::assertSame('application/merge-patch+json', $r->getHeaderLine('Content-Type'));
        self::assertSame('/v1/subscribers/ext:CUST-1042', $r->getUri()->getPath());
        self::assertSame('{"profile_id":"ext:P20"}', $http->bodies[0]);
        self::assertSame(OutboxEntry::DONE, self::statusOf($s->get($e->id)));
        self::assertSame([$e->id], $done);
        self::assertSame(0, $w->runOnce(), 'done entry not claimed again');
    }

    /** @dataProvider stores */
    public function testTemporaryFailureBacksOffThenDeadLetters(string $kind): void
    {
        $s = $this->store($kind);
        $calls = 0;
        $x = self::executor(static function () use (&$calls): void {
            $calls++;
            throw new ApiException(503, '', 'Service Unavailable', 'unavailable', null, 'req_9', [], null, '');
        });
        $e = OutboxEntry::create('POST', 'subscribers', ['username' => 'u']);
        $s->enqueue($e);
        $clock = FakeClock::realNowPlus();
        $delays = [];
        $dead = [];
        $logger = new MemoryLogger();
        $w = self::worker(
            $s,
            $x,
            $clock,
            [
                'logger' => $logger,
                'maxAttempts' => 4,
                'onRetry' => static function (OutboxEntry $e, \Throwable $err, int $next) use (&$delays, $clock): void {
                    $delays[] = $next - $clock->nowMs();
                },
                'onDead' => static function (OutboxEntry $e) use (&$dead): void {
                    $dead[] = $e;
                },
            ]
        );
        for ($i = 0; $i < 10; $i++) {
            $w->runOnce();
            $clock->advance(2 * 3600 * 1000);
        }
        self::assertSame(4, $calls);
        self::assertSame([1000, 2000, 4000], $delays, 'exponential backoff from 1 s');
        $got = $s->get($e->id);
        self::assertNotNull($got);
        self::assertSame(OutboxEntry::DEAD, $got->status);
        self::assertSame(4, $got->attempts);
        self::assertSame(503, $got->lastHttpStatus);
        self::assertSame('req_9', $got->lastRequestId);
        self::assertStringContainsString('503', $got->lastError);
        self::assertCount(1, $dead);
        self::assertCount(3, $logger->messages('warning'));
        self::assertSame(['outbox: entry moved to dead-letter'], $logger->messages('error'));

        // Replay: pending again, attempts reset, same key.
        $s->replay($e->id, $clock->nowMs());
        $got = $s->get($e->id);
        self::assertNotNull($got);
        self::assertSame(OutboxEntry::PENDING, $got->status);
        self::assertSame(0, $got->attempts);
        self::assertSame($e->idempotencyKey, $got->idempotencyKey);
        try {
            $s->replay($e->id, $clock->nowMs());
            self::fail('replay of a pending entry');
        } catch (OutboxException $ex) {
            self::assertStringContainsString('not dead', $ex->getMessage());
        }
        self::assertSame(1, count($s->list(OutboxEntry::PENDING)));
    }

    /** @dataProvider stores */
    public function testPermanentErrorDeadLettersAtOnce(string $kind): void
    {
        $s = $this->store($kind);
        $http = FakeHttpClient::sequence(FakeHttpClient::problem(422, 'validation_failed'));
        $t = new TestClient($http);
        $e = OutboxEntry::create('POST', 'subscribers', ['username' => '']);
        $s->enqueue($e);
        self::worker($s, new ClientExecutor($t->client), FakeClock::realNowPlus())->runOnce();
        $got = $s->get($e->id);
        self::assertNotNull($got);
        self::assertSame(OutboxEntry::DEAD, $got->status);
        self::assertSame(1, $got->attempts);
        self::assertSame(422, $got->lastHttpStatus);
        self::assertSame('req_test', $got->lastRequestId);
        self::assertSame([$e->id], array_map(static fn (OutboxEntry $d) => $d->id, $s->list(OutboxEntry::DEAD)));
    }

    public function testNonRadiusErrorDeadLettersAndMaxAge(): void
    {
        $s = $this->store('sqlite');
        $e = OutboxEntry::create('POST', 'x');
        $s->enqueue($e);
        self::worker($s, self::executor(static function () {
            throw new \LogicException('bug');
        }), FakeClock::realNowPlus())->runOnce();
        self::assertSame(OutboxEntry::DEAD, self::statusOf($s->get($e->id)));

        $old = OutboxEntry::create('DELETE', 'subscribers/ext:C9');
        $s->enqueue($old);
        $clock = FakeClock::realNowPlus(25 * 3600 * 1000);
        self::worker($s, self::executor(static function (OutboxEntry $e) {
            throw new TransportException('connection refused');
        }), $clock)->runOnce();
        self::assertSame(OutboxEntry::DEAD, self::statusOf($s->get($old->id)));
    }

    public function testRetryAfterRaisesDelay(): void
    {
        $s = $this->store('sqlite');
        $s->enqueue(OutboxEntry::create('POST', 'x'));
        $clock = FakeClock::realNowPlus();
        $delay = 0;
        self::worker(
            $s,
            self::executor(static function () {
                throw new ApiException(429, '', 'Too Many Requests', 'rate_limited', null, null, [], 90.0, '');
            }),
            $clock,
            ['onRetry' => static function (OutboxEntry $e, \Throwable $err, int $next) use (&$delay, $clock): void {
                $delay = $next - $clock->nowMs();
            }]
        )->runOnce();
        self::assertSame(90000, $delay);
    }

    /** @dataProvider stores */
    public function testOrderingKeySerialises(string $kind): void
    {
        $s = $this->store($kind);
        $order = [];
        $fail = true;
        $x = self::executor(static function (OutboxEntry $e) use (&$order, &$fail): void {
            $order[] = $e->label;
            if ($e->label === 'activate' && $fail) {
                $fail = false;
                throw new TransportException('timeout');
            }
        });
        foreach (['activate', 'suspend'] as $l) {
            $s->enqueue(OutboxEntry::create('POST', 'subscribers/ext:C1/actions/' . $l)->withOrderingKey('sub:C1')->withLabel($l));
        }
        $s->enqueue(OutboxEntry::create('POST', 'subscribers/ext:C2/actions/activate')->withOrderingKey('sub:C2')->withLabel('other'));
        $clock = FakeClock::realNowPlus();
        $w = self::worker($s, $x, $clock);
        $w->runOnce();
        $clock->advance(60_000);
        $w->runOnce();
        $w->runOnce();
        self::assertSame(['activate', 'other', 'activate', 'suspend'], $order);
    }

    /** @dataProvider stores */
    public function testLeaseAndTwoWorkersNeverShareAnEntry(string $kind): void
    {
        $pdo = null;
        $s = $this->store($kind, $pdo);
        for ($i = 0; $i < 20; $i++) {
            $s->enqueue(OutboxEntry::create('POST', 'subscribers/ext:C' . $i . '/actions/activate'));
        }
        $now = (int) floor(microtime(true) * 1000) + 1000;
        self::assertCount(5, $s->claimDue($now, 5, 60_000));
        self::assertCount(15, $s->claimDue($now, 100, 60_000), 'leased entries are not handed out again');
        self::assertCount(20, $s->claimDue($now + 120_000, 100, 60_000), 'they come back after the lease');

        // A second store on another connection to the same table.
        self::assertNotNull($pdo);
        $other = $kind === 'sqlite'
            ? new PdoOutboxStore(new \PDO('sqlite:' . $this->sqliteFile($pdo)))
            : new PdoOutboxStore(self::serverPdo($kind), self::lastTable($kind));
        $t = $now + 600_000;
        $a = $s->claimDue($t, 12, 60_000);
        $b = $other->claimDue($t, 100, 60_000);
        $ids = array_merge(array_map(static fn ($e) => $e->id, $a), array_map(static fn ($e) => $e->id, $b));
        self::assertCount(20, $ids);
        self::assertCount(20, array_unique($ids));
    }

    private function sqliteFile(\PDO $pdo): string
    {
        $rows = $pdo->query('PRAGMA database_list');
        self::assertNotFalse($rows);
        $all = $rows->fetchAll(\PDO::FETCH_ASSOC);
        self::assertIsArray($all);
        foreach ($all as $r) {
            if (is_array($r) && ($r['name'] ?? '') === 'main' && is_string($r['file'] ?? null)) {
                return $r['file'];
            }
        }
        self::fail('no sqlite file');
    }

    public function testExactlyOnceEffectAcrossLostResponseAndCrash(): void
    {
        $s = $this->store('sqlite');
        $applied = [];
        $requests = 0;
        $http = new FakeHttpClient(static function (RequestInterface $r) use (&$applied, &$requests) {
            $requests++;
            $key = $r->getHeaderLine('Idempotency-Key');
            $replay = isset($applied[$key]);
            $applied[$key] = ($applied[$key] ?? 0) + ($replay ? 0 : 1);
            if ($requests === 1) {
                throw new NetworkError($r, 'response lost'); // applied, but the client never hears back
            }

            return FakeHttpClient::subscriber(200, $replay ? ['Idempotent-Replayed' => 'true'] : []);
        });
        $t = new TestClient($http, RetryPolicy::none()); // only the outbox recovers
        $e = OutboxEntry::create('POST', 'subscribers/ext:CUST-1042/actions/activate', ['reason' => 'payment pay-88231'], 'pay-88231');
        $s->enqueue($e);
        $clock = FakeClock::realNowPlus();
        $w = self::worker($s, new ClientExecutor($t->client), $clock);

        $w->runOnce();
        self::assertSame(OutboxEntry::PENDING, self::statusOf($s->get($e->id)));
        // Worker crash after claiming: the lease expires, the entry comes back.
        $clock->advance(3_600_000);
        self::assertCount(1, $s->claimDue($clock->nowMs(), 10, 60_000));
        $clock->advance(120_000);
        $w->runOnce();
        $final = $s->get($e->id);
        self::assertNotNull($final);
        self::assertSame(OutboxEntry::DONE, $final->status);
        self::assertSame(['pay-88231' => 1], $applied);
        self::assertSame(2, $requests);
    }

    /** @dataProvider stores */
    public function testEnqueueInsideCallerTransaction(string $kind): void
    {
        $pdo = null;
        $s = $this->store($kind, $pdo);
        self::assertNotNull($pdo);
        $pdo->beginTransaction();
        $s->enqueue(OutboxEntry::create('POST', 'x'));
        $pdo->rollBack();
        self::assertSame(0, $s->count(OutboxEntry::PENDING));
        $pdo->beginTransaction();
        $s->enqueue(OutboxEntry::create('POST', 'x'));
        $pdo->commit();
        self::assertSame(1, $s->count(OutboxEntry::PENDING));
    }

    /** @dataProvider stores */
    public function testBinaryBodyRoundTrips(string $kind): void
    {
        $s = $this->store($kind);
        $bin = "\x00\xff\xfe\x80{\x00";
        $e = new OutboxEntry('PUT', 'x', $bin, 'bin-1', 'application/octet-stream');
        $s->enqueue($e);
        $got = $s->get($e->id);
        self::assertNotNull($got);
        self::assertSame($bin, $got->body);
        $s->enqueue($n = OutboxEntry::create('POST', 'y'));
        $got = $s->get($n->id);
        self::assertNotNull($got);
        self::assertNull($got->body);
    }

    public function testRunLoopStopsAndPurge(): void
    {
        $s = $this->store('sqlite');
        $s->enqueue(OutboxEntry::create('POST', 'x'));
        $sent = 0;
        $loops = 0;
        $sleeper = new RecordingSleeper();
        $w = new OutboxWorker($s, self::executor(static function () use (&$sent): void {
            $sent++;
        }), null, 25, 86400, 1.0, 3600.0, 50, 120, 1.0, null, null, null, null, $sleeper);
        $w->run(static function () use (&$loops): bool {
            return ++$loops > 3;
        });
        self::assertSame(1, $sent);
        self::assertCount(3, $sleeper->sleeps);
        self::assertSame(1, $s->purgeDone((int) floor(microtime(true) * 1000) + 1000));
    }

    public function testValidation(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);
        try {
            new PdoOutboxStore($pdo);
            self::fail('silent PDO accepted');
        } catch (\InvalidArgumentException $exception) {
        }
        try {
            new PdoOutboxStore(new \PDO('sqlite::memory:'), 'bad;name');
            self::fail('bad table accepted');
        } catch (\InvalidArgumentException $exception) {
        }
        self::assertStringContainsString('BIGSERIAL', PdoOutboxStore::schema('pgsql'));
        self::assertStringContainsString('AUTO_INCREMENT', PdoOutboxStore::schema('mysql'));
        $this->expectException(OutboxException::class);
        $this->store('sqlite')->enqueue(new OutboxEntry('', 'x'));
    }
}
