<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;

final class NetworkError extends \RuntimeException implements NetworkExceptionInterface
{
    /**
     * @readonly
     */
    private RequestInterface $request;
    public function __construct(RequestInterface $request, string $message = 'connection reset by peer')
    {
        $this->request = $request;
        parent::__construct($message);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
