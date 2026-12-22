<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/** Builds a FakeHttpClient that answers by "METHOD /path" (no query). */
final class RoutedHttpClient
{
    /**
     * @param array<string, array{0: int, 1: mixed}> $routes body null = empty
     */
    public static function make(array $routes): FakeHttpClient
    {
        return new FakeHttpClient(static function (RequestInterface $r) use ($routes): Response {
            $key = $r->getMethod() . ' ' . $r->getUri()->getPath();
            if (!isset($routes[$key])) {
                return FakeHttpClient::problem(404, 'not_found');
            }
            [$status, $body] = $routes[$key];
            if ($body === null) {
                return new Response($status, ['ETag' => '"v4"']);
            }

            return FakeHttpClient::json($status, $body, ['ETag' => '"v4"']);
        });
    }
}
