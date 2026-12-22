<?php

declare(strict_types=1);

namespace NineRadius\Webhook;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Framework-agnostic endpoint logic: verify → parse → dedupe → handle.
 * Returns the HTTP status to answer with:
 * 204 handled or duplicate, 400 bad envelope, 401 bad signature,
 * 500 handler failed (Radius Server retries the delivery).
 *
 * Laravel: return response('', $receiver->handle($request->headers->all(), $request->getContent(), $fn));
 */
final class WebhookReceiver
{
    /**
     * @readonly
     */
    private WebhookVerifier $verifier;
    /**
     * @readonly
     */
    private ?Deduper $deduper;
    /**
     * @readonly
     */
    private LoggerInterface $logger;

    public function __construct(
        WebhookVerifier $verifier,
        ?Deduper $deduper = null,
        ?LoggerInterface $logger = null
    ) {
        $this->verifier = $verifier;
        $this->deduper = $deduper;
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @param array<string, string|list<string>> $headers
     * @param callable(CloudEvent): void         $handler throw to make the sender retry
     */
    public function handle(array $headers, string $body, callable $handler): int
    {
        try {
            $this->verifier->verify($headers, $body);
        } catch (WebhookException $e) {
            $this->logger->warning('webhook: rejected', ['error' => $e->getMessage()]);

            return 401;
        }
        try {
            $event = CloudEvent::parse($body);
        } catch (WebhookException $e) {
            $this->logger->warning('webhook: bad envelope', ['error' => $e->getMessage()]);

            return 400;
        }
        try {
            if ($this->deduper !== null && $this->deduper->seen($event->id)) {
                $this->logger->debug('webhook: duplicate ignored', ['event_id' => $event->id]);

                return 204;
            }
            $handler($event);
        } catch (\Throwable $e) {
            $this->logger->error('webhook: handler failed', ['event_id' => $event->id, 'type' => $event->type, 'error' => $e->getMessage()]);

            return 500;
        }
        try {
            if ($this->deduper !== null) {
                $this->deduper->markSeen($event->id);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('webhook: dedupe store failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        return 204;
    }
}
