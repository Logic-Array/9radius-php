# 9radius PHP SDK

```
composer require logicarray/9radius
```

Framework-agnostic: any PSR-18 HTTP client with PSR-17 factories, and PSR-3 logging.
Works in Laravel, Symfony and plain PHP. For Laravel there is a ready package:
[`logicarray/9radius-laravel`](../laravel/README.md).

## Supported versions

| PHP | Status |
|---|---|
| 8.4, 8.3, 8.2 | supported (tested locally on 8.4 and 8.3) |
| 8.1, 8.0 | supported (CI matrix) |
| 7.4 | supported (CI matrix; checked statically with phpstan `phpVersion` 7.4 and PHPCompatibility) |

PHP 7.4 (end of life November 2022) and 8.0 (November 2023) no longer get security fixes from the
PHP project. They are supported so that older ERPs can integrate, but **upgrading to PHP 8.2+ is
strongly recommended**. The SDK code uses no PHP 8-only syntax; on PHP 7.4, where named arguments
do not exist, use the option-array factories `RadiusClient::create(...)` and
`OutboxWorker::create(...)` shown below.

| Namespace | What |
|---|---|
| `NineRadius\RadiusClient` | Client: auth, retries, idempotency keys, typed errors |
| `NineRadius\Resource\*` | `subscribers()`, `sessions()`, `profiles()`, `nas()`, `ipPools()`, `serviceClasses()`, `tenants()`, `usage()`, `webhooks()`, `licence()`, `events()`; `request()` for any other endpoint |
| `NineRadius\Model\*` | Typed results (`Subscriber`, `Session`, `Profile`, `Nas`, `IpPool`, `ServiceClass`, `Tenant`, `Boost`, `AuthLogEntry`, `Webhook`, `WebhookDelivery`, `UsageSummary`, `TopUser`, `LicenceStatus`, `UsagePoint`, `CoaRequest`, `Page`); every model keeps the full object in `$raw` |
| `NineRadius\Outbox\*` | Durable outbox: failing mutations are stored, retried later, then dead-lettered; nothing is lost |
| `NineRadius\Webhook\*` | Signature verification, CloudEvents parsing, dedupe |

## Quickstart

```php
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Psr7\HttpFactory;
use NineRadius\RadiusClient;
use NineRadius\Http\RequestOptions;

$f = new HttpFactory();
$rs = RadiusClient::create(
    'https://radius.example.com/v1',
    getenv('RS_API_KEY'),                       // rsk_live_…
    new Guzzle(['timeout' => 10, 'connect_timeout' => 3]),
    $f, $f,
    [
        'logger' => $logger,                    // any PSR-3 logger
        'userAgent' => 'my-erp/2.3',
    ]
);
// On PHP 8 the constructor with named arguments works too:
// new RadiusClient($url, $key, $http, $f, $f, logger: $logger, userAgent: 'my-erp/2.3');

$id = RadiusClient::extId('CUST-1042');         // "ext:CUST-1042": address subscribers by the ERP's id

// Create a subscriber keyed by the ERP id.
$sub = $rs->subscribers()->create([
    'username' => 'cust1042', 'password' => 's3cret',
    'profile_id' => RadiusClient::extId('PKG-20M'), 'external_id' => 'CUST-1042',
], RequestOptions::idempotencyKey('create-CUST-1042'));

// Change package (JSON Merge Patch; live sessions are updated by CoA).
$sub = $rs->subscribers()->changeProfile($id, RadiusClient::extId('PKG-40M'));

// Any field: send only what changes; null clears a field.
$sub = $rs->subscribers()->update($id, ['simultaneous_use' => 2, 'static_ipv4' => null]);

// Suspend / activate / renew.
$rs->subscribers()->suspend($id, 'unpaid invoice INV-77');
$rs->subscribers()->renew($id, new DateTimeImmutable('2027-01-31'), 'paid');

// CoA disconnect: asynchronous, returns coa_… ids (outcome: sessions()->coaRequest() or coa.* events).
$coaIds = $rs->subscribers()->disconnect($id);

// Usage per day.
foreach ($rs->subscribers()->usage($id, new DateTimeImmutable('first day of this month'), new DateTimeImmutable('today')) as $p) {
    echo $p->period, ' ', $p->bytesIn + $p->bytesOut, PHP_EOL;
}

// Every subscriber changed since the last sync (pagination handled, lazy).
foreach ($rs->subscribers()->all(['updated_since' => $since, 'include_deleted' => true]) as $s) { … }
```

