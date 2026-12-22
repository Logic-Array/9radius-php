<?php

declare(strict_types=1);

namespace NineRadius;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use NineRadius\Http\ApiResponse;
use NineRadius\Http\RequestOptions;
use NineRadius\Http\RetryEvent;
use NineRadius\Http\RetryPolicy;
use NineRadius\Http\Transport;
use NineRadius\Resource\EventsApi;
use NineRadius\Resource\IpPoolsApi;
use NineRadius\Resource\LicenceApi;
use NineRadius\Resource\LogExportsApi;
use NineRadius\Resource\NasApi;
use NineRadius\Resource\ProfilesApi;
use NineRadius\Resource\RegulatorReportsApi;
use NineRadius\Resource\ServiceClassesApi;
use NineRadius\Resource\TenantsApi;
use NineRadius\Resource\UsageApi;
use NineRadius\Resource\VouchersApi;
use NineRadius\Resource\WebhooksApi;
use NineRadius\Resource\SessionsApi;
use NineRadius\Resource\SubscribersApi;
use NineRadius\Support\Options;
use NineRadius\Support\Sleeper;

/**
 * 9radius (Radius Server) API client. Framework-agnostic: bring any PSR-18 client and
 * PSR-17 factories (Guzzle, Symfony HttpClient + nyholm/psr7, …).
 *
 * Every call retries temporary failures (network, 408, 429, 5xx except 501)
 * with exponential backoff and full jitter, honours Retry-After, and sends an
 * Idempotency-Key on every mutation (generated once, reused on each retry).
 */
final class RadiusClient
{
    public const VERSION = '0.3.0';

    /**
     * @readonly
     */
    private Transport $transport;
    private ?SubscribersApi $subscribers = null;
    private ?SessionsApi $sessions = null;
    private ?EventsApi $events = null;
    private ?ProfilesApi $profiles = null;
    private ?NasApi $nas = null;
    private ?IpPoolsApi $ipPools = null;
    private ?ServiceClassesApi $serviceClasses = null;
    private ?TenantsApi $tenants = null;
    private ?UsageApi $usage = null;
    private ?WebhooksApi $webhooks = null;
    private ?LicenceApi $licence = null;
    private ?VouchersApi $vouchers = null;
    private ?LogExportsApi $logExports = null;
    private ?RegulatorReportsApi $regulatorReports = null;

