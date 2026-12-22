<?php

declare(strict_types=1);

namespace NineRadius\Tests\Fixtures;

use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;

final class InvalidRequestError extends \RuntimeException implements RequestExceptionInterface
{
    /**
     * @readonly
     */
    private RequestInterface $request;
    public function __construct(RequestInterface $request)
    {
        $this->request = $request;
        parent::__construct('malformed request');
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