## Other resources

```php
use NineRadius\Model\FramedRoute;
use NineRadius\Resource\{SubscribersApi, UsageApi};

// Profiles (packages), incl. FUP tiers, schedules and per-service-class rates.
$p = $rs->profiles()->get(RadiusClient::extId('PKG-20M'));
$rs->profiles()->update($p->id, ['name' => '20 Mbps'], RequestOptions::ifMatch($p->etag));
$rs->profiles()->replaceFupTiers($p->id, [['threshold_bytes' => 100 * 1024 ** 3, 'bandwidth' => ['down_kbps' => 5000, 'up_kbps' => 5000]]]);
$rs->profiles()->replaceServiceRates($p->id, [['service_class_id' => 'bdix', 'bandwidth' => ['down_kbps' => 100000, 'up_kbps' => 100000]]]);
$queued = $rs->profiles()->reapply($p->id);   // push to live sessions

// NAS: create, probe, and the config to paste on the router.
$nas = $rs->nas()->create(['name' => 'core-1', 'vendor' => 'mikrotik', 'source' => '10.0.0.1', 'secret' => $secret]);
$probe = $rs->nas()->test($nas->id);
$snippet = $rs->nas()->configSnippet($nas->id, null, 'routeros7')['text'];

// Boosts, auth log, session history ("who had this IP at that time").
$rs->subscribers()->createBoost($id, ['bandwidth' => ['down_kbps' => 50000, 'up_kbps' => 50000], 'duration_s' => 3600]);
foreach ($rs->subscribers()->allAuthLog($id, ['result' => 'reject']) as $a) { echo $a->reasonCode; }
foreach ($rs->sessions()->allHistory(['ip' => '100.64.1.9', 'at' => '2026-12-10T09:30:00Z']) as $s) { … }

// Usage reports.
$summary = $rs->usage()->summary(UsageApi::GROUP_BY_PROFILE, $from, $to);  // ->groups, ->totalBytesIn, ->activeSubscribers
$top = $rs->usage()->top($from, $to, 20);                                    // list<TopUser>

// Webhook endpoints (the secret is returned only by create and rotateSecret).
$hook = $rs->webhooks()->create(['url' => 'https://erp.example/hooks/radius', 'event_types' => ['session.*', 'quota.*']]);
store_secret($hook->secret);
$rs->webhooks()->replayDead($hook->id);

// IP pools, service classes, tenants (platform keys), licence.
$rs->ipPools()->usage('ipp_…');            // ['size' => …, 'used' => …, 'static' => …]
foreach ($rs->ipPools()->allAllocations('ipp_…', ['state' => 'leased']) as $a) { echo $a->ip, ' ', $a->username; }
$rs->licence()->status()->daysLeft;

// Line lock (DHCP option 82 circuit / remote id, port, NAS).
$rs->subscribers()->learnLine($id);                         // bind the line of the next login
$rs->subscribers()->bindLastSeenLine($id);                  // or bind the line of the last login now
$rs->subscribers()->setLineBinding($id, SubscribersApi::LINE_LOCK_NOTIFY, ['circuit_id' => 'eth0/1/2']);
$rs->subscribers()->clearLineBinding($id);
$seen = $rs->subscribers()->lastSeenLine($id);              // ?LineSeen

// Routed subnets behind the session address (Framed-Route); an overlap is a 409.
$rs->subscribers()->setFramedRoutes($id, [new FramedRoute('203.0.113.8/29')]);

// Boost history; end one only if unchanged.
foreach ($rs->subscribers()->allBoosts($id, ['state' => 'active']) as $b) {
    $rs->subscribers()->endBoost($id, $b->id, RequestOptions::ifMatch(RadiusClient::versionEtag((int) $b->version)));
}

// Hotspot vouchers.
$batch = $rs->vouchers()->createBatch(['name' => 'Eid', 'quantity' => 100, 'profile_id' => 'prf_…'], RequestOptions::idempotencyKey('order-77'));
$csv = $rs->vouchers()->exportBatchCsv($batch->id, ['unused']);

// Log export targets (syslog / http) and regulator reports.
$rs->logExports()->create(['name' => 'siem', 'transport' => 'tls', 'host' => 'siem.example', 'format' => 'rfc5424', 'events' => ['auth.accept']]);
$report = $rs->regulatorReports()->create(['preset' => '…', 'from' => '…', 'to' => '…', 'reason' => 'monthly filing']);
// … poll $rs->regulatorReports()->get($report->id)->isDone() …
$file = $rs->regulatorReports()->download($report->id, 'monthly filing for 2026-11');   // ->content, ->sha256, ->fileName

// Usage in a given time zone, and list totals.
$top = $rs->usage()->top($from, $to, 20, null, 'Asia/Dhaka');
$page = $rs->subscribers()->list(['count' => true]);       // $page->total, $page->totalExact
```