    /**
     * @param string                       $baseUrl e.g. https://radius.example.com/v1
     * @param string                       $apiKey  rsk_live_… or rsk_test_…
     * @param ?callable(RetryEvent): void  $onRetry hook for every failed attempt (metrics, alerts)
     * @param ?callable(int): int          $jitter  test hook: random integer in [0, $max] milliseconds
     */
    public function __construct(
        string $baseUrl,
        string $apiKey,
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        ?RetryPolicy $retryPolicy = null,
        ?LoggerInterface $logger = null,
        ?string $tenantId = null,
        ?string $userAgent = null,
        bool $autoIdempotencyKey = true,
        ?Sleeper $sleeper = null,
        ?callable $onRetry = null,
        ?callable $jitter = null
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('radius: empty API key');
        }
        $parts = parse_url($baseUrl);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new \InvalidArgumentException(sprintf('radius: invalid base URL "%s"', $baseUrl));
        }
        $ua = '9radius-sdk-php/' . self::VERSION;
        if ($userAgent !== null && $userAgent !== '') {
            $ua = $userAgent . ' ' . $ua;
        }
        $this->transport = new Transport(
            $baseUrl,
            $apiKey,
            $httpClient,
            $requestFactory,
            $streamFactory,
            $retryPolicy ?? new RetryPolicy(),
            $logger,
            $tenantId,
            $ua,
            $autoIdempotencyKey,
            $sleeper,
            $onRetry,
            $jitter,
        );
    }

    /**
     * Builds a client from an options array, for PHP 7.4 callers who cannot
     * use named arguments. Keys are the constructor's parameter names:
     * retryPolicy, logger, tenantId, userAgent, autoIdempotencyKey, sleeper,
     * onRetry, jitter. Unknown keys are rejected.
     *
     * @param array<string, mixed> $options
     */
    public static function create(
        string $baseUrl,
        string $apiKey,
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        array $options = []
    ): self {
        Options::assertKnown($options, ['retryPolicy', 'logger', 'tenantId', 'userAgent', 'autoIdempotencyKey', 'sleeper', 'onRetry', 'jitter'], 'RadiusClient');

        return new self(
            $baseUrl,
            $apiKey,
            $httpClient,
            $requestFactory,
            $streamFactory,
            Options::instanceOrNull($options, 'retryPolicy', RetryPolicy::class),
            Options::instanceOrNull($options, 'logger', LoggerInterface::class),
            Options::stringOrNull($options, 'tenantId'),
            Options::stringOrNull($options, 'userAgent'),
            Options::bool($options, 'autoIdempotencyKey', true),
            Options::instanceOrNull($options, 'sleeper', Sleeper::class),
            Options::callableOrNull($options, 'onRetry'),
            Options::callableOrNull($options, 'jitter')
        );
    }

    /** "ext:CUST-1042": every subscriber, profile or NAS id argument accepts the ERP's id this way. */
    public static function extId(string $externalId): string
    {
        return 'ext:' . $externalId;
    }

    /** The ETag the API uses for a resource version ('"v7"'), for If-Match. */
    public static function versionEtag(int $version): string
    {
        return sprintf('"v%d"', $version);
    }

    public function subscribers(): SubscribersApi
    {
        return $this->subscribers ??= new SubscribersApi($this->transport);
    }

    public function sessions(): SessionsApi
    {
        return $this->sessions ??= new SessionsApi($this->transport);
    }

    public function events(): EventsApi
    {
        return $this->events ??= new EventsApi($this->transport);
    }

    public function profiles(): ProfilesApi
    {
        return $this->profiles ??= new ProfilesApi($this->transport);
    }

    public function nas(): NasApi
    {
        return $this->nas ??= new NasApi($this->transport);
    }

    public function ipPools(): IpPoolsApi
    {
        return $this->ipPools ??= new IpPoolsApi($this->transport);
    }

    public function serviceClasses(): ServiceClassesApi
    {
        return $this->serviceClasses ??= new ServiceClassesApi($this->transport);
    }

    /** Platform API keys only. */
    public function tenants(): TenantsApi
    {
        return $this->tenants ??= new TenantsApi($this->transport);
    }

    public function usage(): UsageApi
    {
        return $this->usage ??= new UsageApi($this->transport, $this->subscribers());
    }

    public function webhooks(): WebhooksApi
    {
        return $this->webhooks ??= new WebhooksApi($this->transport);
    }

    public function licence(): LicenceApi
    {
        return $this->licence ??= new LicenceApi($this->transport);
    }

    /** Hotspot voucher batches and vouchers. */
    public function vouchers(): VouchersApi
    {
        return $this->vouchers ??= new VouchersApi($this->transport);
    }

    /** Syslog / http log export targets. */
    public function logExports(): LogExportsApi
    {
        return $this->logExports ??= new LogExportsApi($this->transport);
    }

    /** Regulator session reports. */
    public function regulatorReports(): RegulatorReportsApi
    {
        return $this->regulatorReports ??= new RegulatorReportsApi($this->transport);
    }

    /**
     * Raw call for endpoints without a wrapper (same retries and keys).
     * $path is relative to the base URL, e.g. "profiles/ext:PKG-20M".
     *
     * @param array<string, scalar|null>          $query
     * @param array<array-key, mixed>|string|null $body
     */
    public function request(string $method, string $path, array $query = [], $body = null, ?RequestOptions $options = null, ?string $contentType = null): ApiResponse
    {
        return $this->transport->send($method, $path, $query, $body, $options, $contentType);
    }
}
