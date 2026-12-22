<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Log\LoggerInterface;
use NineRadius\Http\RetryEvent;
use NineRadius\Http\RetryPolicy;
use NineRadius\RadiusClient;

final class TestClient
{
    public FakeHttpClient $http;
    /** @var list<RetryEvent> */
    public array $events = [];
    public RecordingSleeper $sleeper;
    public RadiusClient $client;

    public function __construct(
        FakeHttpClient $http,
        ?RetryPolicy $policy = null,
        bool $autoKey = true,
        ?LoggerInterface $logger = null,
        ?string $tenant = null
    ) {
        $this->http = $http;
        $f = new Psr17Factory();
        $this->sleeper = new RecordingSleeper();
        $this->client = RadiusClient::create('https://radius.test/v1', 'rsk_test_abc', $http, $f, $f, [
            'retryPolicy' => $policy,
            'logger' => $logger,
            'tenantId' => $tenant,
            'userAgent' => 'erp/1',
            'autoIdempotencyKey' => $autoKey,
            'sleeper' => $this->sleeper,
            'onRetry' => function (RetryEvent $e): void {
                $this->events[] = $e;
            },
            'jitter' => static fn (int $max): int => $max, // deterministic: the ceiling
        ]);
    }
}