All of these go through the same retry layer (Idempotency-Key on every mutation, reused across
retries) and accept `RequestOptions` (`ifMatch`, `idempotencyKey`, time budget).

Other endpoints: `$rs->request('POST', 'profiles/ext:PKG-20M/actions/reapply')` returns an
`ApiResponse` (`status`, `json()`, `etag()`, `requestId()`, `replayed()`) with the same retries.

## Errors

| Exception | When |
|---|---|
| `Exception\ApiException` | Non-2xx: `status`, `type`, `title`, `problemCode`, `detail`, `errors` (field errors), `requestId`, `retryAfterSeconds`. Decide on `problemCode` (constants on the class), never on the text. Log `requestId`. |
| `Exception\TransportException` | No response after all retries (connection, DNS, TLS, timeout) |
| both | `isTemporary()`: worth retrying later (the outbox uses this) |

```php
try { … } catch (ApiException $e) {
    if ($e->problemCode === ApiException::VALIDATION_FAILED) { … $e->errors … }
}
```

## Reliability

**Retries (automatic).** Retried: network errors, 408, 429, every 5xx except 501, and
`409 idempotency_in_progress`. Other 4xx are thrown at once. Exponential backoff with full jitter
(`sleep = random(0, min(30 s, 0.5 s·2ⁿ))`); `Retry-After` replaces it. Defaults: 5 attempts,
120 s in total: `new RetryPolicy(maxAttempts, baseDelay, maxDelay, maxElapsed)`. Per call:
`(new RequestOptions())->withTimeBudget(5.0)->withMaxAttempts(2)`. PSR-18 has no per-request timeout: set
`timeout` / `connect_timeout` on your HTTP client.

**Idempotency keys (automatic).** Every POST/PATCH/PUT/DELETE gets an `Idempotency-Key`
(`idk_…`), generated once per call and reused on every retry, so the server applies the change at
most once. POST/PATCH are retried only when they carry a key. To make a repeat after a crash
harmless too, derive the key from the ERP operation: `RequestOptions::idempotencyKey('pay-88231')`.

**Logging and hooks.** With a PSR-3 logger: `warning` for every retry and every rejected (4xx)
request, `error` for the final failure, with method, URL, status, request id and idempotency key.
The `onRetry` option (`fn (RetryEvent $e) => …`) feeds metrics.

**ETag / If-Match.** `Subscriber::$etag` (`"v<version>"`); send it with
`RequestOptions::ifMatch($sub->etag)` and a concurrent change answers 412.
`subscribers()->modify($id, fn (Subscriber $s) => [...patch])` does read → patch with If-Match →
re-read on 412 for you.

## Outbox: nothing is lost

Write the mutation to the outbox in the same DB transaction as the ERP change; a worker delivers it.

```php
use NineRadius\Outbox\{OutboxEntry, PdoOutboxStore, OutboxWorker, ClientExecutor};

$store = new PdoOutboxStore(DB::connection()->getPdo());   // pgsql, mysql or sqlite; ERRMODE_EXCEPTION
$store->migrate();                                           // or use resources/schema/*.sql in a migration

DB::transaction(function () use ($store, $payment) {
    // … ERP stores the payment …
    $store->enqueue(
        OutboxEntry::create('POST', 'subscribers/ext:CUST-1042/actions/activate', ['reason' => 'payment'], 'pay-' . $payment->id)
            ->withOrderingKey('sub:CUST-1042')     // one customer's changes go out in order
            ->withLabel('activate CUST-1042')      // for the dead-letter screen
    );
});

$worker = OutboxWorker::create($store, new ClientExecutor($rs), [
    'logger' => $logger,
    'onDead' => function (OutboxEntry $e, Throwable $err) { /* alert a human */ },
]);
$worker->runOnce();          // from the scheduler every minute, or
$worker->run();              // as a long-running process (supervisor)
```

- Temporary failures are retried with backoff from 1 s up to 1 h (full jitter, `Retry-After`
  respected). After `maxAttempts` (25) or `maxAgeSeconds` (24 h) the entry becomes **dead**;
  permanent errors (validation, not found, conflict, 412) go dead at once.
- Dead entries stay: `$store->list(OutboxEntry::DEAD)`, `$store->replay($id, $nowMs)`.
  `$store->count(...)` feeds the `connector_outbox_pending` / `connector_dead_letters` metrics.
- **Exactly-once effect:** the key is stored with the entry and sent on every attempt. A lost
  response or a worker crash (the claim is a lease; the entry comes back after `leaseSeconds`) is
  answered from the server's idempotency store. Several workers may run; a compare-and-set claim
  gives each entry to one of them.
- The table is the same one the Go SDK uses, so workers in either language can share it.
- Pair it with reconciliation (`subscribers()->all(['updated_since' => …])`).

## Webhooks

```php
use NineRadius\Webhook\{WebhookVerifier, WebhookReceiver, PdoDeduper, CloudEvent};

$dedupe = new PdoDeduper(DB::connection()->getPdo());   // $dedupe->migrate() once
$receiver = new WebhookReceiver(new WebhookVerifier(env('RS_WEBHOOK_SECRET')), $dedupe, $logger);

// Laravel route (exclude it from CSRF):
Route::post('/hooks/radius', fn (Request $r) => response('', $receiver->handle(
    $r->headers->all(), $r->getContent(),
    function (CloudEvent $e) {
        if ($e->type === 'subscriber.suspended') {
            // … $e->subscriber()['external_id'] …
        }
        // throw to answer 500: 9radius retries the delivery
    }
)));
```

The signature is `v1,<base64 HMAC-SHA256(key, id.timestamp.body)>` (Standard Webhooks; several
space-separated during secret rotation; pass both secrets as an array while switching).
Constant-time compare (`hash_equals`), timestamp tolerance ±5 min. Use the raw body. Events are
at-least-once: an id is marked seen only after your handler succeeds, so keep handlers idempotent.

## Why hand-written and not generated

The PHP layer is a thin hand-written typed layer over the main resources instead of generator output: generators for PHP pull in Guzzle or their own runtime, break the
"PSR-18 only" rule, and turn JSON Merge Patch into full-object PUTs. Anything not wrapped is reachable
through `request()`. When `spec/openapi.yaml` changes (`scripts/sync-spec.sh`), check the diff for
fields to add to `src/Model`.

## Tests

```
composer install
vendor/bin/phpunit                        # SQLite; add PostgreSQL with:
RS_SDK_TEST_PG_PDO="pgsql:host=127.0.0.1;port=5432;dbname=x;user=y" vendor/bin/phpunit
RS_SDK_TEST_MYSQL_PDO="mysql:host=127.0.0.1;port=3306;dbname=x" RS_SDK_TEST_MYSQL_USER=u RS_SDK_TEST_MYSQL_PASSWORD=p vendor/bin/phpunit   # MySQL 8
vendor/bin/phpstan analyse                # level 8, analysed for PHP 7.4-8.4
```
